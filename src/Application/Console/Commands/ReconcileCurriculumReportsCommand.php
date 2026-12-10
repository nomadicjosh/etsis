<?php

declare(strict_types=1);

namespace Application\Console\Commands;

use Codefy\Framework\Console\ConsoleCommand;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\HistoricalEventStore;
use Domain\Shared\EventSourcing\HistoryReadBudget;
use Domain\Shared\EventSourcing\HistoryReadLimitException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Persistence\UnitOfWork;
use Domain\Shared\ValueObject\EntityId;
use Domain\Student\Repository\StudentRecordRepository;
use Infrastructure\Persistence\Repository\SqlStudentSpecializationRepository;
use InvalidArgumentException;
use Symfony\Component\Console\Output\OutputInterface;
use Throwable;

final class ReconcileCurriculumReportsCommand extends ConsoleCommand
{
    public const string NAME = 'sis:projections:curriculum-reports';

    protected string $name = self::NAME;
    protected string $description = 'Inspect or deliberately rebuild the reporting index for one selected curriculum.';
    protected array $options = [
        ['pursuit', null, 'required', 'Internal program pursuit ULID.'],
        ['events', null, 'required', 'Replay allowance from 1 to 2000 events.'],
        ['apply', null, 'none', 'Rebuild the verified index. Default is read-only inspection.'],
        ['json', null, 'none', 'Print fixed status and failure codes.'],
    ];

    public function handle(): int
    {
        try {
            $pursuit = $this->getOptions('pursuit');
            $limit = $this->getOptions('events') ?? '500';
            if (
                !is_string($pursuit) || !is_string($limit) || preg_match('/^[1-9][0-9]{0,3}$/D', $limit) !== 1
                || (int) $limit > 2000
            ) {
                throw new InvalidArgumentException();
            }
            $id = new EntityId($pursuit);
            $apply = $this->getOptions('apply') === true;
            $result = ['status' => $this->codefy->make(UnitOfWork::class)->run(function () use ($id, $apply, $limit) {
                $students = $this->codefy->make(StudentRecordRepository::class);
                $assignment = $students->assignment($id);
                if ($apply) {
                    $students->lock($assignment->studentId);
                    if ($students->assignment($id) != $assignment) {
                        throw new ConcurrentModificationException('The selected pursuit changed.');
                    }
                }
                $status = $this->codefy->make(SqlStudentSpecializationRepository::class)->rebuildComponents(
                    $id,
                    $this->codefy->make(HistoricalEventStore::class),
                    new HistoryReadBudget(
                        maximumEvents: (int) $limit,
                        maximumBytes: 4_194_304,
                        maximumMilliseconds: 5000,
                    ),
                    $apply,
                    $assignment->studentId,
                );
                if ($students->assignment($id) != $assignment) {
                    throw new ConcurrentModificationException('The selected pursuit changed.');
                }
                return $status;
            })];
        } catch (InvalidArgumentException) {
            $result = ['status' => 'invalid_input'];
        } catch (HistoryReadLimitException) {
            $result = ['status' => 'limited'];
        } catch (ConcurrentModificationException) {
            $result = ['status' => 'changed'];
        } catch (CorruptHistoryException $error) {
            $result = ['status' => 'not_verified', 'failure_kind' => $error->kind->value];
        } catch (Throwable) {
            $result = ['status' => 'not_verified'];
        }

        if ($this->getOptions('json') === true) {
            $this->output->writeln(json_encode($result, JSON_THROW_ON_ERROR), OutputInterface::OUTPUT_RAW);
        } else {
            $this->terminalRaw('Selected curriculum reporting: ' . $result['status'] . '.');
            if (isset($result['failure_kind'])) {
                $this->terminalRaw('Failure kind: ' . $result['failure_kind'] . '.');
            }
        }
        return match ($result['status']) {
            'ready', 'applied' => self::SUCCESS,
            'invalid_input' => self::INVALID,
            'needs_reconciliation', 'limited', 'changed' => 3,
            default => self::FAILURE,
        };
    }
}
