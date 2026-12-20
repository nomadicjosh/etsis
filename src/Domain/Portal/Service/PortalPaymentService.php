<?php

declare(strict_types=1);

namespace Domain\Portal\Service;

use Domain\Audit\Repository\AuditTrail;
use Domain\Finance\Repository\AccountRepository;
use Domain\Payments\Service\PayerLinkService;
use Domain\Payments\Service\PaymentSharingLedger;
use Domain\Payments\ValueObject\CaptureState;
use Domain\Payments\ValueObject\ReceiptChoice;
use Domain\Portal\Repository\CampusRepository;
use Domain\Portal\Repository\PaymentRepository;
use Domain\Shared\EventSourcing\EventContext;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Persistence\UnitOfWork;
use Domain\Shared\Security\StudentAccess;
use Domain\Shared\Service\Clock;
use Domain\Shared\ValueObject\EntityId;
use DomainException;

use function Codefy\Framework\Helpers\trans;

final readonly class PortalPaymentService
{
    public function __construct(
        private PaymentRepository $payments,
        private CampusRepository $campus,
        private AccountRepository $accounts,
        private StudentAccess $access,
        private PaymentGateway $gateway,
        private UnitOfWork $transactions,
        private AuditTrail $audit,
        private Clock $clock,
        private HostedCheckout $hosted,
        private PayerLinkService $links,
        private PaymentSharingLedger $sharing,
    ) {
    }
    public function enabled(): bool
    {
        $this->access->authenticatedUserId();
        return $this->gateway->enabled();
    }

    public function methods(EntityId $account): array
    {
        $owner = $this->access->authenticatedUserId();
        $this->campus->requireOwnedAccount($owner, $account);
        $root = $this->accounts->get(new \Domain\Finance\ValueObject\AccountId($account->value));
        $methods = $this->gateway->methods('account', $root->balance()->currency);
        $this->campus->requireOwnedAccount($owner, $account);
        if ($this->access->authenticatedUserId()->value !== $owner->value) {
            throw new AccessDeniedException();
        }
        return $methods;
    }
    public function pending(EntityId $account): ?array
    {
        $owner = $this->access->authenticatedUserId();
        $this->campus->requireOwnedAccount($owner, $account);
        $r = $this->payments->active(
            $account,
            $this->clock->now()->getTimestamp() + 60,
        );
        $root = $this->accounts->get(new \Domain\Finance\ValueObject\AccountId($account->value));
        if ($r === null) {
            foreach ($root->captures() as $id => $capture) {
                if (
                    ($capture['plan']['collection'] ?? null) !== 'ach'
                    || in_array($capture['state'], ['paid', 'cancelled', 'returned'], true)
                ) {
                    continue;
                }
                $candidate = $this->payments->find(new EntityId($id))
                ?? throw new \Domain\Shared\EventSourcing\CorruptHistoryException();
                if (($candidate['payer_link_id'] ?? null) === null && $candidate['owner_user_id'] === $owner->value) {
                    $r = $candidate;
                    break;
                }
            }
        }
        if ($r !== null) {
            if (
                $r["owner_user_id"] !== $owner->value ||
                $r["purpose"] !== "account" || $r['account_id'] !== $account->value || $r['fee_id'] !== null
            ) {
                throw new AccessDeniedException();
            }
            $this->sharing->checkout($r);
        }
        $this->campus->requireOwnedAccount($owner, $account);
        if ($this->access->authenticatedUserId()->value !== $owner->value) {
            throw new AccessDeniedException();
        }
        $bank = $r !== null && $this->gateway->collection($r) === 'ach';
        return $r === null
        ? null
        : ["amount_minor" => (int) $r["amount_minor"], 'collection' => $bank ? 'ach' : 'card', ...($bank ? [
            'state' => $root->captures()[$r['id']]['state'] ?? 'reserved',
            'can_resume' => ($root->captures()[$r['id']]['state'] ?? null) === 'reserved'
                && ($root->captures()[$r['id']]['plan']['minor'] ?? 0) === (int) $r['amount_minor']
                && (int) $r['expires_at'] > $this->clock->now()->getTimestamp() + 60] : [])];
    }

    public function available(EntityId $account): int
    {
        $owner = $this->access->authenticatedUserId();
        return $this->transactions->run(function () use ($account, $owner): int {
            $this->campus->requireOwnedAccount($owner, $account);
            $root = $this->accounts->get(new \Domain\Finance\ValueObject\AccountId($account->value));
            $minor = max(0, $root->balance()->minor - CaptureState::held($root->captures()));
            $this->audit->record($owner, 'payment.availability_read', $account);
            $this->campus->requireOwnedAccount($owner, $account);
            if ($this->access->authenticatedUserId()->value !== $owner->value) {
                throw new AccessDeniedException();
            }
            return $minor;
        });
    }
    public function resume(EntityId $account): string
    {
        $this->pending($account) ??
        throw new DomainException(
            "No original owner checkout is available.",
        );
        $r =
        $this->payments->active(
            $account,
            $this->clock->now()->getTimestamp() + 60,
        ) ??
        throw new DomainException(
            "No original owner checkout is available.",
        );
        $c = $this->sharing->checkout($r);
        $d = $c["definition"] ?? null;
        return $this->checkout(
            new EntityId($r["id"]),
            $account,
            (int) $r["amount_minor"],
            new ReceiptChoice(
                $d["email_student"] ?? false,
                $d["email_payer"] ?? false,
                $d["payer_email"] ?? null,
            ),
        );
    }
    public function checkout(
        EntityId $id,
        EntityId $account,
        ?int $minor = null,
        ?ReceiptChoice $receipts = null,
        ?string $collection = null,
    ): string {
        $user = $this->access->authenticatedUserId();
        $this->campus->requireOwnedAccount($user, $account);
        $record = $this->stage(
            $id,
            $account,
            $user,
            $minor,
            $receipts ?? new ReceiptChoice(),
            collection: $collection,
        );
        $url = $this->hosted->open($record);
        $this->campus->requireOwnedAccount($user, $account);
        if ($this->access->authenticatedUserId()->value !== $user->value) {
            throw new AccessDeniedException();
        }
        return $url;
    }
    /**
     * The hosted page of the owner's own pending checkout, once a checkout command staged and opened it: the named
     * payment, or the account's active attempt when staging rejoined that attempt or the owner resumed it.
     */
    public function checkoutUrl(EntityId $account, ?EntityId $payment = null): string
    {
        $owner = $this->access->authenticatedUserId();
        $this->campus->requireOwnedAccount($owner, $account);
        $now = $this->clock->now()->getTimestamp();
        $record = $payment === null ? null : $this->payments->find($payment);
        $record ??= $this->payments->active($account, $now + 60);
        if ($record === null) {
            throw new DomainException(trans('No original owner checkout is available.'));
        }
        if (
            $record['account_id'] !== $account->value || $record['owner_user_id'] !== $owner->value
            || $record['purpose'] !== 'account' || $record['fee_id'] !== null
            || ($record['payer_link_id'] ?? null) !== null
        ) {
            throw new AccessDeniedException();
        }
        if ($record['status'] !== 'pending' || (int) $record['expires_at'] <= $now + 60) {
            throw new DomainException(trans('This checkout has completed or expired. Reload your account.'));
        }
        $url = $this->hosted->page($record);
        $this->campus->requireOwnedAccount($owner, $account);
        if ($this->access->authenticatedUserId()->value !== $owner->value) {
            throw new AccessDeniedException();
        }
        return $url;
    }

    /** The session coordinator authenticates its encrypted browser claim before invoking this action. */
    public function payerCheckout(
        EntityId $id,
        array $grant,
        #[\SensitiveParameter] string $session,
        int $minor,
        ReceiptChoice $receipts,
        ?string $collection = null,
    ): string {
        $s = $this->links->authorized($grant);
        $account = new EntityId((string) $s["account"]->aggregateId());
        $record = $this->stage(
            $id,
            $account,
            $s["owner"],
            $minor,
            $receipts,
            $grant,
            hash("sha256", $session),
            $collection,
        );
        $url = $this->hosted->open($record);
        $this->links->authorized($grant);
        return $url;
    }
    /**
     * The hosted page already attached to a payer session's checkout. The session coordinator authenticates the
     * browser claim and binds the record to it first; reading the page starts no provider session.
     */
    public function payerCheckoutUrl(array $record, array $grant): string
    {
        $this->links->authorized($grant);
        $now = $this->clock->now()->getTimestamp();
        if (
            $record['purpose'] !== 'account' || $record['fee_id'] !== null
            || ($record['payer_link_id'] ?? null) !== $grant['id']
        ) {
            throw new AccessDeniedException();
        }
        if ($record['status'] !== 'pending' || (int) $record['expires_at'] <= $now + 60) {
            throw new DomainException(trans('This checkout has completed or expired. Reload this payment.'));
        }
        $url = $this->hosted->page($record);
        $this->links->authorized($grant);
        return $url;
    }

    private function sameIntent(
        array $record,
        ?int $minor,
        ReceiptChoice $choices,
        ?array $grant,
        ?string $session,
        ?string $collection,
    ): void {
        if ($collection !== null && $collection !== $this->gateway->collection($record)) {
            throw new DomainException(trans('Finish the earlier checkout before changing its payment method.'));
        }
        $ctx = $this->sharing->checkout($record);
        $d = $ctx["definition"] ?? null;
        if (isset($d['collection']) && $d['collection'] !== $this->gateway->collection($record)) {
            throw new \Domain\Shared\EventSourcing\CorruptHistoryException();
        }
        if ($minor !== null && (int) $record["amount_minor"] !== $minor) {
            throw new DomainException(
                "Finish the earlier checkout before changing the payment amount.",
            );
        }
        if (
            ($grant === null) !==
                (($record["payer_link_id"] ?? null) === null) ||
            ($d === null && ($choices->student || $choices->payer)) ||
            ($d !== null &&
                ($d["email_student"] !== $choices->student ||
                    $d["email_payer"] !== $choices->payer ||
                    $d["payer_email"] !== $choices->payerEmail ||
                    $d["session_hash"] !== $session ||
                    $d["link_event_id"] !== ($grant["event_id"] ?? null)))
        ) {
            throw new DomainException(
                "Finish the earlier checkout before changing its payer or receipt choices.",
            );
        }
    }
    private function stage(
        EntityId $id,
        EntityId $account,
        EntityId $owner,
        ?int $minor,
        ReceiptChoice $receipts,
        ?array $grant = null,
        ?string $session = null,
        ?string $collection = null,
    ): array {
        if (!$this->gateway->enabled()) {
            throw new DomainException(
                "Online payments are not configured. Contact student accounts.",
            );
        }
        return $this->transactions->run(function () use (
            $id,
            $account,
            $owner,
            $minor,
            $receipts,
            $grant,
            $session,
            $collection,
        ): array {
            $s = $this->links->scope($account);
            $this->links->lock($s);
            $s = $this->links->scope($account);
            if ($s["owner"]->value !== $owner->value) {
                throw new AccessDeniedException();
            }
            if ($grant !== null) {
                $this->links->authorized($grant);
            } else {
                $this->campus->requireOwnedAccount($owner, $account);
                if (
                    $this->access->authenticatedUserId()->value !==
                    $owner->value
                ) {
                    throw new AccessDeniedException();
                }
            }
            $existing = $this->payments->find($id);
            $now = $this->clock->now()->getTimestamp();
            if ($existing !== null) {
                if (
                    $existing["account_id"] !== $account->value ||
                    $existing["owner_user_id"] !== $owner->value ||
                    $existing["purpose"] !== "account" ||
                    $existing["fee_id"] !== null
                ) {
                    throw new AccessDeniedException();
                }
                $this->sameIntent(
                    $existing,
                    $minor,
                    $receipts,
                    $grant,
                    $session,
                    $collection,
                );
                if (
                    $existing["status"] !== "pending" ||
                    (int) $existing["expires_at"] <= $now + 60
                ) {
                    throw new DomainException(
                        "This checkout has completed or expired. Reload your account.",
                    );
                }
                return $existing;
            }
            $active =
                $grant === null
                    ? $this->payments->active($account, $now + 60)
                    : null;
            if ($active !== null) {
                if (
                    $active["owner_user_id"] !== $owner->value ||
                    $active["purpose"] !== "account" ||
                    $active["fee_id"] !== null
                ) {
                    throw new AccessDeniedException();
                }
                $this->sameIntent($active, $minor, $receipts, null, null, $collection);
                return $active;
            }
            if (
                $grant !== null &&
                $this->payments->openPayers($account, $now) >= 5
            ) {
                throw new DomainException(
                    "Several payer checkouts are already open. Wait for verification before starting another.",
                );
            }
            $balance = $s["account"]->balance();
            $methods = $this->gateway->methods('account', $balance->currency);
            if ($collection === null && count($methods) === 1) {
                $collection = $methods[0];
            }
            if ($collection === null || !in_array($collection, $methods, true)) {
                throw new \Domain\Shared\Exception\ValidationException([[
                    'field' => 'collection', 'message' => trans('Choose an available payment method.'),
                ]]);
            }
            $available = max(
                0,
                $balance->minor - CaptureState::held($s["account"]->captures()),
            );
            $minor ??= $available;
            if ($minor < 1 || $minor > $available) {
                throw new DomainException(
                    "Choose a positive payment within the current unreserved account balance.",
                );
            }
            $d = [
                "payment_id" => $id->value,
                "account_id" => $account->value,
                "student_id" => $s["student"]->id->value,
                "person_id" => $s["person"]->id->value,
                "owner_id" => $owner->value,
                "term_id" => $s["account"]->termId()->value,
                "origin" => $grant === null ? "owner" : "payer",
                "link_id" => $grant["id"] ?? null,
                "link_event_id" => $grant["event_id"] ?? null,
                "session_hash" => $session,
                "minor" => $minor,
                "currency" => $balance->currency,
                "student_email" => $receipts->student
                    ? $this->sharing->records->ownerEmail($owner)
                    : null,
                "payer_email" => $receipts->payerEmail,
                "email_student" => $receipts->student,
                "email_payer" => $receipts->payer,
                'collection' => $collection,
            ];
            $reason =
                $grant === null
                    ? "Student requested a term-account checkout and selected receipt delivery."
                    : "An external payer used the student-authorized term-account link and selected receipt delivery.";
            $ctx = $this->sharing->record(
                "checkout",
                $id,
                $d,
                0,
                new EventContext(
                    $owner,
                    $this->clock->now(),
                    $id,
                    $grant === null ? null : new EntityId($grant["event_id"]),
                    reason: $reason,
                ),
            );
            $record = [
                "purpose" => "account",
                "fee_id" => null,
                "account_id" => $account->value,
                "owner_user_id" => $owner->value,
                "amount_minor" => $minor,
                "currency" => $balance->currency,
                "session_id" => "pending:" . $id->value,
                "status" => "pending",
                "expires_at" => $now + 3600,
                "context_event_id" => $ctx["event_id"],
                "payer_link_id" => $grant["id"] ?? null,
            ];
            $record = $this->gateway->prepare($id, $record, $collection);
            if ($this->gateway->collection(['id' => $id->value] + $record) !== $collection) {
                throw new \Domain\Shared\EventSourcing\CorruptHistoryException();
            }
            $this->payments->add($id, $record);
            $this->audit->record(
                $owner,
                $grant === null
                    ? "payment.checkout_requested"
                    : "payment.payer_checkout_requested",
                $id,
            );
            $this->gateway->assertCurrent(['id' => $id->value] + $record);
            $final = $this->links->scope($account);
            if (
                $final["owner"]->value !== $owner->value ||
                $final["account"]->playhead() !== $s["account"]->playhead()
            ) {
                throw new AccessDeniedException();
            }
            if ($grant !== null) {
                $this->links->authorized($grant);
            } else {
                $this->campus->requireOwnedAccount($owner, $account);
            }
            return ["id" => $id->value] + $record;
        });
    }
}
