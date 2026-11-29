<?php

declare(strict_types=1);

namespace Application\Console\Commands;

use Codefy\Framework\Console\ConsoleCommand;
use Domain\Admissions\Service\AdmissionDocumentArchive;
use Domain\Admissions\Service\AdmissionDocumentArchiveWorker;
use Domain\Shared\Backup\BackupBudget;
use Domain\Shared\ValueObject\EntityId;

final class ArchiveAdmissionDocumentsCommand extends ConsoleCommand
{
    protected string $name = "sis:admissions:storage";
    protected string $description = "Move encrypted documents to S3, cache originals or check backup readiness.";
    protected array $options = [
        ["apply", null, "none", "Perform the selected bounded operation."],
        ["mode", null, "required", "offload, cache or verify.", "verify"],
        ["limit", null, "required", "Maximum documents processed (1-3).", "1"],
        ["after", null, "required", "Continue after this opaque document ID."],
        [
            "application",
            null,
            "required",
            "For a single orphan/cache receipt only; requires --document.",
        ],
        [
            "document",
            null,
            "required",
            "For a single cache receipt only; requires --application.",
        ],
    ];

    protected function configure(): void
    {
        parent::configure();
        $this->getDefinition()->getOption("mode")->setDefault("verify");
        $this->getDefinition()->getOption("limit")->setDefault("1");
    }

    public function handle(): int
    {
        $mode = $this->getOptions("mode");
        $limit = $this->getOptions("limit");
        if (
            !is_string($mode) ||
            !in_array($mode, ["offload", "cache", "verify"], true) ||
            !is_string($limit) ||
            preg_match('/^[1-3]$/D', $limit) !== 1
        ) {
            $this->terminalError(
                "Use --mode=offload|cache|verify and --limit=1..3.",
            );
            return self::INVALID;
        }
        if ($this->getOptions("apply") !== true) {
            $this->terminalRaw(
                "Use --apply to perform the selected operation. No artifacts were read or changed.",
            );
            return self::SUCCESS;
        }
        try {
            if (
                $mode === "offload" &&
                $this->codefy
                    ->make(\Domain\Shared\Operations\MaintenanceMode::class)
                    ->status()
                    ->paused()
            ) {
                throw new \RuntimeException(
                    "Offloading is paused during maintenance.",
                );
            }
            $app = $this->getOptions("application");
            $doc = $this->getOptions("document");
            $after = $this->getOptions("after");
            if ($app !== null || $doc !== null) {
                if (
                    $mode !== "cache" ||
                    !is_string($app) ||
                    !is_string($doc) ||
                    $after !== null
                ) {
                    throw new \InvalidArgumentException();
                }
                $this->codefy
                    ->make(AdmissionDocumentArchive::class)
                    ->cache(new EntityId($app), new EntityId($doc));
                $this->terminalRaw(
                    "The encrypted document cache receipt is ready.",
                );
                return self::SUCCESS;
            }
            $worker = $this->codefy->make(
                AdmissionDocumentArchiveWorker::class,
            );
            if ($mode === "verify") {
                if ($after !== null) {
                    throw new \InvalidArgumentException();
                }
                $worker->verify(new BackupBudget(10, 1073741824, 10000));
                $this->terminalRaw(
                    "Private document copies are ready for the normal bounded backup inventory.",
                );
                return self::SUCCESS;
            }
            $r = $worker->run(
                $mode,
                (int) $limit,
                $after === null ? null : new EntityId($after),
            );
            $this->terminalRaw(
                "Examined " .
                    $r["examined"] .
                    "; changed " .
                    $r["changed"] .
                    "; skipped " .
                    $r["skipped"] .
                    "; pending " .
                    $r["pending"] .
                    ".",
            );
            if ($r["next_after"] !== null) {
                $this->terminalRaw(
                    "Continue with --after=" .
                        $r["next_after"] .
                        ". Revisit pending earlier pages separately.",
                );
            }
            return $r["pending"] > 0 ? self::FAILURE : self::SUCCESS;
        } catch (\Throwable) {
            $this->terminalError(
                "Document storage stopped. Check original destinations, private receipts and recovery setup.",
            );
            return self::FAILURE;
        }
    }
}
