<?php

declare(strict_types=1);

namespace Domain\Payments\Service;

use Domain\Audit\Repository\AuditTrail;
use Domain\Communications\Service\MessageCipher;
use Domain\Finance\Repository\AccountRepository;
use Domain\Finance\Service\FinancialCommandPolicy;
use Domain\Finance\ValueObject\AccountId;
use Domain\Finance\ValueObject\LedgerSchema;
use Domain\Finance\ValueObject\Money;
use Domain\Gradebook\ValueObject\PublishedGradeId;
use Domain\Portal\Repository\PaymentRepository;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Exception\RecordNotFoundException;
use Domain\Shared\Persistence\UnitOfWork;
use Domain\Shared\Security\StudentAccess;
use Domain\Shared\Service\Clock;
use Domain\Shared\ValueObject\EntityId;

use function Codefy\Framework\Helpers\trans;

/** Receipt contents derive only from a genuine recorded payment and its immutable delivery choice. */
final readonly class PaymentReceiptService
{
    public function __construct(
        public PaymentSharingLedger $sharing,
        private AccountRepository $accounts,
        private PaymentRepository $payments,
        private StudentAccess $access,
        private FinancialCommandPolicy $commands,
        private UnitOfWork $transactions,
        private AuditTrail $audit,
        private Clock $clock,
        private MessageCipher $cipher,
    ) {
    }
    public static function receiptId(EntityId $payment, string $role): EntityId
    {
        if (!in_array($role, ['student', 'payer'], true)) {
            throw new \InvalidArgumentException();
        }
        return PublishedGradeId::forVersion($payment, 'payment-receipt:' . $role);
    }

    /** Internal: payment acceptance and queue insertion share the caller's transaction. */
    public function queue(array $r): void
    {
        $c = $this->sharing->checkout($r);
        if ($c === null) {
            return;
        }
        $this->verified($r);
        foreach (["student", "payer"] as $role) {
            if (!$c["definition"]["email_" . $role]) {
                continue;
            }
            $id = self::receiptId(new EntityId($r["id"]), $role);
            $old = $this->sharing->records->receipt($id);
            if ($old !== null) {
                if (
                    $old["payment_id"] !== $r["id"] ||
                    $old["recipient_kind"] !== $role
                ) {
                    throw new \Domain\Shared\EventSourcing\CorruptHistoryException();
                }
                continue;
            }
            $this->sharing->records->addReceipt($id, [
                "payment_id" => $r["id"],
                "recipient_kind" => $role,
                "status" => "queued",
                "version" => 0,
                "attempt_id" => EntityId::generate()->value,
                "attempts" => 0,
                "due_at" => $this->clock->now()->getTimestamp(),
                "lease_until" => 0,
                "sent_at" => null,
            ]);
        }
    }
    public function verified(array $r): array
    {
        $ctx =
        $this->sharing->checkout($r) ??
        throw new \Domain\Shared\EventSourcing\CorruptHistoryException();
        $root = $this->accounts->get(new AccountId($r["account_id"]));
        $capture = $root->captures()[$r["id"]] ?? null;
        $entry = $root->entry(new EntityId($r["id"]));
        if (
            $r["status"] !== "paid" ||
            !in_array($capture["state"] ?? null, ['paid', 'returned', 'return_review', 'return_pending'], true) ||
            $entry === null ||
            $entry["type"] !== "payment" ||
            $entry["minor"] !== $capture["received_minor"] ||
            $entry["currency"] !== $ctx["definition"]["currency"] ||
            $root->studentId()->value !== $ctx["definition"]["student_id"] ||
            $root->termId()->value !== $ctx["definition"]["term_id"]
        ) {
            throw new \Domain\Shared\EventSourcing\CorruptHistoryException();
        }
        return [
            "context" => $ctx,
            "minor" => $entry["minor"],
            "currency" => $entry["currency"],
            'returned' => in_array($capture['state'], ['returned', 'return_pending'], true),
        ];
    }
    /** Internal: authorized activity readers expose only delivery states, never recipients or body text. */
    public function states(array $r, ?string $only = null): array
    {
        if (($r["context_event_id"] ?? null) === null) {
            return [];
        }
        $this->sharing->checkout($r);
        $items = [];
        foreach (
            $this->sharing->records->receipts(new EntityId($r["id"])) as $row
        ) {
            if ($only !== null && $row["recipient_kind"] !== $only) {
                continue;
            }
            $items[] = [
                "id" => $row["id"],
                "role" => $row["recipient_kind"],
                "status" => $row["status"],
                "version" => (int) $row["version"],
            ];
        }
        return $items;
    }
    private function delivery(array $job): array
    {
        if (
            !in_array($job["recipient_kind"], ["student", "payer"], true) ||
            self::receiptId(new EntityId($job["payment_id"]), $job["recipient_kind"])->value !== $job["id"]
        ) {
            throw new \Domain\Shared\EventSourcing\CorruptHistoryException();
        }
        $r =
        $this->payments->find(new EntityId($job["payment_id"])) ??
        throw new \DomainException();
        $v = $this->verified($r);
        if (
            !in_array($job["recipient_kind"], ["student", "payer"], true) ||
            !$v["context"]["definition"]["email_" . $job["recipient_kind"]]
        ) {
            throw new \DomainException();
        }
        return [$r, $v];
    }

    /** Internal server worker. No body or address is persisted in its queue or logs. */
    public function message(array $job): array
    {
        [$r, $v] = $this->delivery($job);
        $money = new Money($v["minor"], $v["currency"]);
        $amount =
        $money->decimal() ??
        throw new \DomainException(
            "The receipt currency precision is unavailable.",
        );
        return [
            "recipient" =>
                $v["context"]["definition"][$job["recipient_kind"] . "_email"],
            "subject" => trans("Online payment receipt"),
            "body" =>
                trans("Your online payment has been verified and recorded.") .
                "\n\n" .
                trans("Receipt reference") .
                ": PAY-" .
                $r["id"] .
                "\n" .
                trans("Recorded on") .
                ": " .
                $this->sharing->recordedAt(new EntityId($r["id"])) .
                "\n" .
                trans("Amount received") .
                ": " .
                $v["currency"] .
                " " .
                $amount .
                "\n\n" .
                trans(
                    "This receipt records the original payment. It is not a current account statement.",
                ) . ($v['returned'] ? "\n\n" . trans(
                    'This payment was subsequently returned by the bank. '
                    . 'Review the current account for its reversal status.'
                ) : ''),
        ];
    }
    private function staff(): EntityId
    {
        $actor = $this->access->requirePermission("sis:finance:read");
        $this->commands->assertActor($actor, "sis:student:read");
        $this->commands->assertActor($actor, "sis:finance:post");
        return $actor;
    }
    public function reviewResend(
        EntityId $id,
        int $version,
        string $reason,
    ): array {
        $actor = $this->staff();
        $reason = $this->commands->reason($reason);
        $row =
        $this->sharing->records->receipt($id) ??
        throw new AccessDeniedException();
        if (
            (int) $row["version"] !== $version ||
            !in_array($row["status"], ["sent", "uncertain", "failed"], true)
        ) {
            throw new ConcurrentModificationException();
        }
        $this->message($row);
        $p = [
            "purpose" => "payment.receipt.resend",
            "id" => $id->value,
            "row_hash" => LedgerSchema::hash($row),
            "actor" => $actor->value,
            "version" => $version,
            "reason" => $reason,
            "attempt" => EntityId::generate()->value,
            "issued" => $this->clock->now()->getTimestamp(),
        ];
        if ($this->staff()->value !== $actor->value) {
            throw new AccessDeniedException();
        }
        return [
            "review_token" => $this->cipher->seal(
                json_encode($p, JSON_THROW_ON_ERROR),
            ),
            'receipt_id' => $id->value,
            'payment_id' => $row['payment_id'],
            'attempt_id' => $p['attempt'],
            'version' => $version,
            "role" => $row["recipient_kind"],
            "reason" => $reason,
        ];
    }
    public function confirmResend(string $token): array
    {
        return $this->resend($token, false);
    }

    public function resendStatus(string $token): array
    {
        return $this->resend($token, true);
    }

    /**
     * The result an accepted resend returned, read back through the status check without its audit entry.
     * It records nothing; a resend that was never accepted is not found.
     */
    public function resent(#[\SensitiveParameter] string $token): array
    {
        return $this->resend($token, true, false);
    }

    private function resend(#[\SensitiveParameter] string $token, bool $readOnly, bool $audited = true): array
    {
        $actor = $this->staff();
        try {
            $p = json_decode(
                $this->cipher->open($token),
                true,
                10,
                JSON_THROW_ON_ERROR,
            );
            if (
                ($p["purpose"] ?? null) !== "payment.receipt.resend" ||
                $p["actor"] !== $actor->value
            ) {
                throw new \InvalidArgumentException();
            }
        } catch (\Throwable) {
            throw new AccessDeniedException();
        }
        return $this->transactions->run(function () use ($p, $actor, $readOnly, $audited): array {
            $id = new EntityId($p["id"]);
            $row =
                $this->sharing->records->receipt($id) ??
                throw new AccessDeniedException();
            if ($row['attempt_id'] === $p['attempt']) {
                $this->delivery($row);
                if ($readOnly) {
                    if ($audited) {
                        $this->audit->record($actor, 'payment.receipt_resend_checked', $id);
                    }
                    if ($this->sharing->records->receipt($id) !== $row) {
                        throw new ConcurrentModificationException();
                    }
                }
                if ($this->staff()->value !== $actor->value) {
                    throw new AccessDeniedException();
                }
                return self::resendResult($id, $row);
            }
            if ($readOnly) {
                throw $audited ? new ConcurrentModificationException()
                    : new RecordNotFoundException(trans('This receipt resend has not been accepted.'));
            }
            $age = $this->clock->now()->getTimestamp() - $p["issued"];
            if (
                $age < 0 ||
                $age >= 1200 ||
                LedgerSchema::hash($row) !== $p["row_hash"]
            ) {
                throw new ConcurrentModificationException();
            }
            $this->message($row);
            $this->sharing->records->saveReceipt(
                $id,
                [
                    "status" => "queued",
                    "attempt_id" => $p["attempt"],
                    "due_at" => $this->clock->now()->getTimestamp(),
                    "lease_until" => 0,
                ],
                (int) $row["version"],
            );
            $this->audit->record(
                $actor,
                "payment.receipt_resend_requested",
                $id,
            );
            $this->message(
                $this->sharing->records->receipt($id) ??
                    throw new AccessDeniedException(),
            );
            $age = $this->clock->now()->getTimestamp() - $p["issued"];
            $written = $this->sharing->records->receipt($id);
            if (
                $age < 0 ||
                $age >= 1200 ||
                $written["attempt_id"] !== $p["attempt"] ||
                $written["status"] !== "queued"
            ) {
                throw new ConcurrentModificationException();
            }
            if ($this->staff()->value !== $actor->value) {
                throw new AccessDeniedException();
            }
            return self::resendResult($id, $written);
        });
    }

    private static function resendResult(EntityId $id, array $row): array
    {
        return [
            'receipt_id' => $id->value,
            'payment_id' => $row['payment_id'],
            'attempt_id' => $row['attempt_id'],
            'version' => (int) $row['version'],
            'role' => $row['recipient_kind'],
            'status' => $row['status'],
        ];
    }
}
