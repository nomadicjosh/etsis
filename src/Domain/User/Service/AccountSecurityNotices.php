<?php

declare(strict_types=1);

namespace Domain\User\Service;

use Codefy\Domain\EventSourcing\DomainEvent;
use Domain\Communications\Service\MessageCipher;
use Domain\Shared\Service\Clock;
use Domain\Shared\Service\InstitutionIdentity;
use Domain\Shared\Service\SecurityNoticeSettings;
use Domain\Shared\ValueObject\ZoneName;
use Domain\Shared\ValueObject\EntityId;
use Domain\User\Event\EmailAddressWasChanged;
use Domain\User\Event\PasswordWasChanged;
use Domain\User\Event\UserSignInWasChanged;
use Domain\User\ValueObject\BrowserLabel;
use Domain\User\Repository\AccountSecurityNoticeRepository;
use Throwable;

use function Codefy\Framework\Helpers\trans;

/**
 * Transactional account security notices. They are not campus updates and need no notice consent, so they stay
 * minimal: a masked address at most, no request reference and only the generic portal link. Each is staged in the
 * same transaction as the change it reports, at most once per change, and only while live mail is enabled.
 */
final readonly class AccountSecurityNotices
{
    public const string REQUESTED = 'email_change_requested';
    public const string EMAIL_OLD = 'email_changed_old';
    public const string EMAIL_NEW = 'email_changed_new';
    public const string PASSWORD = 'password_changed';
    public const string NEW_BROWSER = 'new_browser_sign_in';
    public const string SIGN_IN_OFF = 'sign_in_disabled';
    public const string SIGN_IN_ON = 'sign_in_enabled';
    public const string LINKED = 'institutional_linked';
    public const string UNLINKED = 'institutional_unlinked';
    private const array PROVIDERS = ['google' => 'Google', 'microsoft' => 'Microsoft'];
    private const string PURPOSE = 'account.security.notice';

    public function __construct(
        private AccountSecurityNoticeRepository $records,
        private MessageCipher $cipher,
        private EmailVerificationPolicy $policy,
        private Clock $clock,
        private ?InstitutionIdentity $institution = null,
        private ?SecurityNoticeSettings $settings = null,
    ) {
    }

    /**
     * A sign-in from a browser this account has not used before. Staged with the browser being remembered, so the
     * same browser is reported once. Only the coarse browser family and the sign-in time are kept with the notice.
     */
    public function newBrowser(EntityId $user, EntityId $browser, BrowserLabel $label, int $at): void
    {
        if (!$this->policy->deliveryEnabled() || $this->settings?->newBrowser() === false) {
            return;
        }
        $current = $this->records->accountEmail($user);
        if ($current !== null) {
            $this->stage($user, self::NEW_BROWSER, 'b' . $browser->value, $current, null, [
                'browser' => $label->code(),
                'at' => $at,
            ]);
        }
    }

    /** Staff added or removed an institutional (Google or Microsoft) sign-in link on the account. */
    public function institutionalLink(EntityId $user, bool $linked, string $provider, EntityId $operation): void
    {
        if (
            !isset(self::PROVIDERS[$provider]) || !$this->policy->deliveryEnabled()
            || $this->settings?->signInAccess() === false
        ) {
            return;
        }
        $current = $this->records->accountEmail($user);
        if ($current !== null) {
            $this->stage($user, $linked ? self::LINKED : self::UNLINKED, 'o' . $operation->value, $current, null, [
                'provider' => $provider,
            ]);
        }
    }

    /** The owner asked the office to move the sign-in: tell the current address. Nothing has changed yet. */
    public function requested(EntityId $user, #[\SensitiveParameter] string $requested, EntityId $request): void
    {
        $current = $this->records->accountEmail($user);
        if ($current === null || !$this->policy->deliveryEnabled()) {
            return;
        }
        $this->stage($user, self::REQUESTED, 'r' . $request->value, $current, self::mask($requested));
    }

    /**
     * Account events about to be saved. $previous is the sign-in email before them (null for a new account) and
     * $current the email after them.
     *
     * @param iterable<DomainEvent> $events
     */
    public function recorded(
        EntityId $user,
        #[\SensitiveParameter] ?string $previous,
        #[\SensitiveParameter] string $current,
        iterable $events,
    ): void {
        if ($previous === null || !$this->policy->deliveryEnabled()) {
            return;
        }
        foreach ($events as $event) {
            if ($event instanceof EmailAddressWasChanged) {
                $changed = $event->emailAddress()->toNative();
                if (strcasecmp($changed, $previous) === 0) {
                    continue;
                }
                $change = 'v' . $event->playhead();
                $this->stage($user, self::EMAIL_OLD, $change, $previous, self::mask($changed));
                $this->stage($user, self::EMAIL_NEW, $change, $changed, null);
            } elseif ($event instanceof PasswordWasChanged && !$this->records->setupPending($user)) {
                // Completing a staff-issued first-password setup sets a password; it does not change one.
                $this->stage($user, self::PASSWORD, 'v' . $event->playhead(), $current, null);
            } elseif (
                $event instanceof UserSignInWasChanged && is_bool($event->payload()['sign_in_enabled'] ?? null)
                && $this->settings?->signInAccess() !== false
            ) {
                // Only staff change sign-in access; the owner still owns the mailbox when sign-in is turned off.
                $kind = $event->payload()['sign_in_enabled'] ? self::SIGN_IN_ON : self::SIGN_IN_OFF;
                $this->stage($user, $kind, 'v' . $event->playhead(), $current, null);
            }
        }
    }

    /**
     * The message for a claimed notice, rendered now. Null when its sealed binding does not match the row.
     *
     * @param array<string,mixed> $job
     * @return array{recipient:string,subject:string,body:string}|null
     */
    public function message(array $job, string $origin): ?array
    {
        $sealed = $this->binding($job);
        if ($sealed === null) {
            return null;
        }
        $hint = is_string($sealed['hint'] ?? null) ? $sealed['hint'] : '';
        // Rendered at send time, so a later institution name change applies to notices still waiting.
        $institution = $this->institution?->name();
        $provider = self::PROVIDERS[$sealed['provider'] ?? ''] ?? null;
        $fill = static fn(string $text): string => strtr($text, [
            '{address}' => $hint,
            '{institution}' => $institution ?? '',
            '{provider}' => $provider ?? '',
        ]);
        if (in_array($sealed['kind'], [self::LINKED, self::UNLINKED], true) && $provider === null) {
            return null;
        }
        $unexpected = $fill($institution === null ? trans(
            'If you did not expect this, contact the campus office using contact details you already trust. '
            . 'Never share your password.'
        ) : trans(
            'If you did not expect this, contact {institution} using contact details you already trust. '
            . 'Never share your password.'
        ));
        [$subject, $lead] = $institution === null ? match ($sealed['kind']) {
            self::REQUESTED => [
                trans('A change to your campus sign-in email was requested'),
                $fill(trans(
                    'Someone signed in to your campus account asked the office to move its sign-in to {address}. '
                    . 'Nothing has changed yet.'
                )) . "\n\n" . trans('If this was not you, change your password as well.'),
            ],
            self::EMAIL_OLD => [
                trans('Your campus sign-in email was changed'),
                $fill(trans(
                    'The sign-in email for your campus account was changed to {address}. '
                    . 'This address no longer signs in to the account.'
                )),
            ],
            self::EMAIL_NEW => [
                trans('This address now signs in to a campus account'),
                trans('This email address is now the sign-in email for a campus account.'),
            ],
            self::PASSWORD => [
                trans('Your campus password was changed'),
                trans('The password for your campus account was changed.'),
            ],
            self::NEW_BROWSER => [
                trans('New sign-in to your campus account'),
                strtr(trans(
                    'Someone signed in to your campus account from a browser it has not used before: {browser}.'
                ), ['{browser}' => $this->browser($sealed)]),
            ],
            self::SIGN_IN_OFF => [
                trans('Sign-in to your campus account was turned off'),
                trans('The campus office turned off sign-in for your campus account. It cannot be used to sign in '
                    . 'until the office turns it back on.'),
            ],
            self::SIGN_IN_ON => [
                trans('Sign-in to your campus account was turned back on'),
                trans('The campus office turned sign-in back on for your campus account.'),
            ],
            self::LINKED => [
                $fill(trans('{provider} sign-in was added to your campus account')),
                $fill(trans('The campus office linked a {provider} account to your campus account. It can now be used '
                    . 'to sign in.')),
            ],
            self::UNLINKED => [
                $fill(trans('{provider} sign-in was removed from your campus account')),
                $fill(trans('The campus office removed the {provider} sign-in from your campus account. It can no '
                    . 'longer be used to sign in.')),
            ],
            default => [null, null],
        } : match ($sealed['kind']) {
            self::REQUESTED => [
                $fill(trans('A change to your {institution} sign-in email was requested')),
                $fill(trans(
                    'Someone signed in to your {institution} account asked the office to move its sign-in to '
                    . '{address}. Nothing has changed yet.'
                )) . "\n\n" . trans('If this was not you, change your password as well.'),
            ],
            self::EMAIL_OLD => [
                $fill(trans('Your {institution} sign-in email was changed')),
                $fill(trans(
                    'The sign-in email for your {institution} account was changed to {address}. '
                    . 'This address no longer signs in to the account.'
                )),
            ],
            self::EMAIL_NEW => [
                $fill(trans('This address now signs in to a {institution} account')),
                $fill(trans('This email address is now the sign-in email for a {institution} account.')),
            ],
            self::PASSWORD => [
                $fill(trans('Your {institution} password was changed')),
                $fill(trans('The password for your {institution} account was changed.')),
            ],
            self::NEW_BROWSER => [
                $fill(trans('New sign-in to your {institution} account')),
                strtr($fill(trans(
                    'Someone signed in to your {institution} account from a browser it has not used before: {browser}.'
                )), ['{browser}' => $this->browser($sealed)]),
            ],
            self::SIGN_IN_OFF => [
                $fill(trans('Sign-in to your {institution} account was turned off')),
                $fill(trans('{institution} turned off sign-in for your account. It cannot be used to sign in until '
                    . 'sign-in is turned back on.')),
            ],
            self::SIGN_IN_ON => [
                $fill(trans('Sign-in to your {institution} account was turned back on')),
                $fill(trans('{institution} turned sign-in back on for your account.')),
            ],
            self::LINKED => [
                $fill(trans('{provider} sign-in was added to your {institution} account')),
                $fill(trans('{institution} linked a {provider} account to your account. It can now be used to sign '
                    . 'in.')),
            ],
            self::UNLINKED => [
                $fill(trans('{provider} sign-in was removed from your {institution} account')),
                $fill(trans('{institution} removed the {provider} sign-in from your account. It can no longer be used '
                    . 'to sign in.')),
            ],
            default => [null, null],
        };
        if ($subject === null) {
            return null;
        }
        if ($sealed['kind'] === self::NEW_BROWSER) {
            // Signing in again from a remembered browser needs no action, so this replaces the general advice.
            $unexpected = $fill($institution === null ? trans(
                'If this was you, no action is needed. If it was not, sign in and change your password, then '
                . 'contact the campus office using contact details you already trust. Never share your password.'
            ) : trans(
                'If this was you, no action is needed. If it was not, sign in and change your password, then '
                . 'contact {institution} using contact details you already trust. Never share your password.'
            ));
        }
        return [
            'recipient' => $sealed['recipient'],
            'subject' => $subject,
            'body' => $lead . "\n\n" . $unexpected . "\n\n" . $origin . '/portal/',
        ];
    }

    /**
     * The address a notice was written for, checked exactly as delivery checks it. Null when the sealed binding
     * does not match the row, so an operator never sees or resends a notice the worker would refuse.
     *
     * @param array<string,mixed> $job
     */
    public function recipient(array $job): ?string
    {
        return $this->binding($job)['recipient'] ?? null;
    }

    /**
     * @param array<string,mixed> $job
     * @return array<string,mixed>|null
     */
    private function binding(array $job): ?array
    {
        try {
            $sealed = is_string($job['sealed_notice'] ?? null) && strlen($job['sealed_notice']) <= 8192
            ? json_decode($this->cipher->open($job['sealed_notice']), true, 4, JSON_THROW_ON_ERROR)
            : null;
        } catch (Throwable) {
            return null;
        }
        if (
            !is_array($sealed) || ($sealed['purpose'] ?? null) !== self::PURPOSE
            || ($sealed['user_id'] ?? null) !== ($job['user_id'] ?? false)
            || ($sealed['kind'] ?? null) !== ($job['kind'] ?? false)
            || ($sealed['change'] ?? null) !== ($job['change_ref'] ?? false)
            || !is_string($sealed['recipient'] ?? null)
            || filter_var($sealed['recipient'], FILTER_VALIDATE_EMAIL) === false
        ) {
            return null;
        }
        return $sealed;
    }

    /** First character and domain only, as the verification card shows an address. */
    public static function mask(#[\SensitiveParameter] string $email): string
    {
        $at = strrpos($email, '@');
        if ($at === false || $at === 0) {
            return '…';
        }
        return mb_substr($email, 0, 1) . '…' . substr($email, $at);
    }

    /**
     * The sealed browser family and sign-in time, with the time in the campus time zone named in full.
     *
     * @param array<string,mixed> $sealed
     */
    private function browser(array $sealed): string
    {
        $label = BrowserLabel::stored($sealed['browser'] ?? null);
        $browser = $label->browserName();
        $system = $label->systemName();
        $from = match (true) {
            $browser !== null && $system !== null => strtr(trans('{browser} on {system}'), [
                '{browser}' => $browser,
                '{system}' => $system,
            ]),
            $browser !== null => $browser,
            $system !== null => strtr(trans('a browser on {system}'), ['{system}' => $system]),
            default => trans('an unrecognized browser'),
        };
        $at = is_int($sealed['at'] ?? null) ? $sealed['at'] : null;
        if ($at === null) {
            return $from;
        }
        $when = new \DateTimeImmutable('@' . $at)->setTimezone($this->clock->now()->getTimezone());
        return $from . ', ' . ZoneName::at($when);
    }

    /** @param array<string,string|int> $extra */
    private function stage(
        EntityId $user,
        string $kind,
        string $change,
        #[\SensitiveParameter] string $recipient,
        #[\SensitiveParameter] ?string $hint,
        array $extra = [],
    ): void {
        $sealed = $this->cipher->seal(json_encode([
            'purpose' => self::PURPOSE,
            'user_id' => $user->value,
            'kind' => $kind,
            'change' => $change,
            'recipient' => $recipient,
            'hint' => $hint,
            ...$extra,
        ], JSON_THROW_ON_ERROR));
        $this->records->enqueue($user, $kind, $change, $sealed, $this->clock->now()->getTimestamp());
    }
}
