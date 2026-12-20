<?php

declare(strict_types=1);

namespace Domain\Payments\Service;

use Domain\Audit\Repository\AuditTrail;
use Domain\Communications\Service\MessageCipher;
use Domain\Payments\ValueObject\CaptureState;
use Domain\Payments\ValueObject\ReceiptChoice;
use Domain\Portal\Repository\PaymentRepository;
use Domain\Portal\Service\PaymentGateway;
use Domain\Portal\Service\PortalPaymentService;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Persistence\UnitOfWork;
use Domain\Shared\Service\Clock;
use Domain\Shared\ValueObject\EntityId;

use function Codefy\Framework\Helpers\trans;

final readonly class PayerSessionService
{
    public const int LIFETIME = \Domain\Payments\ValueObject\PayerSession::LIFETIME;
    public function __construct(
        private PayerLinkService $links,
        private PaymentSharingLedger $sharing,
        private PaymentRepository $payments,
        private PortalPaymentService $checkout,
        private PaymentGateway $gateway,
        private PaymentReceiptService $receipts,
        private MessageCipher $cipher,
        private Clock $clock,
        private UnitOfWork $transactions,
        private AuditTrail $audit,
    ) {
    }
    private function seal(array $claim): string
    {
        return $this->cipher->seal(json_encode($claim, JSON_THROW_ON_ERROR));
    }
    public function exchange(#[\SensitiveParameter] string $token): string
    {
        if (
            strlen($token) !== 70 ||
            preg_match(
                '/^([0-9A-HJKMNP-TV-Z]{26})\.([A-Za-z0-9_-]{43})$/D',
                $token,
                $parts,
            ) !== 1
        ) {
            throw new AccessDeniedException();
        }
        $grant = $this->links->authenticate(new EntityId($parts[1]), $parts[2]);
        return $this->seal([
            "purpose" => "payer.session",
            "id" => $grant["id"],
            "event_id" => $grant["event_id"],
            "nonce" => rtrim(
                strtr(base64_encode(random_bytes(32)), "+/", "-_"),
                "=",
            ),
            "payment_id" => EntityId::generate()->value,
            "issued" => $this->clock->now()->getTimestamp(),
        ]);
    }
    private function claim(#[\SensitiveParameter] string $cookie): array
    {
        try {
            if (strlen($cookie) > 8192) {
                throw new \InvalidArgumentException();
            }
            $c = json_decode(
                $this->cipher->open($cookie),
                true,
                8,
                JSON_THROW_ON_ERROR,
            );
            \Domain\Finance\ValueObject\LedgerSchema::keys($c, [
                "purpose",
                "id",
                "event_id",
                "nonce",
                "payment_id",
                "issued",
            ]);
            foreach (["id", "event_id", "payment_id"] as $key) {
                new EntityId($c[$key]);
            }
            $age = $this->clock->now()->getTimestamp() - $c["issued"];
            if (
                $c["purpose"] !== "payer.session" ||
                !is_int($c["issued"]) ||
                $age < 0 ||
                $age >= self::LIFETIME ||
                preg_match('/^[A-Za-z0-9_-]{43}$/D', $c["nonce"]) !== 1
            ) {
                throw new \InvalidArgumentException();
            }
            return $c;
        } catch (\Throwable) {
            throw new AccessDeniedException();
        }
    }
    private function payment(array $claim): ?array
    {
        $r = $this->payments->find(new EntityId($claim["payment_id"]));
        if ($r === null) {
            return null;
        }
        $ctx =
        $this->sharing->checkout($r) ?? throw new AccessDeniedException();
        $d = $ctx["definition"];
        if (
            $d["origin"] !== "payer" ||
            $d["link_id"] !== $claim["id"] ||
            $d["link_event_id"] !== $claim["event_id"] ||
            !hash_equals($d["session_hash"], hash("sha256", $claim["nonce"]))
        ) {
            throw new AccessDeniedException();
        }
        return $r;
    }
    public function state(#[\SensitiveParameter] string $cookie): array
    {
        $c = $this->claim($cookie);
        $r = $this->payment($c);
        $scope = null;
        try {
            $scope = $this->links->authorized($c);
        } catch (AccessDeniedException) {
            if ($r === null) {
                throw new AccessDeniedException();
            }
        }
        $result = [
            "access_active" => $scope !== null,
            "term_label" => null,
            "currency" => null,
            "due_minor" => null,
            "available_minor" => null,
            "enabled" => false,
            'methods' => [],
            "payment" => null,
            "receipts" => [],
            "can_start" => false,
            "can_next" => false,
            "can_resume" => false,
        ];
        if ($scope !== null) {
            $root = $scope["account"];
            $result["term_label"] = $this->sharing->records->termLabel(
                $root->termId(),
            );
            $result["currency"] = $root->balance()->currency;
            $result["due_minor"] = max(0, $root->balance()->minor);
            $result["available_minor"] = max(
                0,
                $root->balance()->minor - CaptureState::held($root->captures()),
            );
            $result["enabled"] = $this->gateway->enabled(
                "account",
                $root->balance()->currency,
            );
            $result['methods'] = $this->gateway->methods('account', $root->balance()->currency);
            $result["can_start"] =
            $r === null &&
            $result["available_minor"] > 0 &&
            $result["enabled"];
        }
        if ($r !== null) {
            $s = $this->links->scope(new EntityId($r["account_id"]));
            $state = $s["account"]->captures()[$r["id"]] ?? null;
            $status =
            $state["state"] ??
            (in_array($r["status"], ["paid", "cancelled", "expired"], true)
            ? $r["status"]
            : "open");
            $bank = ($state['plan']['collection'] ?? null) === 'ach';
            if ($status === "paid") {
                $this->receipts->verified($r);
            }
            $result["currency"] = $r["currency"];
            $result["payment"] = [
                "state" => $status,
                "collection" => $bank ? 'ach' : 'card',
                "authorized_minor" => (int) $r["amount_minor"],
                "received_minor" => $state["received_minor"] ?? 0,
                "can_verify" => !in_array($status, ["cancelled", 'returned'], true) && ($status !== 'paid' || $bank),
            ];
            $result["can_resume"] =
            $scope !== null &&
            $result["enabled"] &&
            ($status === "open" || ($bank && $status === 'reserved')) &&
            $r["status"] === "pending" &&
            (int) $r["expires_at"] >
            $this->clock->now()->getTimestamp() + 60;
            $result["receipts"] = $this->receipts->states($r, "payer");
            $result["can_next"] =
            $scope !== null &&
            $result["available_minor"] > 0 &&
            $result["enabled"] &&
            in_array($status, ["paid", "cancelled", 'returned'], true);
        }
        if ($scope !== null) {
            $this->links->authorized($c);
        }
        return $result;
    }
    public function checkout(
        #[\SensitiveParameter] string $cookie,
        int $minor,
        ReceiptChoice $receipts,
        ?string $collection = null,
    ): string {
        $c = $this->claim($cookie);
        $this->links->authorized($c);
        $this->payment($c);
        return $this->checkout->payerCheckout(
            new EntityId($c["payment_id"]),
            $c,
            $c["nonce"],
            $minor,
            $receipts,
            $collection,
        );
    }
    /**
     * The hosted page of the checkout this payer session staged and opened. It records nothing and starts no
     * provider session; a session without an opened checkout has none.
     */
    public function checkoutUrl(#[\SensitiveParameter] string $cookie): string
    {
        $c = $this->claim($cookie);
        $this->links->authorized($c);
        $r = $this->payment($c);
        if ($r === null) {
            throw new \DomainException(trans('This checkout is not open yet. Start the payment again.'));
        }
        return $this->checkout->payerCheckoutUrl($r, $c);
    }
    public function resume(#[\SensitiveParameter] string $cookie): string
    {
        if (!$this->state($cookie)["can_resume"]) {
            throw new AccessDeniedException();
        }
        $c = $this->claim($cookie);
        $r = $this->payment($c) ?? throw new AccessDeniedException();
        $d = $this->sharing->checkout($r)["definition"];
        return $this->checkout(
            $cookie,
            $d["minor"],
            new ReceiptChoice(
                $d["email_student"],
                $d["email_payer"],
                $d["payer_email"],
            ),
        );
    }
    public function next(#[\SensitiveParameter] string $cookie): string
    {
        $c = $this->claim($cookie);
        $this->links->authorized($c);
        $state = $this->state($cookie);
        if (!$state["can_next"]) {
            throw new \Domain\Shared\Exception\ConcurrentModificationException();
        }
        $c["payment_id"] = EntityId::generate()->value;
        $c["nonce"] = rtrim(
            strtr(base64_encode(random_bytes(32)), "+/", "-_"),
            "=",
        );
        $c["issued"] = $this->clock->now()->getTimestamp();
        return $this->seal($c);
    }
    public function verify(#[\SensitiveParameter] string $cookie): array
    {
        $c = $this->claim($cookie);
        $r = $this->payment($c) ?? throw new AccessDeniedException();
        return $this->transactions->run(function () use ($r, $c): array {
            $current = $this->payment($c);
            if ($current !== $r) {
                throw new \Domain\Shared\Exception\ConcurrentModificationException();
            }
            $this->payments->wake(
                new EntityId($r["id"]),
                $this->clock->now()->getTimestamp(),
            );
            $this->audit->record(
                new EntityId($r["owner_user_id"]),
                "payment.payer_verification_requested",
                new EntityId($r["id"]),
            );
            $this->payment($c);
            return ["status" => "queued"];
        });
    }
}
