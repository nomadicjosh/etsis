<?php

declare(strict_types=1);

namespace Application\Console\Commands;

use Codefy\Framework\Console\ConsoleCommand;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\HistoryReadLimitException;
use Domain\Shared\EventSourcing\HistoryVerificationFailedException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Projection\SqlAdmissionFollowUpRecovery;
use Infrastructure\Projection\SqlAdmissionWithdrawalRecovery;
use Infrastructure\Projection\SqlApplicationArtifactsRecovery;
use Infrastructure\Projection\SqlAdmissionCaseworkRecovery;
use InvalidArgumentException;
use Symfony\Component\Console\Output\OutputInterface;
use Throwable;

final class ReconcileApplicationArtifactsCommand extends ConsoleCommand
{
    public const string NAME = 'sis:projections:application-artifacts';

    protected string $name = self::NAME;
    protected string $description = 'Verify admissions offers and restore original and revised answers.';
    protected array $options = [
        ['application', null, 'required', 'Internal application ULID.'],
        ['answer-request', null, 'required', 'Restore only the selected working or cancelled answer request.'],
        ['withdrawal-request', null, 'required', 'Restore up to 16 comma-separated withdrawal request ULIDs.'],
        ['follow-up', null, 'required', 'Restore up to 16 comma-separated admissions follow-up ULIDs.'],
        ['casework', null, 'none', 'Restore routing fields from the selected application casework envelope.'],
        ['checklist-preset', null, 'required', 'Restore routing fields for the selected checklist preset ULID.'],
        ['rebuild-casework-copy', null, 'none', 'Rebuild a missing or unauthenticated casework or checklist copy from the live row.'],
        ['repair-casework-version', null, 'none', 'Restore a damaged revision from verified casework and save audits.'],
        ['rebuild-withdrawal-copy', null, 'none', 'Rebuild a missing or unauthenticated copy of a verified withdrawal request.'],
        ['rebuild-follow-up-copy', null, 'none', 'Rebuild a missing or unauthenticated copy of a verified admissions follow-up.'],
        ['rebuild-answer-request-copy', null, 'none', 'Rebuild the recovery copy of a verified pending or cancelled answer request.'],
        ['events', null, 'required', 'Replay allowance from 1 to 2000 events.'],
        ['apply', null, 'none', 'Restore verified artifacts during maintenance.'],
        ['json', null, 'none', 'Print fixed status and failure codes.'],
    ];

    public function handle(): int
    {
        try {
            $application = $this->getOptions('application');
            $casework = $this->getOptions('casework') === true;
            $selectors = array_filter([
                'checklist-preset' => $this->getOptions('checklist-preset'),
                'answer-request' => $this->getOptions('answer-request'),
                'withdrawal-request' => $this->getOptions('withdrawal-request'),
                'follow-up' => $this->getOptions('follow-up'),
            ], static fn ($value): bool => $value !== null);
            $scope = array_key_first($selectors);
            $value = $scope === null ? null : $selectors[$scope];
            $rebuildCopy = $this->getOptions('rebuild-casework-copy') === true;
            $repairVersion = $this->getOptions('repair-casework-version') === true;
            $rebuildWithdrawal = $this->getOptions('rebuild-withdrawal-copy') === true;
            $rebuildFollowUp = $this->getOptions('rebuild-follow-up-copy') === true;
            $rebuildAnswer = $this->getOptions('rebuild-answer-request-copy') === true;
            $limit = $this->getOptions('events') ?? '500';
            if (
                ($scope === 'checklist-preset' ? $application !== null : !is_string($application)) ||
                ($rebuildAnswer && $scope !== 'answer-request') ||
                ($rebuildFollowUp && $scope !== 'follow-up') ||
                ($rebuildWithdrawal && $scope !== 'withdrawal-request') ||
                (($rebuildCopy || $repairVersion) && !$casework && $scope !== 'checklist-preset') ||
                ($casework && $selectors !== []) || !is_string($limit) || count($selectors) > 1 ||
                ($value !== null && !is_string($value)) ||
                preg_match('/^[1-9][0-9]{0,3}$/D', $limit) !== 1 ||
                (int) $limit > 2000
            ) {
                throw new InvalidArgumentException();
            }
            $id = new EntityId($application ?? $value);
            $apply = $this->getOptions('apply') === true;
            if ($scope === 'answer-request' && str_contains($value, ',')) {
                $result = ['status' => $this->codefy->make(SqlApplicationArtifactsRecovery::class)->runRequestBatch(
                    $id,
                    $apply,
                    (int) $limit,
                    $rebuildAnswer,
                    ...array_map(
                        static fn (string $reference): EntityId => new EntityId(trim($reference)),
                        explode(',', $value, 17),
                    ),
                )];
            } else {
                $request = $value === null || in_array($scope, ['follow-up', 'withdrawal-request'], true) ? null : new EntityId($value);
                $status = match ($casework ? 'casework' : $scope) {
                    'casework', 'checklist-preset' => $this->codefy->make(SqlAdmissionCaseworkRecovery::class)->run(
                        $id,
                        $apply,
                        $scope === 'checklist-preset',
                        $rebuildCopy,
                        $repairVersion,
                    ),
                    'withdrawal-request' => $this->codefy->make(SqlAdmissionWithdrawalRecovery::class)->runBatch(
                        $id,
                        $apply,
                        (int) $limit,
                        $rebuildWithdrawal,
                        ...array_map(
                            static fn (string $reference): EntityId => new EntityId(trim($reference)),
                            explode(',', $value, 17),
                        ),
                    ),
                    'follow-up' => $this->codefy->make(SqlAdmissionFollowUpRecovery::class)->runBatch(
                        $id,
                        $apply,
                        (int) $limit,
                        $rebuildFollowUp,
                        ...array_map(
                            static fn (string $reference): EntityId => new EntityId(trim($reference)),
                            explode(',', $value, 17),
                        ),
                    ),
                    default => $this->codefy->make(SqlApplicationArtifactsRecovery::class)->run(
                        $id,
                        $apply,
                        (int) $limit,
                        $request,
                        $rebuildAnswer,
                    ),
                };
                $result = ['status' => $status];
            }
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
            $this->terminalRaw('Application artifact recovery: ' . $result['status'] . '.');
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
            'ready', 'applied' => self::SUCCESS,
            'invalid_input' => self::INVALID,
            'needs_reconciliation', 'changed', 'limited' => 3,
            default => self::FAILURE,
        };
    }
}
