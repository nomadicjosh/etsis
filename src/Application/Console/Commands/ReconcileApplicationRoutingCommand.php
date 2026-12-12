<?php

declare(strict_types=1);

namespace Application\Console\Commands;

use Codefy\Framework\Console\ConsoleCommand;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\HistoryReadLimitException;
use Domain\Shared\EventSourcing\HistoryVerificationFailedException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Projection\SqlApplicationRoutingRecovery;
use Infrastructure\Projection\SqlMatriculationIdentityRecovery;
use InvalidArgumentException;
use Symfony\Component\Console\Output\OutputInterface;
use Throwable;

final class ReconcileApplicationRoutingCommand extends ConsoleCommand
{
    public const string NAME = 'sis:projections:application-routing';

    protected string $name = self::NAME;
    protected string $description = 'Inspect or restore a verified application row and its request counters.';
    protected array $options = [
        ['application', null, 'required', 'Internal application ULID.'],
        ['original-pursuit', null, 'required', 'Original matriculated pursuit ULID, used in place of --application.'],
        ['matriculation-identities', null, 'none', 'Repair the original student and verified pursuit rows and lifecycle markers.'],
        ['independent-pursuit', null, 'required', 'Up to 16 comma-separated pursuit ULIDs, with --matriculation-identities or --coupled.'],
        ['with-answers', null, 'none', 'Restore verified original and revised answers and the intake view with application routing.'],
        ['repair-answer-copies', null, 'none', 'Restore submitted-answer recovery copies from verified live records.'],
        ['coupled', null, 'none', 'Restore the application, submitted answers and matriculation identities together.'],
        ['events', null, 'required', 'Replay allowance from 1 to 2000 events.'],
        ['apply', null, 'none', 'Restore verified application data during maintenance.'],
        ['json', null, 'none', 'Print fixed status and failure codes.'],
    ];

    public function handle(): int
    {
        try {
            $application = $this->getOptions('application');
            $original = $this->getOptions('original-pursuit');
            $independent = $this->getOptions('independent-pursuit');
            $identities = $this->getOptions('matriculation-identities') === true;
            $withAnswers = $this->getOptions('with-answers') === true;
            $repairCopies = $this->getOptions('repair-answer-copies') === true;
            $coupled = $this->getOptions('coupled') === true;
            $limit = $this->getOptions('events') ?? '500';
            if (
                ($coupled && ($identities || $withAnswers || $repairCopies)) ||
                !is_string($limit) || ($withAnswers && $identities) ||
                ($repairCopies && $identities) ||
                ($original === null && !is_string($application)) ||
                ($original !== null && (!is_string($original) || $application !== null)) ||
                ($original !== null && $independent !== null && !$coupled) ||
                ($independent !== null && ((!$identities && !$coupled) || !is_string($independent))) ||
                preg_match('/^[1-9][0-9]{0,3}$/D', $limit) !== 1 ||
                (int) $limit > 2000
            ) {
                throw new InvalidArgumentException();
            }
            $apply = $this->getOptions('apply') === true;
            $pursuits = $independent === null ? [] : array_map(
                static fn (string $value): EntityId => new EntityId(trim($value)),
                explode(',', $independent, 17),
            );
            if ($coupled) {
                $status = $this->codefy->make(SqlApplicationRoutingRecovery::class)->runCoupled(
                    new EntityId($original ?? $application),
                    $apply,
                    (int) $limit,
                    $this->codefy->make(SqlMatriculationIdentityRecovery::class),
                    $original !== null,
                    ...$pursuits,
                );
            } elseif ($original !== null && $identities) {
                $status = $this->codefy->make(SqlMatriculationIdentityRecovery::class)->runForOriginalPursuit(
                    new EntityId($original),
                    $apply,
                    (int) $limit,
                );
            } elseif ($original !== null) {
                $status = $this->codefy->make(SqlApplicationRoutingRecovery::class)->runForOriginalPursuit(
                    new EntityId($original),
                    $apply,
                    (int) $limit,
                    $withAnswers,
                    $repairCopies,
                );
            } elseif ($identities) {
                $status = $this->codefy->make(SqlMatriculationIdentityRecovery::class)->run(
                    new EntityId($application),
                    $apply,
                    (int) $limit,
                    ...$pursuits,
                );
            } else {
                $status = $this->codefy->make(SqlApplicationRoutingRecovery::class)->run(
                    new EntityId($application),
                    $apply,
                    (int) $limit,
                    $withAnswers,
                    $repairCopies,
                );
            }
            $result = ['status' => $status];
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
            $this->terminalRaw('Application routing recovery: ' . $result['status'] . '.');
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
