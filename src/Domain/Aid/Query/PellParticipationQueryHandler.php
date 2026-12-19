<?php

declare(strict_types=1);

namespace Domain\Aid\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Aid\Repository\PellParticipationRepository;
use Domain\Aid\Service\PellParticipationAuthority;
use Domain\Audit\Repository\AuditTrail;
use Domain\Shared\Persistence\UnitOfWork;
use Domain\Shared\ValueObject\EntityId;

final readonly class PellParticipationQueryHandler implements QueryHandler
{
    public function __construct(
        private PellParticipationRepository $records,
        private PellParticipationAuthority $authority,
        private UnitOfWork $transactions,
        private AuditTrail $audit,
    ) {
    }

    /**
     * @return array{enabled: bool, version: int, recorded: bool, can_turn_off: bool,
     *     changes: list<array{enabled: bool, changed_at: string, reason: string, actor_id: string}>}
     */
    public function handle(PellParticipationQuery|Query $query): array
    {
        /** @var PellParticipationQuery $query */
        $actor = $this->authority->actor();
        return $this->transactions->run(function () use ($actor, $query): array {
            $current = $this->records->participation();
            $this->audit->record($actor, 'aid.pell_participation_read', new EntityId($current->id));
            return [
                'enabled' => $current->enabled,
                'version' => $current->version,
                'recorded' => $current->recorded,
                'can_turn_off' => $current->canTurnOff(),
                'changes' => array_map(static fn(array $c): array => [
                    'enabled' => $c['enabled'],
                    'changed_at' => $c['changed_at'],
                    'reason' => $c['reason'],
                    'actor_id' => $c['actor_id'],
                ], $this->records->changes(max(1, min($query->changes, 50)))),
            ];
        });
    }
}
