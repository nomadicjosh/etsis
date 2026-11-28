<?php

declare(strict_types=1);

namespace Infrastructure\Aid;

use Domain\Access\Repository\AccessRepository;
use Domain\Aid\Service\IsirInbox;
use Domain\Aid\Service\IsirService;
use Domain\Import\Service\ImportQueueService;
use Domain\Shared\ValueObject\EntityId;
use Domain\User\Repository\LoginAccountStateReader;
use Infrastructure\Import\ImportCommandAccess;

final readonly class IsirIntake
{
    public function __construct(
        private IsirInbox $inbox,
        private ImportQueueService $queue,
        private AccessRepository $roles,
        private LoginAccountStateReader $accounts,
    ) {
    }
    private function access(EntityId $actor): ImportCommandAccess
    {
        $access = new ImportCommandAccess($actor, $this->roles, $this->accounts);
        foreach (['sis:import:manage', IsirService::READ, IsirService::IMPORT, 'sis:student:read'] as $duty) {
            $access->requirePermission($duty);
        }
        return $access;
    }
    public function queue(
        EntityId $actor,
        #[\SensitiveParameter] string $file,
        string $reference,
        int $awardYear,
    ): array {
        $access = $this->access($actor);
        $records = $this->inbox->extract($file, $reference, $awardYear);
        foreach ($records as $record) {
            if ($record['year'] !== $awardYear) {
                throw new \InvalidArgumentException('The ISIR batch contains a different award year.');
            }
        }
        $this->access($actor);
        $queue = $this->queue->forAccess($access);
        $r = $queue->stage(
            IsirService::TARGET,
            ['records' => $records],
            ['ready' => true, 'review_token' => 'server-isir-intake', 'plan' => $records]
        );
        return $queue->submit($r['review_token']);
    }
}
