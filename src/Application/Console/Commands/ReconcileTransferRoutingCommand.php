<?php

declare(strict_types=1);

namespace Application\Console\Commands;

use Codefy\Framework\Console\ConsoleCommand;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\HistoryReadLimitException;
use Domain\Shared\EventSourcing\HistoryVerificationFailedException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Projection\SqlTransferRoutingRecovery;
use InvalidArgumentException;
use Symfony\Component\Console\Output\OutputInterface;
use Throwable;

final class ReconcileTransferRoutingCommand extends ConsoleCommand
{
    public const string NAME = 'sis:projections:transfer-routing';

    protected string $name = self::NAME;
    protected string $description = 'Inspect or repair a verified transfer award route.';
    protected array $options = [
        ['award', null, 'required', 'Original transfer award ULID.'],
        ['events', null, 'required', 'Replay allowance from 1 to 2000 events.'],
        ['repair-attribution', null, 'none', 'Repair only the recorded pursuit attribution view.'],
        ['repair-course-binding', null, 'none', 'Repair only the recorded course-version link.'],
        ['repair-correction-receipts', null, 'none', 'Restore retained external transfer correction receipts.'],
        ['repair-facts', null, 'none', 'Include the selected award and academic credit in the repair.'],
        ['apply', null, 'none', 'Restore the verified transfer award route during maintenance.'],
        ['json', null, 'none', 'Print fixed status and failure codes.'],
    ];

    public function handle(): int
    {
        try {
            $award = $this->getOptions('award');
            $limit = $this->getOptions('events') ?? '500';
            if (
                !is_string($award) || !is_string($limit) ||
                preg_match('/^[1-9][0-9]{0,3}$/D', $limit) !== 1 ||
                (int) $limit > 2000
            ) {
                throw new InvalidArgumentException();
            }
            $result = ['status' => $this->codefy->make(SqlTransferRoutingRecovery::class)->run(
                new EntityId($award),
                $this->getOptions('apply') === true,
                (int) $limit,
                $this->getOptions('repair-facts') === true,
                $this->getOptions('repair-course-binding') === true,
                $this->getOptions('repair-attribution') === true,
                $this->getOptions('repair-correction-receipts') === true,
            )];
        } catch (InvalidArgumentException) {
            $result = ['status' => 'invalid_input'];
        } catch (HistoryReadLimitException) {
            $result = ['status' => 'limited'];
        } catch (ConcurrentModificationException) {
            $result = ['status' => 'changed'];
        } catch (HistoryVerificationFailedException $failure) {
            $result = ['status' => 'not_verified', 'failure_kind' => $failure->kind->value,
                'failure_stage' => $failure->stage?->value];
        } catch (CorruptHistoryException $failure) {
            $result = [
                'status' => 'not_verified',
                'failure_kind' => $failure->kind->value,
                ...$failure->chainCheck === null ? [] : ['chain_check' => $failure->chainCheck->value],
            ];
        } catch (Throwable) {
            $result = ['status' => 'not_verified'];
        }

        if ($this->getOptions('json') === true) {
            $this->output->writeln(json_encode($result, JSON_THROW_ON_ERROR), OutputInterface::OUTPUT_RAW);
        } else {
            $this->terminalRaw('Transfer award routing recovery: ' . $result['status'] . '.');
            if (isset($result['failure_kind'])) {
                $this->terminalRaw('Failure kind: ' . $result['failure_kind'] . '.');
            }
            if (isset($result['failure_stage'])) {
                $this->terminalRaw('Failure stage: ' . $result['failure_stage'] . '.');
            }
            if (isset($result['chain_check'])) {
                $this->terminalRaw('Chain check: ' . $result['chain_check'] . '.');
            }
        }

        return match ($result['status']) {
            'ready', 'applied', 'unrecorded' => self::SUCCESS,
            'invalid_input' => self::INVALID,
            'needs_reconciliation', 'changed', 'limited' => 3,
            default => self::FAILURE,
        };
    }
}
