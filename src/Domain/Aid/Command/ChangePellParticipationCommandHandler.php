<?php

declare(strict_types=1);

namespace Domain\Aid\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Aid\Repository\PellParticipationRepository;
use Domain\Aid\Service\PellParticipationAuthority;
use Domain\Audit\Repository\AuditTrail;
use Domain\Shared\Exception\ValidationException;
use Domain\Shared\Persistence\UnitOfWork;
use Domain\Shared\Service\Clock;
use Domain\Shared\ValueObject\EntityId;

use function Codefy\Framework\Helpers\trans;

/**
 * Records an attributed change to Pell participation. Once Pell awards, cash, overpayments or federal
 * exchanges are recorded, Pell stays on so that work keeps its routes, duties and staff tools.
 */
final readonly class ChangePellParticipationCommandHandler implements CommandHandler
{
    public function __construct(
        private PellParticipationRepository $records,
        private PellParticipationAuthority $authority,
        private UnitOfWork $transactions,
        private AuditTrail $audit,
        private Clock $clock,
    ) {
    }

    public function handle(ChangePellParticipationCommand|Command $command): void
    {
        /** @var ChangePellParticipationCommand $command */
        $actor = $this->authority->actor();
        $reason = trim($command->reason);
        if (mb_strlen($reason) < 3 || mb_strlen($reason) > 500) {
            throw new ValidationException([['field' => 'reason',
                'message' => trans('Explain the change in 3 to 500 characters.')]]);
        }
        $this->transactions->run(function () use ($actor, $command, $reason): void {
            $current = $this->records->participation();
            if ($current->enabled === $command->enabled) {
                throw new ValidationException([['field' => 'enabled', 'code' => 'unchanged',
                    'message' => $command->enabled ? trans('Pell is already on.') : trans('Pell is already off.')]]);
            }
            if (!$command->enabled && $current->recorded) {
                throw new ValidationException([['field' => 'enabled', 'code' => 'recorded', 'message' => trans(
                    'Pell cannot be turned off because Pell awards, payments, overpayments or federal '
                    . 'exchanges are recorded.'
                )]]);
            }
            $this->records->change($command->enabled, $command->version, $actor, $reason, $this->clock->now());
            $this->audit->record(
                $actor,
                $command->enabled ? 'aid.pell_turned_on' : 'aid.pell_turned_off',
                new EntityId($current->id),
            );
        });
    }
}
