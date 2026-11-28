<?php

declare(strict_types=1);

namespace Infrastructure\Import;

use Domain\Access\Repository\AccessRepository;
use Domain\Aid\Service\IsirService;
use Domain\Import\Service\ImportBatchProcessor;
use Domain\Import\ValueObject\ImportPlanFingerprint;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\ValueObject\EntityId;
use Domain\User\Repository\LoginAccountStateReader;

/** Dispatch local ISIR records without changing the shared durable queue or remote-provider path. */
final readonly class IsirImportProcessor implements ImportBatchProcessor
{
    public function __construct(
        private ReviewedImportBatchProcessor $ordinary,
        private IsirService $isir,
        private AccessRepository $roles,
        private LoginAccountStateReader $accounts,
        private \Domain\Aid\Service\IsirInbox $inbox,
    ) {
    }
    public function authorize(EntityId $actor, string $target): void
    {
        if ($target !== IsirService::TARGET) {
            $this->ordinary->authorize($actor, $target);
            return;
        }
        $access = new ImportCommandAccess($actor, $this->roles, $this->accounts);
        foreach (['sis:import:manage', IsirService::READ, IsirService::IMPORT, 'sis:student:read'] as $duty) {
            $access->requirePermission($duty);
        }
        $this->inbox->authorize();
    }
    public function execute(
        string $target,
        #[\SensitiveParameter] array $request,
        array $expected,
        int $offset,
        int $limit,
        EntityId $actor
    ): array {
        if ($target !== IsirService::TARGET) {
            return $this->ordinary->execute($target, $request, $expected, $offset, $limit, $actor);
        }
        $this->authorize($actor, $target);
        $rows = array_slice($request['records'], $offset, $limit);
        if (count($rows) !== $limit || array_map(ImportPlanFingerprint::of(...), $rows) !== $expected) {
            throw new ConcurrentModificationException();
        }
        $service = $this->isir->forAccess(new ImportCommandAccess($actor, $this->roles, $this->accounts));
        $counts = ['imported' => 0, 'linked' => 0, 'skipped' => 0, 'omitted' => 0];
        $deadline = microtime(true) + 6;
        foreach ($rows as $row) {
            if (microtime(true) > $deadline) {
                throw new \Domain\Shared\EventSourcing\HistoryReadLimitException();
            }
            $this->inbox->admit($row);
            ++$counts[$service->receive($row) ? 'imported' : 'skipped'];
        }
        $this->authorize($actor, $target);
        foreach ($rows as $row) {
            $this->inbox->admit($row);
        }
        return $counts;
    }
}
