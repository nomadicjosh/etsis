<?php

declare(strict_types=1);

namespace Domain\Payments\Service;

use Domain\Communications\Service\MailTransport;
use Domain\Payments\Repository\PaymentSharingRepository;
use Domain\Shared\Persistence\UnitOfWork;
use Domain\Shared\Service\Clock;
use Domain\Shared\ValueObject\EntityId;

/** Unknown delivery outcomes require explicit staff review; they are never automatically resent. */
final readonly class PaymentReceiptWorker
{
    public function __construct(
        private PaymentSharingRepository $records,
        private PaymentReceiptService $receipts,
        private MailTransport $mail,
        private UnitOfWork $transactions,
        private Clock $clock,
    ) {
    }
    public function run(int $limit = 1): array
    {
        if ($limit < 1 || $limit > 5) {
            throw new \InvalidArgumentException();
        }
        $result = [
            "examined" => 0,
            "sent" => 0,
            "review" => 0,
            "disabled" => 0,
        ];
        try {
            $this->mail->assertReady();
        } catch (\Throwable) {
            $result["disabled"] = 1;
            return $result;
        }
        $until = microtime(true) + 20;
        while ($result["examined"] < $limit && microtime(true) < $until) {
            $job = $this->transactions->run(
                fn() => $this->records->claimReceipt(
                    $this->clock->now()->getTimestamp(),
                ),
            );
            if ($job === null) {
                break;
            }
            $result["examined"]++;
            if ($job["status"] === "uncertain") {
                $result["review"]++;
                continue;
            }
            $status = "failed";
            $message = null;
            try {
                $message = $this->receipts->message($job);
            } catch (\Throwable) {
                $status = "failed";
            }
            if ($message !== null) {
                try {
                    $this->mail->send(
                        new EntityId($job["attempt_id"]),
                        $message["recipient"],
                        $message["subject"],
                        $message["body"],
                    );
                    $status = "sent";
                } catch (\Throwable) {
                    $status = "uncertain";
                }
            }
            unset($message);
            $this->transactions->run(
                fn() => $this->records->saveReceipt(
                    new EntityId($job["id"]),
                    ["status" => $status, "lease_until" => 0] +
                        ($status === "sent"
                            ? ["sent_at" => $this->clock->now()->getTimestamp()]
                            : []),
                    (int) $job["version"],
                ),
            );
            $result[$status === "sent" ? "sent" : "review"]++;
        }
        return $result;
    }
}
