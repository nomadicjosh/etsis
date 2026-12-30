<?php

declare(strict_types=1);

namespace Domain\Import\Service;

use DateTimeZone;
use Domain\Access\Repository\AccessRepository;
use Domain\Audit\Repository\AuditTrail;
use Domain\Communications\Service\MessageCipher;
use Domain\Import\Repository\ImportQueueRepository;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Exception\ValidationException;
use Domain\Shared\Persistence\UnitOfWork;
use Domain\Shared\Service\Clock;
use Domain\Shared\ValueObject\EntityId;
use Throwable;

/** Durable server worker; no browser, login session or source payload is needed in a job message. */
final readonly class ImportWorker
{
    public function __construct(
        private ImportQueueRepository $queue,
        private ImportBatchProcessor $processor,
        private AccessRepository $roles,
        private UnitOfWork $transactions,
        private AuditTrail $audit,
        private MessageCipher $cipher,
        private Clock $clock,
        private PreparedImportBatchProcessor $remote,
    ) {
    }

    public function runOne(): string
    {
        foreach ($this->queue->abandoned($this->timestamp()) as $review) {
            $this->transactions->run(function () use ($review): void {
                $id = new EntityId($review["id"]);
                $current = $this->queue->job($id);
                if (
                    $current !== null &&
                    $current["state"] === "review" &&
                    $current["expires_at"] <= $this->timestamp()
                ) {
                    $this->queue->discardReview($id);
                }
            });
        }
        foreach ($this->queue->pending($this->timestamp()) as $candidate) {
            $id = new EntityId($candidate["id"]);
            $token = bin2hex(random_bytes(16));
            $claimed = $this->transactions->run(function () use (
                $candidate,
                $id,
                $token,
            ): bool {
                $row = $this->queue->job($id);
                if (
                    $row === null ||
                    !in_array($row["state"], ["queued", "running"], true) ||
                    ($row["state"] === "running" &&
                        $row["lease_until"] > $this->timestamp()) ||
                    (int) $row["revision"] !== (int) $candidate["revision"]
                ) {
                    return false;
                }
                return $this->queue->claim(
                    $id,
                    (int) $row["revision"],
                    $token,
                    $this->clock
                        ->now()
                        ->modify("+2 minutes")
                        ->setTimezone(new DateTimeZone("UTC"))
                        ->format("Y-m-d\TH:i:s.u"),
                );
            });
            if (!$claimed) {
                continue;
            }
            try {
                $packet = null;
                $prepared = null;
                if ($this->remote->supports($candidate["target"])) {
                    $packet = $this->transactions->run(function () use (
                        $id,
                        $token,
                    ): array {
                        $this->roles->lock();
                        $job = $this->queue->job($id);
                        if (
                            $job === null ||
                            $job["state"] !== "running" ||
                            $job["lease_token"] !== $token ||
                            $job["expires_at"] <= $this->timestamp() ||
                            $job["lease_until"] <= $this->timestamp() ||
                            (int) $job["total"] !== 1 ||
                            (int) $job["processed"] !== 0
                        ) {
                            throw new ConcurrentModificationException();
                        }
                        $this->remote->authorize(
                            new EntityId($job["owner_user_id"]),
                            $job["target"],
                        );
                        $artifact = $this->queue->artifact($id);
                        return [
                            "job" => $job,
                            "artifact" => $artifact,
                            "payload" => $this->payload($job, $artifact),
                        ];
                    });
                    // Provider I/O must never hold permission, queue, financial or database locks.
                    $prepared = $this->remote->prepare(
                        $packet["job"]["target"],
                        $packet["payload"]["request"],
                        new EntityId($packet["job"]["owner_user_id"]),
                    );
                }
                return $this->transactions->run(function () use (
                    $id,
                    $token,
                    $packet,
                    $prepared,
                ): string {
                    $this->roles->lock();
                    $job = $this->queue->job($id);
                    if (
                        $job === null ||
                        $job["state"] !== "running" ||
                        $job["lease_token"] !== $token
                    ) {
                        return "idle";
                    }
                    if (
                        $packet !== null &&
                        ($packet["job"] !== $job ||
                            $packet["artifact"] !==
                                $this->queue->artifact($id) ||
                            $job["lease_until"] <= $this->timestamp())
                    ) {
                        throw new ConcurrentModificationException();
                    }
                    if ($job["expires_at"] <= $this->timestamp()) {
                        return $this->finish(
                            $job,
                            "needs_attention",
                            "expired",
                        );
                    }
                    if (
                        (int) $job["total"] < 1 ||
                        (int) $job["total"] > 5000 ||
                        (int) $job["processed"] < 0 ||
                        (int) $job["processed"] !==
                            (int) $job["imported"] +
                                (int) $job["linked"] +
                                (int) $job["skipped"] +
                                (int) $job["omitted"]
                    ) {
                        throw new CorruptHistoryException();
                    }
                    $artifact = $this->queue->artifact($id);
                    $payload = $this->payload($job, $artifact);
                    $remaining = (int) $job["total"] - (int) $job["processed"];
                    $batchSize = match ($job['target']) {
                        \Domain\Aid\Service\IsirService::TARGET => 20,
                        'photos' => 1,
                        'people' => 10,
                        StudentImportService::TARGET => StudentImportService::BATCH,
                        CourseHistoryImportService::COURSES,
                        CourseHistoryImportService::TRANSFERS => CourseHistoryImportService::BATCH,
                        OpeningBalanceImportService::TARGET => OpeningBalanceImportService::BATCH,
                        default => 100,
                    };
                    $limit = min($batchSize, $remaining);
                    if ($limit < 1) {
                        throw new CorruptHistoryException();
                    }
                    if ($packet !== null) {
                        if ($prepared === null) {
                            throw new CorruptHistoryException();
                        }
                        $result = $this->remote->applyPrepared(
                            $job["target"],
                            $payload["request"],
                            $payload["expected"],
                            new EntityId($job["owner_user_id"]),
                            $prepared,
                        );
                        $counts = $result["counts"];
                        $limit = $result["complete"] ? 1 : 0;
                    } else {
                        $counts = $this->processor->execute(
                            $job["target"],
                            // Imported student records name the job that created them, taken from the server.
                            in_array($job["target"], [
                                StudentImportService::TARGET,
                                CourseHistoryImportService::COURSES,
                                CourseHistoryImportService::TRANSFERS,
                                OpeningBalanceImportService::TARGET,
                            ], true)
                                ? ["job_id" => $job["id"]] + $payload["request"]
                                : $payload["request"],
                            array_slice(
                                $payload["expected"],
                                (int) $job["processed"],
                                $limit,
                            ),
                            (int) $job["processed"],
                            $limit,
                            new EntityId($job["owner_user_id"]),
                        );
                    }
                    if (array_sum($counts) !== $limit) {
                        throw new CorruptHistoryException();
                    }
                    $current = $this->queue->job($id);
                    if (
                        $current !== $job ||
                        $this->queue->artifact($id) !== $artifact ||
                        $job["expires_at"] <= $this->timestamp()
                    ) {
                        throw new ConcurrentModificationException();
                    }
                    $changes = [
                        "processed" => (int) $job["processed"] + $limit,
                        "revision" => (int) $job["revision"] + 1,
                        "lease_token" => null,
                        "lease_until" => null,
                    ];
                    $iterationValues = [
                        "imported",
                        "linked",
                        "skipped",
                        "omitted",
                    ];
                    foreach ($iterationValues as $field) {
                        if (!is_int($counts[$field]) || $counts[$field] < 0) {
                            throw new CorruptHistoryException();
                        }
                        $changes[$field] = (int) $job[$field] + $counts[$field];
                    }
                    $next = array_replace($job, $changes);
                    if ($changes["processed"] === (int) $job["total"]) {
                        $state = $this->finish($next, "completed", null);
                        ($packet === null
                            ? $this->processor
                            : $this->remote
                        )->authorize(
                            new EntityId($job["owner_user_id"]),
                            $job["target"],
                        );
                        if ($packet !== null) {
                            $this->remote->verifyPrepared(
                                $payload["request"],
                                new EntityId($job["owner_user_id"]),
                                $result,
                            );
                        }
                        return $state;
                    }
                    $changes["state"] = "queued";
                    $this->queue->update($id, $changes);
                    ($packet === null
                        ? $this->processor
                        : $this->remote
                    )->authorize(
                        new EntityId($job["owner_user_id"]),
                        $job["target"],
                    );
                    if ($packet !== null) {
                        $this->remote->verifyPrepared(
                            $payload["request"],
                            new EntityId($job["owner_user_id"]),
                            $result,
                        );
                    }
                    return "processed";
                });
            } catch (Throwable $error) {
                return $this->transactions->run(function () use (
                    $id,
                    $token,
                    $error,
                ): string {
                    $job = $this->queue->job($id);
                    if (
                        $job === null ||
                        $job["state"] !== "running" ||
                        $job["lease_token"] !== $token
                    ) {
                        return "idle";
                    }
                    $code = match (true) {
                        $error instanceof AccessDeniedException => "permission",
                        $error instanceof ValidationException,
                        $error instanceof ConcurrentModificationException,
                        $error instanceof \Domain\Shared\EventSourcing\StreamContainedException
                            => "conflict",
                        $error instanceof CorruptHistoryException
                            => "source_unavailable",
                        default => "processing_error",
                    };
                    return $this->finish($job, "needs_attention", $code);
                });
            }
        }
        return "idle";
    }

    private function payload(array $job, ?array $artifact): array
    {
        if (
            $artifact === null ||
            strlen($artifact["encrypted_payload"]) > 12 * 1024 * 1024 ||
            !hash_equals(
                $artifact["payload_hash"],
                hash("sha256", $artifact["encrypted_payload"]),
            )
        ) {
            throw new CorruptHistoryException();
        }
        $p = json_decode(
            $this->cipher->open($artifact["encrypted_payload"]),
            true,
            16,
            JSON_THROW_ON_ERROR,
        );
        if (
            !is_array($p) ||
            !is_array($p["request"] ?? null) ||
            !is_array($p["expected"] ?? null) ||
            $p["job_id"] !== $job["id"] ||
            $p["owner"] !== $job["owner_user_id"] ||
            $p["target"] !== $job["target"] ||
            !array_is_list($p["expected"]) ||
            count($p["expected"]) !== (int) $job["total"]
        ) {
            throw new CorruptHistoryException();
        }
        return $p;
    }

    private function finish(array $job, string $state, ?string $code): string
    {
        $id = new EntityId($job["id"]);
        $job = array_replace($job, [
            "state" => $state,
            "error_code" => $code,
            "finished_at" => $this->timestamp(),
            "lease_token" => null,
            "lease_until" => null,
            "revision" => (int) $job["revision"] + 1,
        ]);
        $this->queue->update(
            $id,
            array_diff_key(
                $job,
                array_flip([
                    "id",
                    "owner_user_id",
                    "target",
                    "review_hash",
                    "created_at",
                ]),
            ),
        );
        $this->queue->purgeArtifact($id);
        $this->queue->notify([
            "id" => EntityId::generate()->value,
            "owner_user_id" => $job["owner_user_id"],
            "job_id" => $id->value,
            "target" => $job["target"],
            "state" => $state,
            "processed" => (int) $job["processed"],
            "total" => (int) $job["total"],
            "recorded_at" => $this->timestamp(),
            "read_at" => null,
        ]);
        $this->audit->record(
            new EntityId($job["owner_user_id"]),
            "import." . $state,
            $id,
        );
        $saved = $this->queue->job($id);
        $iterationValues = [
            "state",
            "processed",
            "total",
            "revision",
            "owner_user_id",
            "target",
            "review_hash",
            "error_code",
        ];
        foreach ($iterationValues as $field) {
            if ((string) $saved[$field] !== (string) $job[$field]) {
                throw new ConcurrentModificationException();
            }
        }
        if ($this->queue->artifact($id) !== null) {
            throw new ConcurrentModificationException();
        }
        return $state;
    }

    private function timestamp(): string
    {
        return $this->clock
            ->now()
            ->setTimezone(new DateTimeZone("UTC"))
            ->format("Y-m-d\TH:i:s.u");
    }
}
