<?php

declare(strict_types=1);

namespace Application\Console\Commands;

use Codefy\Framework\Console\ConsoleCommand;
use Domain\Payments\Service\PaymentReceiptWorker;

final class SendPaymentReceiptsCommand extends ConsoleCommand
{
    protected string $name = "sis:payments:receipts";
    protected string $description =
    "Send a bounded batch of requested receipts for verified recorded account payments.";
    protected array $options = [
        [
            "apply",
            null,
            "none",
            "Process requested receipts; otherwise show usage only.",
        ],
        ["limit", null, "required", "Batch size from 1 to 5; default 1."],
    ];
    public function handle(): int
    {
        if ($this->getOptions("apply") !== true) {
            $this->terminalRaw(
                "Use --apply --limit=1 to send requested payment receipts.",
            );
            return self::SUCCESS;
        }
        $limit = $this->getOptions("limit") ?? "1";
        if (
            !is_scalar($limit) ||
            !in_array((string) $limit, ["1", "2", "3", "4", "5"], true)
        ) {
            $this->terminalError("Choose a batch size from 1 to 5.");
            return self::INVALID;
        }
        try {
            $r = $this->codefy
                ->make(PaymentReceiptWorker::class)
                ->run((int) $limit);
            $this->terminalRaw(
                "Examined " .
                    $r["examined"] .
                    "; sent " .
                    $r["sent"] .
                    "; review " .
                    $r["review"] .
                    "; delivery disabled " .
                    $r["disabled"] .
                    ".",
            );
        } catch (\Throwable) {
            $this->terminalError(
                "Receipt processing is unavailable. Check protected configuration.",
            );
            return self::FAILURE;
        }
        return self::SUCCESS;
    }
}
