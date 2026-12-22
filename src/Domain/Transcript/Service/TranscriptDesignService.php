<?php

declare(strict_types=1);

namespace Domain\Transcript\Service;

use Domain\Access\Repository\AccessRepository;
use Domain\Audit\Repository\AuditTrail;
use Domain\Catalog\Enum\ClassificationKind;
use Domain\Catalog\Repository\ClassificationRepository;
use Domain\Finance\ValueObject\LedgerSchema;
use Domain\Shared\EventSourcing\EventContext;
use Domain\Shared\EventSourcing\HistoryReadBudget;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Exception\RecordNotFoundException;
use Domain\Shared\Persistence\UnitOfWork;
use Domain\Shared\Security\StudentAccess;
use Domain\Shared\Service\Clock;
use Domain\Shared\Service\ReviewProof;
use Domain\Shared\ValueObject\EntityId;
use Domain\Transcript\ValueObject\TranscriptDesign;

use function Codefy\Framework\Helpers\trans;

final readonly class TranscriptDesignService
{
    public const string MANAGE = "sis:transcript:layouts";

    public function __construct(
        private TranscriptDesignLedger $ledger,
        private StudentAccess $access,
        private AccessRepository $roles,
        private ClassificationRepository $levels,
        private UnitOfWork $transactions,
        private AuditTrail $audit,
        private Clock $clock,
        private ReviewProof $proof,
        private TranscriptDocumentRenderer $renderer,
    ) {
    }

    private function actor(?EntityId $expected = null): EntityId
    {
        $actor = $this->access->requirePermission(self::MANAGE);
        if (
            !$this->roles->allows($actor->value, self::MANAGE) ||
            ($expected !== null && $expected->value !== $actor->value)
        ) {
            throw new AccessDeniedException();
        }
        return $actor;
    }

    private function budget(): HistoryReadBudget
    {
        return new HistoryReadBudget(
            maximumEvents: 6000,
            maximumBytes: 8388608,
            maximumMilliseconds: 3000,
        );
    }

    public function page(?EntityId $after = null): array
    {
        $actor = $this->actor();
        $rows = $this->ledger->records->page($after);
        $budget = $this->budget();
        $items = array_map(function (array $row) use ($budget): array {
            $r = $this->ledger->load(new EntityId($row["id"]), $budget) ?? throw new RecordNotFoundException();
            return [
                "id" => $r["id"],
                "version" => $r["version"],
                "definition" => $r["definition"],
            ];
        }, $rows);
        $this->actor($actor);
        return [
            "after" => $after?->value,
            "items" => array_slice($items, 0, 20),
            "next" => count($rows) > 20 ? $rows[19]["id"] : null,
            "defaults" => TranscriptDesign::defaults(),
        ];
    }

    public function show(EntityId $id): array
    {
        $actor = $this->actor();
        return $this->transactions->run(function () use ($id, $actor): array {
            $this->audit->record($actor, "transcript_layout.viewed", $id);
            $this->actor($actor);
            $record = $this->ledger->load($id) ?? throw new RecordNotFoundException();
            $this->actor($actor);
            return $record;
        });
    }

    public function receipt(EntityId $id, EntityId $operation): array
    {
        $actor = $this->actor();
        return $this->transactions->run(function () use ($id, $operation, $actor): array {
            $record = $this->ledger->load($id);
            foreach ($record['history'] ?? [] as $publication) {
                if ($publication['operation_id'] !== $operation->value || $publication['actor_id'] !== $actor->value) {
                    continue;
                }
                $this->audit->record($actor, 'transcript_layout.receipt_read', $id);
                $this->actor($actor);
                if ($this->ledger->load($id) !== $record) {
                    throw new ConcurrentModificationException();
                }
                $this->ledger->assertOperation($operation);
                $this->actor($actor);
                return ['id' => $id->value] + array_intersect_key(
                    $publication,
                    array_flip(['version', 'event_id', 'operation_id', 'definition', 'recorded_at']),
                );
            }
            throw new RecordNotFoundException(trans('Saved transcript layout publication not found.'));
        });
    }

    public function levels(string $search = "", ?EntityId $after = null): array
    {
        $actor = $this->actor();
        if (
            mb_strlen($search) > 80 ||
            !mb_check_encoding($search, "UTF-8") ||
            preg_match('/[\x00-\x1f\x7f]/', $search)
        ) {
            throw new \InvalidArgumentException(
                trans("Use a search of up to eighty characters."),
            );
        }
        $search = trim($search);
        $items = $this->levels->page(
            ClassificationKind::AcademicLevel,
            $search,
            $after,
        );
        $this->actor($actor);
        $more = count($items) > 50;
        $items = array_slice($items, 0, 50);
        return [
            "search" => $search,
            "after" => $after?->value,
            "items" => array_map(
                static fn(array $r): array => [
                    'id' => $r['id'],
                    'code' => $r['code'],
                    'title' => $r['title'],
                    'active' => (bool) $r['active'],
                ],
                $items,
            ),
            "next" => $more ? $items[array_key_last($items)]["id"] : null,
        ];
    }

    private function sources(EntityId $id, #[\SensitiveParameter] array $d): string
    {
        $levelRows = [];
        foreach ($d["levels"] as $level) {
            if (!$d['active']) {
                $levelRows[] = $level;
                continue;
            }
            $row = $this->levels->get(new EntityId($level["id"]));
            if (
                $row["kind"] !== "academic_level" ||
                ($d["active"] && !(bool) $row["active"]) ||
                $row["code"] !== $level["code"] ||
                $row["title"] !== $level["title"]
            ) {
                throw new ConcurrentModificationException(
                    trans("Reload the selected academic levels."),
                );
            }
            $levelRows[] = $level;
        }
        $rows = $this->ledger->records->active();
        if (
            count($rows) > 64 ||
            ($d["active"] &&
                count($rows) === 64 &&
                !in_array($id->value, array_column($rows, "id"), true))
        ) {
            throw new ConcurrentModificationException(
                trans("Retire a transcript layout before adding another."),
            );
        }
        $budget = $this->budget();
        $peers = [];
        foreach ($rows as $row) {
            if ($row["id"] === $id->value) {
                continue;
            }
            $peer = $this->ledger->load(new EntityId($row["id"]), $budget);
            $p = $peer["definition"];
            if (
                $d["active"] &&
                $d["default"] &&
                $p["default"] &&
                $d["purpose"] === $p["purpose"] &&
                ($d["copies"] === "both" ||
                    $p["copies"] === "both" ||
                    $d["copies"] === $p["copies"]) &&
                (($d["levels"] === [] && $p["levels"] === []) ||
                    array_intersect(
                        array_column($d["levels"], "id"),
                        array_column($p["levels"], "id"),
                    ) !== [])
            ) {
                throw new \InvalidArgumentException(
                    trans("Choose nonoverlapping default transcript layouts."),
                );
            }
            $peers[$peer["id"]] = [$peer["version"], $peer["event_id"]];
        }
        ksort($peers);
        return LedgerSchema::hash([$levelRows, $peers]);
    }

    private function proposal(
        EntityId $id,
        int $version,
        #[\SensitiveParameter] array $d,
        #[\SensitiveParameter] string $reason,
    ): array {
        TranscriptDesign::validate($d);
        if (
            trim($reason) === "" ||
            trim($reason) !== $reason ||
            mb_strlen($reason) > 1000 ||
            !mb_check_encoding($reason, "UTF-8") ||
            preg_match('/[\x00-\x1f\x7f]/', $reason)
        ) {
            throw new \InvalidArgumentException(
                trans(
                    "Give a plain text publication reason of up to 1,000 characters.",
                ),
            );
        }
        $old = $this->ledger->load($id);
        if (
            !$d['active'] && LedgerSchema::hash($d['levels']) !==
            LedgerSchema::hash($old['definition']['levels'] ?? [])
        ) {
            throw new ConcurrentModificationException(trans('Keep retained academic levels when retiring a layout.'));
        }
        $code = $this->ledger->records->byCode($d["code"]);
        if (
            ($old["version"] ?? 0) !== $version ||
            $version < 0 ||
            $version >= 64 ||
            ($old !== null && $old["definition"]["code"] !== $d["code"]) ||
            ($code !== null && $code["id"] !== $id->value)
        ) {
            throw new ConcurrentModificationException();
        }
        return [
            "id" => $id->value,
            "version" => $version,
            "definition" => $d,
            "reason" => $reason,
            "basis_hash" => $this->sources($id, $d),
        ];
    }

    public function review(
        ?EntityId $id,
        int $version,
        #[\SensitiveParameter] array $d,
        #[\SensitiveParameter] string $reason,
    ): array {
        $actor = $this->actor();
        return $this->transactions->run(function () use (
            $id,
            $version,
            $d,
            $reason,
            $actor,
        ): array {
            $id ??= EntityId::generate();
            $op = EntityId::generate();
            $p = $this->proposal($id, $version, $d, $reason);
            $html = $this->renderer->html(
                TranscriptDesignPreview::document($d),
            );
            $this->audit->record($actor, "transcript_layout.reviewed", $id);
            $this->actor($actor);
            if ($p !== $this->proposal($id, $version, $d, $reason)) {
                throw new ConcurrentModificationException();
            }
            return [
                "proposal" => $p,
                "operation_id" => $op->value,
                "preview_html" => $html,
                "review_token" => $this->proof->issue(
                    "transcript_design",
                    "publish",
                    $id,
                    $actor,
                    $op,
                    LedgerSchema::hash($p),
                ),
            ];
        });
    }

    public function confirm(
        EntityId $id,
        int $version,
        #[\SensitiveParameter] array $d,
        #[\SensitiveParameter] string $reason,
        EntityId $op,
        #[\SensitiveParameter] string $token,
    ): array {
        return $this->confirming($id, $version, $d, $reason, $op, $token, false);
    }

    /**
     * Reads back a confirmed publication with the confirmation's own checks. Records nothing.
     */
    public function confirmed(
        EntityId $id,
        int $version,
        #[\SensitiveParameter] array $d,
        #[\SensitiveParameter] string $reason,
        EntityId $op,
        #[\SensitiveParameter] string $token,
    ): array {
        return $this->confirming($id, $version, $d, $reason, $op, $token, true);
    }

    private function confirming(
        EntityId $id,
        int $version,
        #[\SensitiveParameter] array $d,
        #[\SensitiveParameter] string $reason,
        EntityId $op,
        #[\SensitiveParameter] string $token,
        bool $replay,
    ): array {
        $actor = $this->actor();
        TranscriptDesign::validate($d);
        return $this->transactions->run(function () use (
            $id,
            $version,
            $d,
            $reason,
            $op,
            $token,
            $actor,
            $replay,
        ): array {
            $this->roles->lock();
            $this->actor($actor);
            foreach ($this->ledger->load($id)["history"] ?? [] as $old) {
                if ($old["operation_id"] !== $op->value) {
                    continue;
                }
                if (
                    $old["version"] !== $version + 1 ||
                    $old["actor_id"] !== $actor->value ||
                    LedgerSchema::hash($old["definition"]) !==
                        LedgerSchema::hash($d) ||
                    $old["reason"] !== $reason
                ) {
                    throw new AccessDeniedException();
                }
                $p = [
                    "id" => $id->value,
                    "version" => $version,
                    "definition" => $d,
                    "reason" => $reason,
                    "basis_hash" => $old["basis_hash"],
                ];
                $this->proof->validate(
                    $token,
                    "transcript_design",
                    "publish",
                    $id,
                    $actor,
                    $op,
                    LedgerSchema::hash($p),
                    true,
                );
                $this->actor($actor);
                $this->ledger->assertOperation($op);
                return [
                    "id" => $id->value,
                    "version" => $old["version"],
                    "event_id" => $old["event_id"],
                ];
            }
            if ($replay) {
                throw new RecordNotFoundException(trans('Saved transcript layout publication not found.'));
            }
            $ids = $d['active'] ? array_column($d["levels"], "id") : [];
            sort($ids);
            foreach ($ids as $level) {
                $this->levels->lock(new EntityId($level));
            }
            $p = $this->proposal($id, $version, $d, $reason);
            $this->proof->validate(
                $token,
                "transcript_design",
                "publish",
                $id,
                $actor,
                $op,
                LedgerSchema::hash($p),
            );
            $saved = $this->ledger->record(
                $id,
                $d,
                $version,
                $p["basis_hash"],
                new EventContext(
                    $actor,
                    $this->clock->now(),
                    $op,
                    reason: $reason,
                ),
            );
            $this->audit->record($actor, "transcript_layout.published", $id);
            $this->actor($actor);
            $this->proof->validate(
                $token,
                "transcript_design",
                "publish",
                $id,
                $actor,
                $op,
                LedgerSchema::hash($p),
            );
            if (
                $this->sources($id, $d) !== $p["basis_hash"] ||
                $this->ledger->load($id)["event_id"] !== $saved["event_id"]
            ) {
                throw new ConcurrentModificationException();
            }
            $this->ledger->assertOperation($op);
            return $saved;
        });
    }
}
