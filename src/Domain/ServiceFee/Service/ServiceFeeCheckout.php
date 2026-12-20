<?php

declare(strict_types=1);

namespace Domain\ServiceFee\Service;

use Domain\Admissions\Repository\AdmissionsRepository;
use Domain\Audit\Repository\AuditTrail;
use Domain\Payments\ValueObject\CaptureState;
use Domain\Portal\Repository\PaymentRepository;
use Domain\Portal\Service\HostedCheckout;
use Domain\Portal\Service\PaymentGateway;
use Domain\ServiceFee\Repository\ServiceFeeRepository;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\RecordNotFoundException;
use Domain\Shared\Exception\ValidationException;
use Domain\Shared\Persistence\UnitOfWork;
use Domain\Shared\Security\StudentAccess;
use Domain\Shared\Service\Clock;
use Domain\Shared\ValueObject\EntityId;

use function Codefy\Framework\Helpers\trans;

final readonly class ServiceFeeCheckout
{
    public function __construct(
        private ServiceFeeService $fees,
        private ServiceFeeRepository $records,
        private PaymentRepository $payments,
        private PaymentGateway $gateway,
        private HostedCheckout $hosted,
        private AdmissionsRepository $admissions,
        private StudentAccess $access,
        private UnitOfWork $transactions,
        private AuditTrail $audit,
        private Clock $clock,
        private ServiceFeeLedger $ledger,
    ) {
    }

    public function status(EntityId $fee): array
    {
        $actor = $this->access->authenticatedUserId();
        $data = $this->fees->show($fee, 'owner');
        $root = $this->ledger->load($fee);
        $pending = $this->payments->activeFee($fee, $this->clock->now()->getTimestamp() + 60);
        if ($pending === null) {
            foreach ($root->captures() as $id => $capture) {
                if (
                    !in_array($capture['state'], ['paid', 'cancelled', 'returned'], true)
                ) {
                    $pending = $this->payments->find(new EntityId($id))
                    ?? throw new \Domain\Shared\EventSourcing\CorruptHistoryException();
                    break;
                }
            }
        }
        $summary = null;
        if ($pending !== null) {
            if (
                $pending['fee_id'] !== $fee->value || $pending['owner_user_id'] !== $actor->value
                || $pending['purpose'] !== $data['purpose'] || $pending['account_id'] !== null
            ) {
                throw new AccessDeniedException();
            }
            $method = $this->gateway->collection($pending);
            $capture = $root->captures()[$pending['id']] ?? null;
            $summary = ['collection' => $method, 'state' => $capture['state'] ?? 'open',
                'amount_minor' => (int) $pending['amount_minor'],
                'can_resume' => (int) $pending['expires_at'] > $this->clock->now()->getTimestamp() + 60
                    && ($method !== 'ach' || $capture === null
                        || ($capture['state'] === 'reserved'
                            && $capture['plan']['minor'] === (int) $pending['amount_minor']))];
        }
        $methods = $this->gateway->methods($data['purpose'], $data['policy']['currency']);
        if ($summary !== null) {
            $summary['can_resume'] = $summary['can_resume'] && $methods !== [];
        }
        $latest = $this->fees->show($fee, 'owner');
        if ($latest['version'] !== $root->playhead()) {
            throw new \Domain\Shared\Exception\ConcurrentModificationException(trans(
                'This fee changed. Refresh its payment status.',
            ));
        }
        if ($this->access->authenticatedUserId()->value !== $actor->value) {
            throw new AccessDeniedException();
        }
        return $latest + ['methods' => $methods, 'pending' => $summary,
            'available_minor' => max(0, $root->due() - CaptureState::held($root->captures()))];
    }

    public function checkout(EntityId $fee, ?string $collection = null, ?int $policyRevision = null): array
    {
        $actor = $this->access->authenticatedUserId();
        $data = $this->fees->show($fee, "owner");
        if ($data["cleared"]) {
            return ["url" => null, "cleared" => true];
        }
        if (!$this->gateway->enabled($data['purpose'], $data['policy']['currency'])) {
            throw new ValidationException([
                [
                    "field" => "payment",
                    "message" =>
                        trans("Online payments are not configured. Contact the institution about payment or an " .
                        "authorized waiver."),
                ],
            ]);
        }
        $record = $this->transactions->run(function () use (
            $fee,
            $actor,
            $collection,
            $policyRevision,
        ): array {
            $r =
                $this->records->find($fee) ?? throw new AccessDeniedException();
            $this->admissions->lockPerson(new EntityId($r["person_id"]));
            $current = $this->fees->show($fee, "owner");
            $root = $this->ledger->load($fee);
            if ($root->reassessed() && $policyRevision !== $current['policy']['revision']) {
                throw new \Domain\Shared\Exception\ConcurrentModificationException(
                    trans('The fee was reassessed. Refresh its status and review the new quote before checkout.'),
                );
            }
            if (
                $this->access->authenticatedUserId()->value !== $actor->value ||
                $current["applied_to"] !== null ||
                $current["cleared"]
            ) {
                throw new ValidationException([
                    [
                        "field" => "payment",
                        "message" =>
                            trans("This fee has already been cleared or used. Refresh its status."),
                    ],
                ]);
            }
            $active = $this->payments->activeFee(
                $fee,
                $this->clock->now()->getTimestamp() + 60,
            );
            if ($active !== null) {
                if (
                    $active["owner_user_id"] !== $actor->value ||
                    $active["purpose"] !== $current["purpose"] ||
                    $active["account_id"] !== null ||
                    $active["fee_id"] !== $fee->value
                ) {
                    throw new AccessDeniedException();
                }
                if (
                    $collection !== null && $collection !== $this->gateway->collection($active)
                ) {
                    throw new ValidationException([['field' => 'collection',
                        'message' => trans('Resume the original fee checkout with its retained payment method.')]]);
                }
                if ($this->gateway->collection($active) === 'ach') {
                    $state = $root->captures()[$active['id']]['state'] ?? null;
                    if ($state !== null && $state !== 'reserved') {
                        self::waiting();
                    }
                    return $active;
                }
                if (
                    (int) $active["amount_minor"] ===
                        $current["policy"]["minor"] - $current["net_minor"] &&
                    $active["currency"] === $current["policy"]["currency"]
                ) {
                    return $active;
                }
                $this->payments->expire(new EntityId($active["id"]));
            }
            foreach ($root->captures() as $capture) {
                if (
                    !in_array($capture['state'], ['paid', 'cancelled', 'returned'], true)
                ) {
                    self::waiting();
                }
            }
            $methods = $this->gateway->methods($current['purpose'], $current['policy']['currency']);
            $collection ??= count($methods) === 1 ? $methods[0] : null;
            if ($collection === null || !in_array($collection, $methods, true)) {
                throw new ValidationException([['field' => 'collection',
                    'message' => trans('Choose an available payment method.')]]);
            }
            $id = EntityId::generate();
            $row = [
                "account_id" => null,
                "fee_id" => $fee->value,
                "purpose" => $current["purpose"],
                "owner_user_id" => $actor->value,
                "amount_minor" =>
                    $current["policy"]["minor"] - $current["net_minor"],
                "currency" => $current["policy"]["currency"],
                "session_id" => "pending:" . $id->value,
                "status" => "pending",
                "expires_at" => $this->clock->now()->getTimestamp() + 3600,
            ];
            $row = $this->gateway->prepare($id, $row, $collection);
            $this->payments->add($id, $row);
            $this->audit->record($actor, "service_fee.checkout_requested", $id);
            $this->gateway->assertCurrent(['id' => $id->value] + $row);
            if (
                $this->fees->show($fee, "owner")["version"] !==
                $current["version"]
            ) {
                throw new \Domain\Shared\Exception\ConcurrentModificationException(
                    "The fee changed before checkout. Refresh its status.",
                );
            }
            return ["id" => $id->value] + $row;
        });
        $url = $this->hosted->open($record);
        $current = $this->fees->show($fee, "owner");
        if ($this->access->authenticatedUserId()->value !== $actor->value) {
            throw new AccessDeniedException();
        }
        return [
            "url" => $current["cleared"] ? null : $url,
            "cleared" => $current["cleared"],
        ];
    }

    /**
     * The hosted page already attached to the owner's open fee checkout; reading it starts no provider session.
     *
     * @return array{url: ?string, cleared: bool}
     */
    public function checkoutPage(EntityId $fee): array
    {
        $actor = $this->access->authenticatedUserId();
        $current = $this->fees->show($fee, "owner");
        if ($current["cleared"]) {
            return ["url" => null, "cleared" => true];
        }
        $active =
        $this->payments->activeFee($fee, $this->clock->now()->getTimestamp() + 60) ??
        throw new RecordNotFoundException(
            trans("No fee checkout is open. Start the payment again."),
        );
        if (
            $active["owner_user_id"] !== $actor->value ||
            $active["purpose"] !== $current["purpose"] ||
            $active["account_id"] !== null ||
            $active["fee_id"] !== $fee->value
        ) {
            throw new AccessDeniedException();
        }
        $url = $this->hosted->page($active);
        if ($this->access->authenticatedUserId()->value !== $actor->value) {
            throw new AccessDeniedException();
        }
        return ["url" => $url, "cleared" => false];
    }

    private static function waiting(): never
    {
        throw new ValidationException([['field' => 'payment', 'message' => trans(
            'A payment is being verified. Check Payment activity before starting another fee checkout.',
        )]]);
    }
}
