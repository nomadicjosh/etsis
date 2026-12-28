<?php

declare(strict_types=1);

namespace Domain\User\Service;

use Domain\Audit\Repository\AuditTrail;
use Domain\Communications\Service\MessageCipher;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Exception\RecordNotFoundException;
use Domain\Shared\Exception\ValidationException;
use Domain\Shared\Persistence\UnitOfWork;
use Domain\Shared\Security\StudentAccess;
use Domain\Shared\Service\Clock;
use Domain\Shared\Service\ReviewProof;
use Domain\Shared\ValueObject\EntityId;
use Domain\User\Repository\AccountSecurityNoticeRepository;

use function Codefy\Framework\Helpers\trans;

/**
 * Operators review account security notices whose delivery was uncertain. The original may have arrived, so the
 * worker never sends one again on its own. An operator can queue it again (at most three times) or dismiss it, each
 * after review, with a reason. Screens see the kind, times, the owner's name and a masked address, never the message.
 * Resending queues the same sealed notice; the worker still sends it.
 */
final readonly class AccountSecurityNoticeReview
{
    public const string PERMISSION = 'admin:security-notices:review';
    public const int MAX_RESENDS = 3;
    public const int PAGE = 25;
    private const array ACTIONS = ['resend', 'dismiss'];
    private const array KINDS = [
        AccountSecurityNotices::REQUESTED,
        AccountSecurityNotices::EMAIL_OLD,
        AccountSecurityNotices::EMAIL_NEW,
        AccountSecurityNotices::PASSWORD,
        AccountSecurityNotices::NEW_BROWSER,
        AccountSecurityNotices::SIGN_IN_OFF,
        AccountSecurityNotices::SIGN_IN_ON,
        AccountSecurityNotices::LINKED,
        AccountSecurityNotices::UNLINKED,
    ];

    public function __construct(
        private AccountSecurityNoticeRepository $records,
        private AccountSecurityNotices $notices,
        private StudentAccess $access,
        private UnitOfWork $transactions,
        private AuditTrail $audit,
        private Clock $clock,
        private ReviewProof $proof,
        private MessageCipher $cipher,
    ) {
    }

    /**
     * One page of uncertain notices, oldest first. The read records nothing.
     *
     * @return array{notices:list<array<string,mixed>>,next:?string,max_resends:int,retention_days:int}
     */
    public function page(?string $cursor = null): array
    {
        $actor = $this->authorize();
        $after = null;
        if ($cursor !== null) {
            if (preg_match('/\A(0|[1-9][0-9]{0,10})\.([0-9A-HJKMNP-TV-Z]{26})\z/', $cursor, $m) !== 1) {
                throw new ValidationException([['field' => 'after', 'message' => trans('Start the list again.')]]);
            }
            $after = ['created_at' => (int) $m[1], 'id' => $m[2]];
        }
        $rows = $this->records->uncertain($after, self::PAGE + 1);
        $next = null;
        if (count($rows) > self::PAGE) {
            $rows = array_slice($rows, 0, self::PAGE);
            $last = $rows[self::PAGE - 1];
            $next = (int) $last['created_at'] . '.' . $last['id'];
        }
        $owners = $this->records->owners(array_values(array_unique(array_map(
            static fn (array $row): string => (string) $row['user_id'],
            $rows,
        ))));
        $items = array_map(fn (array $row): array => $this->item($row, $owners), $rows);
        $this->authorize($actor);
        return [
            'notices' => $items,
            'next' => $next,
            'max_resends' => self::MAX_RESENDS,
            'retention_days' => intdiv(AccountSecurityNoticeWorker::RETENTION_SECONDS, 86400),
        ];
    }

    /**
     * Check a proposed resend or dismissal against the notice as it is now and issue a short-lived proof for it.
     * Reviewing changes nothing.
     *
     * @return array<string,mixed>
     */
    public function review(EntityId $notice, int $version, string $action, string $reason): array
    {
        $actor = $this->authorize();
        $reason = $this->reason($reason);
        $action = $this->action($action);
        return $this->transactions->run(function () use ($actor, $notice, $version, $action, $reason): array {
            $row = $this->current($notice, $version, false);
            $this->allowed($row, $action);
            $operation = EntityId::generate();
            $token = $this->proof->issue(
                'security-notice',
                $action,
                $notice,
                $actor,
                $operation,
                $this->revision($version, $reason),
            );
            $this->audit->record($actor, 'security_notice.reviewed', $notice);
            $owners = $this->records->owners([(string) $row['user_id']]);
            $this->authorize($actor);
            return [
                'operation_id' => $operation->value,
                'review_token' => $token,
                'action' => $action,
                'notice' => $this->item($row, $owners),
            ];
        });
    }

    /** Apply a reviewed decision once. Retrying the same operation returns the original result. */
    public function confirm(
        EntityId $notice,
        int $version,
        string $action,
        string $reason,
        EntityId $operation,
        #[\SensitiveParameter] string $token,
    ): void {
        $actor = $this->authorize();
        $reason = $this->reason($reason);
        $action = $this->action($action);
        $this->transactions->run(function () use ($actor, $notice, $version, $action, $reason, $operation, $token) {
            $revision = $this->revision($version, $reason);
            $receipt = $this->records->review($operation);
            if ($receipt !== null) {
                $this->matches($receipt, $actor, $notice, $version, $action, $reason);
                $this->proof->validate(
                    $token,
                    'security-notice',
                    $action,
                    $notice,
                    $actor,
                    $operation,
                    $revision,
                    true,
                );
                return;
            }
            $this->proof->validate($token, 'security-notice', $action, $notice, $actor, $operation, $revision);
            $row = $this->current($notice, $version, true);
            $this->allowed($row, $action);
            $now = $this->clock->now()->getTimestamp();
            $done = $action === 'resend'
                ? $this->records->resend($notice, $version, $now)
                : $this->records->dismiss($notice, $version);
            if (!$done) {
                throw new ConcurrentModificationException();
            }
            $this->records->recordReview([
                'id' => $operation->value,
                'notice_id' => $notice->value,
                'user_id' => (string) $row['user_id'],
                'kind' => (string) $row['kind'],
                'action' => $action,
                'actor_id' => $actor->value,
                'notice_version' => $version,
                'resend_number' => $action === 'resend' ? (int) $row['resends'] + 1 : 0,
                'created_at' => $now,
                'sealed_reason' => $this->sealReason($operation, $reason),
            ]);
            $this->audit->record(
                $actor,
                $action === 'resend' ? 'security_notice.resent' : 'security_notice.dismissed',
                $notice,
            );
            $this->authorize($actor);
        });
    }

    /**
     * The accepted decision for an operation, read back for the same operator. Records nothing.
     *
     * @return array{operation_id:string,notice_id:string,action:string,resend_number:int,recorded_at:string}
     */
    public function resolved(
        EntityId $notice,
        int $version,
        string $action,
        string $reason,
        EntityId $operation,
    ): array {
        $actor = $this->authorize();
        $receipt = $this->records->review($operation) ?? throw new RecordNotFoundException();
        $this->matches($receipt, $actor, $notice, $version, $this->action($action), $this->reason($reason));
        $this->authorize($actor);
        return [
            'operation_id' => $operation->value,
            'notice_id' => $notice->value,
            'action' => (string) $receipt['action'],
            'resend_number' => (int) $receipt['resend_number'],
            'recorded_at' => gmdate('Y-m-d\TH:i:s\Z', (int) $receipt['created_at']),
        ];
    }

    private function authorize(?EntityId $expected = null): EntityId
    {
        $actor = $this->access->requirePermission(self::PERMISSION);
        // The review lives in the staff workspace, so current workspace entry is required as well.
        if (
            $this->access->requirePermission('admin:dashboard')->value !== $actor->value
            || ($expected !== null && $expected->value !== $actor->value)
        ) {
            throw new AccessDeniedException();
        }
        return $actor;
    }

    /** @return array<string,mixed> */
    private function current(EntityId $notice, int $version, bool $lock): array
    {
        $row = $this->records->notice($notice, $lock);
        if ($row === null) {
            // Sent, dismissed, or discarded after thirty days since the operator's list was read.
            throw new RecordNotFoundException(trans('This notice is no longer waiting for review.'));
        }
        if ($row['state'] !== 'uncertain' || (int) $row['version'] !== $version) {
            throw new ConcurrentModificationException(
                trans('This notice changed since it was reviewed. Refresh the list and review it again.'),
            );
        }
        return $row;
    }

    /** @param array<string,mixed> $row */
    private function allowed(array $row, string $action): void
    {
        if ($action !== 'resend') {
            return;
        }
        if ((int) $row['resends'] >= self::MAX_RESENDS) {
            throw new ValidationException([['field' => 'action', 'message' => trans(
                'This notice was already resent three times. Dismiss it instead.'
            )]]);
        }
        if ($this->notices->recipient($row) === null) {
            throw new ValidationException([['field' => 'action', 'message' => trans(
                'This notice cannot be read, so it cannot be resent. Dismiss it instead.'
            )]]);
        }
    }

    /** @param array<string,mixed> $receipt */
    private function matches(
        array $receipt,
        EntityId $actor,
        EntityId $notice,
        int $version,
        string $action,
        string $reason,
    ): void {
        if ($receipt['actor_id'] !== $actor->value) {
            throw new AccessDeniedException();
        }
        if (
            $receipt['notice_id'] !== $notice->value || $receipt['action'] !== $action
            || (int) $receipt['notice_version'] !== $version
            || !hash_equals($this->openReason($receipt), $reason)
        ) {
            throw new ConcurrentModificationException(
                trans('This reference belongs to a different decision. Refresh the list and review it again.'),
            );
        }
    }

    /**
     * @param array<string,mixed> $row
     * @param array<string,array{given:?string,family:?string}> $owners
     * @return array<string,mixed>
     */
    private function item(array $row, array $owners): array
    {
        $recipient = $this->notices->recipient($row);
        $kind = in_array($row['kind'], self::KINDS, true) ? (string) $row['kind'] : 'unknown';
        $owner = $owners[(string) $row['user_id']] ?? null;
        $name = $owner === null ? '' : trim(trim((string) $owner['given']) . ' ' . trim((string) $owner['family']));
        $address = 'unknown';
        if ($recipient !== null) {
            $current = $this->records->accountEmail(new EntityId((string) $row['user_id']));
            $address = match (true) {
                // The old address is told about a change by design; it is not the sign-in address any more.
                $kind === AccountSecurityNotices::EMAIL_OLD => 'previous',
                $current !== null && strcasecmp($current, $recipient) === 0 => 'current',
                default => 'changed',
            };
        }
        $uncertain = (int) ($row['uncertain_at'] ?? 0);
        $reason = $row['uncertain_reason'] ?? null;
        $resends = (int) ($row['resends'] ?? 0);
        return [
            'id' => (string) $row['id'],
            'version' => (int) $row['version'],
            'kind' => $kind,
            'staged_at' => gmdate('Y-m-d\TH:i:s\Z', (int) $row['created_at']),
            'uncertain_since' => $uncertain > 0 ? gmdate('Y-m-d\TH:i:s\Z', $uncertain) : null,
            'reason' => in_array($reason, ['handoff_failed', 'interrupted'], true) ? $reason : null,
            'resends' => $resends,
            'resends_left' => max(0, self::MAX_RESENDS - $resends),
            'owner' => $name === '' ? null : $name,
            'recipient' => $recipient === null ? null : AccountSecurityNotices::mask($recipient),
            'readable' => $recipient !== null,
            'address' => $address,
            'expires_at' => gmdate(
                'Y-m-d\TH:i:s\Z',
                (int) $row['created_at'] + AccountSecurityNoticeWorker::RETENTION_SECONDS,
            ),
        ];
    }

    private function action(string $action): string
    {
        if (!in_array($action, self::ACTIONS, true)) {
            throw new ValidationException([['field' => 'action', 'message' => trans('Choose resend or dismiss.')]]);
        }
        return $action;
    }

    private function reason(#[\SensitiveParameter] string $reason): string
    {
        $reason = trim(preg_replace('/\s+/u', ' ', $reason) ?? '');
        if ($reason === '' || mb_strlen($reason) > 500 || preg_match('/[\x00-\x1F\x7F]/', $reason) === 1) {
            throw new ValidationException([['field' => 'reason', 'message' => trans(
                'Give a reason of up to 500 characters.'
            )]]);
        }
        return $reason;
    }

    /** The proof covers the reviewed version and reason, never the reason text itself. */
    private function revision(int $version, #[\SensitiveParameter] string $reason): string
    {
        return $version . ':' . hash('sha256', $reason);
    }

    private function sealReason(EntityId $operation, #[\SensitiveParameter] string $reason): string
    {
        return $this->cipher->seal(json_encode([
            'purpose' => 'account.security.notice.review',
            'operation' => $operation->value,
            'reason' => $reason,
        ], JSON_THROW_ON_ERROR));
    }

    /** @param array<string,mixed> $receipt */
    private function openReason(array $receipt): string
    {
        try {
            $data = json_decode($this->cipher->open((string) $receipt['sealed_reason']), true, 3, JSON_THROW_ON_ERROR);
        } catch (\Throwable) {
            return "\0";
        }
        return is_array($data) && ($data['purpose'] ?? null) === 'account.security.notice.review'
        && ($data['operation'] ?? null) === $receipt['id'] && is_string($data['reason'] ?? null)
        ? $data['reason'] : "\0";
    }
}
