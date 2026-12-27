<?php

declare(strict_types=1);

namespace Domain\User\Service;

use Codefy\Domain\EventSourcing\DomainEvent;
use Domain\Communications\Service\MessageCipher;
use Domain\Shared\Service\Clock;
use Domain\Shared\Service\InstitutionIdentity;
use Domain\Shared\ValueObject\EntityId;
use Domain\User\Event\EmailAddressWasChanged;
use Domain\User\Event\PasswordWasChanged;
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
    private const string PURPOSE = 'account.security.notice';

    public function __construct(
        private AccountSecurityNoticeRepository $records,
        private MessageCipher $cipher,
        private EmailVerificationPolicy $policy,
        private Clock $clock,
        private ?InstitutionIdentity $institution = null,
    ) {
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
        $fill = static fn(string $text): string => strtr($text, [
            '{address}' => $hint,
            '{institution}' => $institution ?? '',
        ]);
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
            default => [null, null],
        };
        if ($subject === null) {
            return null;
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

    private function stage(
        EntityId $user,
        string $kind,
        string $change,
        #[\SensitiveParameter] string $recipient,
        #[\SensitiveParameter] ?string $hint,
    ): void {
        $sealed = $this->cipher->seal(json_encode([
            'purpose' => self::PURPOSE,
            'user_id' => $user->value,
            'kind' => $kind,
            'change' => $change,
            'recipient' => $recipient,
            'hint' => $hint,
        ], JSON_THROW_ON_ERROR));
        $this->records->enqueue($user, $kind, $change, $sealed, $this->clock->now()->getTimestamp());
    }
}
