<?php

declare(strict_types=1);

namespace Domain\Aid\Service;

use Domain\Access\Repository\AccessRepository;
use Domain\Aid\Repository\PellParticipationRepository;
use Domain\Audit\Repository\AuditTrail;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\ValidationException;
use Domain\Shared\Persistence\UnitOfWork;
use Domain\Shared\Security\StudentAccess;
use Domain\Shared\Service\Clock;
use Domain\Shared\ValueObject\EntityId;

use function Codefy\Framework\Helpers\trans;

/**
 * Turns the institution's optional Pell participation on or off. Once Pell awards, cash, overpayments or
 * federal exchanges are recorded, Pell stays on so that work keeps its routes, duties and staff tools.
 */
final readonly class PellParticipationService
{
    public const string PERMISSION = 'admin:pell:configure';

    public function __construct(
        private PellParticipationRepository $records,
        private AccessRepository $permissions,
        private StudentAccess $access,
        private UnitOfWork $transactions,
        private AuditTrail $audit,
        private Clock $clock,
    ) {
    }

    /** @return array<string, mixed> */
    public function view(): array
    {
        $actor = $this->authorize();
        return $this->transactions->run(function () use ($actor): array {
            $summary = $this->summary();
            $this->audit->record($actor, 'aid.pell_participation_read', new EntityId($summary['id']));
            unset($summary['id']);
            return $summary;
        });
    }

    /** @return array<string, mixed> */
    public function change(int $version, bool $enabled, string $reason): array
    {
        $actor = $this->authorize();
        $reason = trim($reason);
        if (mb_strlen($reason) < 3 || mb_strlen($reason) > 500) {
            throw new ValidationException([['field' => 'reason',
                'message' => trans('Explain the change in 3 to 500 characters.')]]);
        }
        return $this->transactions->run(function () use ($actor, $version, $enabled, $reason): array {
            $current = $this->records->participation();
            if ($current->enabled === $enabled) {
                throw new ValidationException([['field' => 'enabled', 'code' => 'unchanged', 'message' => $enabled
                    ? trans('Pell is already on.') : trans('Pell is already off.')]]);
            }
            if (!$enabled && $current->recorded) {
                throw new ValidationException([['field' => 'enabled', 'code' => 'recorded', 'message' => trans(
                    'Pell cannot be turned off because Pell awards, payments, overpayments or federal '
                    . 'exchanges are recorded.'
                )]]);
            }
            $this->records->change($enabled, $version, $actor, $reason, $this->clock->now());
            $this->audit->record(
                $actor,
                $enabled ? 'aid.pell_turned_on' : 'aid.pell_turned_off',
                new EntityId($current->id),
            );
            $summary = $this->summary();
            unset($summary['id']);
            return $summary;
        });
    }

    /** @return array<string, mixed> */
    private function summary(): array
    {
        $current = $this->records->participation();
        return [
            'id' => $current->id,
            'enabled' => $current->enabled,
            'version' => $current->version,
            'recorded' => $current->recorded,
            'can_turn_off' => $current->canTurnOff(),
            'changes' => array_map(static fn(array $c): array => [
                'enabled' => $c['enabled'],
                'changed_at' => $c['changed_at'],
                'reason' => $c['reason'],
                'actor_id' => $c['actor_id'],
            ], $this->records->changes(20)),
        ];
    }

    private function authorize(): EntityId
    {
        $actor = $this->access->requirePermission(self::PERMISSION);
        if (
            $this->access->authenticatedUserId()->value !== $actor->value
            || !$this->permissions->allows($actor->value, self::PERMISSION)
            || !$this->permissions->allows($actor->value, 'admin:dashboard')
        ) {
            throw new AccessDeniedException();
        }
        return $actor;
    }
}
