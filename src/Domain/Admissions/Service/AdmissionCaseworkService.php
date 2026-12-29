<?php

declare(strict_types=1);

namespace Domain\Admissions\Service;

use DateTimeZone;
use Domain\Admissions\AdmissionApplication;
use Domain\Admissions\AdmissionCasework;
use Domain\Admissions\Enum\ApplicationStatus;
use Domain\Admissions\AdmissionChecklistPreset;
use Domain\Admissions\Repository\AdmissionCaseworkRepository;
use Domain\Admissions\Repository\AdmissionChangeRequestRepository;
use Domain\Admissions\Repository\AdmissionsRepository;
use Domain\Admissions\Repository\ApplicationRevisionRepository;
use Domain\Admissions\Repository\AdmissionUpdatesRepository;
use Domain\Admissions\Repository\AdmissionWithdrawalRepository;
use Domain\Access\Repository\AccessRepository;
use Domain\Admissions\ValueObject\CaseworkChecklist;
use Domain\Admissions\ValueObject\AdmissionChecklistProof;
use Domain\Audit\Repository\ActorDirectory;
use Domain\Audit\Repository\AuditTrail;
use Domain\Person\Repository\PersonAccountRepository;
use Domain\ServiceFee\Service\FeeClearance;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\HistoryReadBudget;
use Domain\Shared\EventSourcing\HistoryReadLimitException;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Exception\RecordNotFoundException;
use Domain\Shared\Persistence\UnitOfWork;
use Domain\Shared\Security\StudentAccess;
use Domain\Shared\Service\Clock;
use Domain\Shared\ValueObject\EntityId;

use function Codefy\Framework\Helpers\trans;

final readonly class AdmissionCaseworkService
{
    public function __construct(
        private AdmissionCaseworkRepository $cases,
        private AdmissionsRepository $admissions,
        private PersonAccountRepository $people,
        private StudentAccess $access,
        private ActorDirectory $actors,
        private UnitOfWork $transactions,
        private AuditTrail $audit,
        private Clock $clock,
        private AccessRepository $permissions,
        private AdmissionUpdatesRepository $updates,
        private \Domain\Admissions\Repository\AdmissionPolicyRepository $policy,
        private AdmissionDecisionLedger $decisions,
        private FeeClearance $fees,
        private AdmissionWithdrawalRepository $withdrawals,
        private ApplicationRevisionRepository $answerRevisions,
        private AdmissionChangeRequestRepository $changes,
        private \Domain\Admissions\Repository\ApplicationAnswerCorrectionRepository $answerCorrections,
    ) {
    }

    private function manager(?EntityId $expected = null): EntityId
    {
        $actor = $this->access->requirePermission('sis:admissions:manage');
        if ($expected !== null && $actor->value !== $expected->value) {
            throw new AccessDeniedException('The admissions account changed.');
        }
        return $actor;
    }
    private function forms(?EntityId $expected = null): EntityId
    {
        $actor = $this->access->requirePermission('sis:forms:manage');
        if ($expected !== null && $actor->value !== $expected->value) {
            throw new AccessDeniedException('The checklist author changed.');
        }
        return $actor;
    }
    private function canEditPresets(EntityId $actor): bool
    {
        try {
            $this->forms($actor);
            return true;
        } catch (AccessDeniedException) {
            return false;
        }
    }
    private function version(int $version): void
    {
        if ($version < 0 || $version === PHP_INT_MAX) {
            CaseworkChecklist::invalid('version', 'Reload before saving.');
        }
    }
    private function at(): string
    {
        return $this->clock->now()->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s.u\Z');
    }

    /** @return array<string,mixed> */
    public function view(EntityId $application): array
    {
        $actor = $this->manager();
        $app = $this->admissions->application($application);
        $stored = $this->cases->find($application)['case'] ?? null;
        $case = $stored ?? AdmissionCasework::fromInput($application, [], null, 0);
        $name = $case->assignedTo === null ? 'Unassigned'
        : ($this->actors->names([$case->assignedTo])[$case->assignedTo->value] ?? 'Unavailable account');
        $readiness = AdmissionChecklistProof::capture($stored, $this->policy->checklist());
        $this->manager($actor);
        return ['readiness' => AdmissionChecklistProof::staff($readiness),
            'case' => $case->facts(), 'assignee_name' => $name,
            'program_id' => $app->programId->value, 'actor_id' => $actor->value,
            'new_preset_id' => EntityId::generate()->value];
    }

    /** @return array<string,mixed> */
    public function applicant(EntityId $application): array
    {
        $actor = $this->access->authenticatedUserId();
        $route = $this->admissions->application($application);
        $this->owner($actor, $route);
        return $this->transactions->run(function () use ($actor, $application, $route): array {
            $this->admissions->lockPerson($route->personId);
            $this->admissions->lockApplication($application);
            $app = $this->admissions->application($application);
            if ($app->personId->value !== $route->personId->value) {
                throw new AccessDeniedException();
            }
            $this->owner($actor, $app);
            $stored = $this->cases->find($application)['case'] ?? null;
            $case = $stored ?? AdmissionCasework::fromInput($application, [], null, 0);
            $readiness = null;
            $progress = $this->applicantProgress($app, $actor);
            if ($progress['application_status'] === ApplicationStatus::Submitted->value) {
                $proof = AdmissionChecklistProof::capture($stored, $this->policy->checklist());
                $readiness = AdmissionChecklistProof::applicant($proof);
                $pending = $this->answerRevisions->pending($application);
                if (($pending['owner_user_id'] ?? null) === $actor->value) {
                    $progress['answer_revision_pending'] = true;
                }
            }
            if (
                in_array($progress['application_status'], ['submitted', 'accepted'], true) &&
                ($withdrawal = $this->withdrawals->pending($app->id)) !== null
            ) {
                $progress['withdrawal_pending'] = true;
                if ($withdrawal['owner_user_id'] !== $actor->value) {
                    $progress['withdrawal_contact_office'] = true;
                }
            }
            foreach (['requested' => 'correction_pending', 'closed' => 'correction_replied'] as $status => $key) {
                $replies = $status === 'closed';
                $requests = $this->changes->page($application, $actor, $replies, null, repliesOnly: $replies);
                foreach ($requests as $request) {
                    $facts = $request->facts();
                    if (
                        $facts['application_id'] !== $application->value ||
                        $facts['person_id'] !== $app->personId->value ||
                        $facts['owner_user_id'] !== $actor->value ||
                        $facts['status'] !== $status
                    ) {
                        throw new AccessDeniedException();
                    }
                    $progress[$key] = true;
                }
            }
            // The newest office reply to the applicant's own answer correction, so an update can open it.
            $replied = null;
            foreach ($this->answerCorrections->page($application, $actor, true, null) as $correction) {
                $facts = $correction->facts();
                if (
                    $facts['application_id'] !== $application->value
                    || $facts['person_id'] !== $app->personId->value
                    || $facts['owner_user_id'] !== $actor->value
                ) {
                    throw new AccessDeniedException();
                }
                if (
                    in_array($facts['status'], ['approved', 'declined'], true)
                    && ($replied === null || strcmp((string) $facts['resolved_at'], $replied['at']) > 0)
                ) {
                    $replied = ['id' => $facts['id'], 'at' => (string) $facts['resolved_at']];
                }
            }
            if ($replied !== null) {
                $progress['answer_correction_replied'] = $replied['id'];
            }
            $this->owner($actor, $app);
            return [
                'application_id' => $application->value,
                'program_id' => $app->programId->value,
                'entry_term_id' => $app->entryTermId->value,
                'today' => $this->clock->now()->format('Y-m-d'),
                'readiness' => $readiness,
            ] + $progress + $case->applicantView();
        });
    }

    private function applicantProgress(AdmissionApplication $application, EntityId $actor): array
    {
        try {
            $progress = $this->decisions->ownerProgress($application, $actor, new HistoryReadBudget());
        } catch (CorruptHistoryException | HistoryReadLimitException | RecordNotFoundException) {
            return ['application_status' => 'unverified'];
        }
        $result = ['application_status' => $progress['verified'] ? $application->status->value : 'unverified'];
        if ($result['application_status'] === ApplicationStatus::Matriculated->value) {
            $result['registration_term_id'] = $application->entryTermId->value;
        }
        if ($progress['offer_status'] !== null) {
            $result['offer_status'] = $progress['offer_status'];
            if ($progress['offer_respond_by'] !== null) {
                $result['offer_respond_by'] = $progress['offer_respond_by'];
                // The institution's zone, so the deadline is shown in the zone it was chosen in.
                $result['timezone'] = $this->clock->now()->getTimezone()->getName();
            }
        }
        $fee = $this->fees->applicationFeeId($application, $actor, $progress['fee'], $progress['submission']);
        return $fee === null ? $result : $result + ['fee_id' => $fee];
    }
    private function owner(EntityId $actor, AdmissionApplication $application): void
    {
        $person = $this->people->findByUser($actor);
        if (
            $this->access->authenticatedUserId()->value !== $actor->value || $person === null
            || $person->ownerUserId?->value !== $actor->value
            || $application->personId->value !== $person->id->value
        ) {
            throw new AccessDeniedException('This account does not own the application.');
        }
    }

    /** @param array<string,mixed> $values */
    public function save(
        EntityId $application,
        #[\SensitiveParameter] array $values,
        int $version,
        string $claim,
        ?EntityId $selectedAssignee = null,
        ?EntityId $selectedPerson = null,
    ): void {
        $actor = $this->manager();
        $this->version($version);
        if (
            !in_array($claim, ['keep', 'me', 'unassigned', 'selected'], true)
            || (($claim === 'selected') !== ($selectedAssignee !== null))
            || (($selectedAssignee === null) !== ($selectedPerson === null))
        ) {
            CaseworkChecklist::invalid('assignee_id', 'Choose an eligible colleague or another assignment option.');
        }
        $values = AdmissionCasework::fromInput($application, $values, null, $version + 1)->values;
        $route = $this->admissions->application($application);
        $command = [$actor->value, $application->value, $version, $values, $claim];
        if ($selectedAssignee !== null) {
            $command[] = $selectedAssignee->value;
            $command[] = $selectedPerson?->value;
        }
        $hash = hash('sha256', json_encode($command, JSON_THROW_ON_ERROR));
        $this->transactions->run(function () use (
            $route,
            $actor,
            $values,
            $version,
            $claim,
            $hash,
            $selectedAssignee,
            $selectedPerson,
        ): void {
            if ($selectedAssignee !== null) {
                $this->permissions->lock();
            }
            $people = array_unique(array_filter([$route->personId->value, $selectedPerson?->value]));
            sort($people, SORT_STRING);
            foreach ($people as $person) {
                $this->admissions->lockPerson(new EntityId($person));
            }
            $this->admissions->lockApplication($route->id);
            $this->manager($actor);
            if ($this->admissions->application($route->id)->personId->value !== $route->personId->value) {
                throw new ConcurrentModificationException('Reload this application.');
            }
            $stored = $this->cases->find($route->id);
            if (($stored['request_hash'] ?? null) === $hash) {
                if ($selectedAssignee !== null) {
                    $this->verifyAssignee($actor, $selectedAssignee, $selectedPerson);
                }
                $this->manager($actor);
                return;
            }
            $before = $stored['case'] ?? AdmissionCasework::fromInput($route->id, [], null, 0);
            if ($before->version !== $version) {
                throw new ConcurrentModificationException('Casework changed. Reload before saving.');
            }
            $assignee = match ($claim) {
                'me' => $actor, 'unassigned' => null, 'selected' => $selectedAssignee, default => $before->assignedTo
            };
            if ($selectedAssignee !== null) {
                $this->verifyAssignee($actor, $selectedAssignee, $selectedPerson);
            }
            $next = AdmissionCasework::fromInput($route->id, $values, $assignee, $version + 1);
            if ($next->values !== $before->values || $next->assignedTo?->value !== $before->assignedTo?->value) {
                $at = $this->at();
                $this->cases->save($next, $version, $actor, $at, $hash);
                $beforePublic = $before->applicantView();
                $nextPublic = $next->applicantView();
                if ($this->admissions->application($route->id)->status === ApplicationStatus::Submitted) {
                    $policy = $this->policy->checklist();
                    $beforePublic['readiness'] = AdmissionChecklistProof::applicant(
                        AdmissionChecklistProof::capture($stored['case'] ?? null, $policy)
                    );
                    $nextPublic['readiness'] = AdmissionChecklistProof::applicant(
                        AdmissionChecklistProof::capture($next, $policy)
                    );
                }
                if ($nextPublic !== $beforePublic) {
                    $owner = $this->admissions->person($route->personId)->ownerUserId;
                    if ($owner !== null) {
                        $this->updates->record($route->id, $owner, $at);
                    }
                }
                $this->audit->record($actor, 'admissions.casework_updated', $route->id);
                $saved = $this->cases->find($route->id);
                if (($saved['request_hash'] ?? null) !== $hash || $saved['case']->facts() !== $next->facts()) {
                    throw new ConcurrentModificationException(
                        trans('Casework changed before saving completed. Reload it.')
                    );
                }
                if ($selectedAssignee !== null) {
                    $this->verifyAssignee($actor, $selectedAssignee, $selectedPerson);
                }
            }
            $this->manager($actor);
        });
    }

    private function verifyAssignee(EntityId $actor, EntityId $assignee, ?EntityId $person): void
    {
        $candidate = $this->people->findByUser($assignee);
        $allowed = array_flip($this->permissions->allowedUsers([$actor, $assignee], 'sis:admissions:manage'));
        if (!isset($allowed[$actor->value])) {
            throw new AccessDeniedException('The admissions account no longer has assignment authority.');
        }
        if (
            $person === null || $candidate?->ownerUserId?->value !== $assignee->value
            || $candidate?->id->value !== $person->value
            || !isset($allowed[$assignee->value])
        ) {
            CaseworkChecklist::invalid('assignee_id', 'Find and choose an enabled colleague with admissions access.');
        }
    }

    /** @return array<string,mixed> */
    public function assignees(string $search = '', ?EntityId $after = null): array
    {
        $actor = $this->manager();
        $search = trim($search);
        if (
            !mb_check_encoding($search, 'UTF-8') || mb_strlen($search) > 80
            || preg_match('/[\x00-\x1f\x7f]/', $search)
        ) {
            CaseworkChecklist::invalid('search', 'Search with up to eighty characters.');
        }
        $scope = ['actor_id' => $actor->value, 'search' => $search, 'after' => $after?->value];
        if (mb_strlen($search) < 2) {
            $this->manager($actor);
            return $scope + ['items' => [], 'next_after' => null, 'search_required' => true];
        }
        $rows = $this->permissions->eligibleAccounts(['sis:admissions:manage'], $search, $after);
        if ($rows !== $this->permissions->eligibleAccounts(['sis:admissions:manage'], $search, $after)) {
            throw new ConcurrentModificationException(trans('Eligible admissions colleagues changed. Search again.'));
        }
        $more = count($rows) > 20;
        $rows = array_map(
            static fn(array $row): array => array_intersect_key(
                $row,
                array_flip(['id', 'person_id', 'given_name', 'family_name', 'institutional_id'])
            ),
            array_slice($rows, 0, 20)
        );
        $this->manager($actor);
        return $scope + ['items' => $rows, 'next_after' => $more ? end($rows)['id'] : null, 'search_required' => false];
    }

    /** @return array<string,mixed> */
    public function presets(EntityId $application, string $search = '', ?EntityId $after = null): array
    {
        $actor = $this->manager();
        $program = $this->admissions->application($application)->programId;
        $search = trim($search);
        if (
            !mb_check_encoding($search, 'UTF-8') || mb_strlen($search) > 80
            || preg_match('/[\x00-\x1f\x7f]/', $search)
        ) {
            CaseworkChecklist::invalid('search', 'Search with up to eighty characters.');
        }
        $includeDisabled = $this->canEditPresets($actor);
        $rows = $this->cases->presets($program, $search, $after, $includeDisabled);
        if (
            $this->admissions->application($application)->programId->value !== $program->value
            || $this->canEditPresets($actor) !== $includeDisabled
            || $rows !== $this->cases->presets($program, $search, $after, $includeDisabled)
        ) {
            throw new ConcurrentModificationException(trans('The checklist preset search changed. Search again.'));
        }
        $more = count($rows) > 20;
        $rows = array_slice($rows, 0, 20);
        $this->manager($actor);
        return [
            'actor_id' => $actor->value, 'application_id' => $application->value, 'program_id' => $program->value,
            'search' => $search, 'after' => $after?->value, 'items' => $rows,
            'next_after' => $more ? end($rows)['id'] : null,
        ];
    }

    /** @return array<string,mixed> */
    public function preset(EntityId $id): array
    {
        $actor = $this->presetReader();
        $preset = $this->cases->preset($id)['preset'] ?? throw new RecordNotFoundException('Preset not found.');
        if (!$preset->enabled && !$this->canEditPresets($actor)) {
            throw new AccessDeniedException('The checklist preset is unavailable.');
        }
        $this->presetReader($actor);
        return ['id' => $preset->id->value, 'version' => $preset->version, 'values' => $preset->values()];
    }
    private function presetReader(?EntityId $expected = null): EntityId
    {
        try {
            return $this->manager($expected);
        } catch (AccessDeniedException) {
            return $this->forms($expected);
        }
    }

    /** @param array<string,mixed> $values */
    public function savePreset(EntityId $id, #[\SensitiveParameter] array $values, int $version): void
    {
        $actor = $this->forms();
        $this->version($version);
        $next = AdmissionChecklistPreset::fromInput($id, $values, $version + 1);
        if ($next->items === []) {
            CaseworkChecklist::invalid('items', 'Add at least one checklist item.');
        }
        $command = [$actor->value, $id->value, $version, $next->values()];
        $hash = hash('sha256', json_encode($command, JSON_THROW_ON_ERROR));
        $this->transactions->run(function () use ($actor, $next, $version, $hash): void {
            $this->cases->lockActor($actor);
            $before = $this->cases->preset($next->id);
            if ($before !== null) {
                $this->cases->lockPreset($next->id);
                $before = $this->cases->preset($next->id);
            }
            $this->forms($actor);
            if (($before['request_hash'] ?? null) === $hash) {
                return;
            }
            if (($before['preset']->version ?? 0) !== $version) {
                throw new ConcurrentModificationException('Checklist preset changed. Reload before saving.');
            }
            if ($next->program !== null) {
                $this->cases->requireProgram($next->program);
            }
            if ($before === null || $before['preset']->values() !== $next->values()) {
                $this->cases->savePreset($next, $version, $actor, $this->at(), $hash);
                $this->audit->record($actor, 'admissions.checklist_preset_updated', $next->id);
            }
            $this->forms($actor);
        });
    }

    /** @return array<string,mixed> */
    public function queue(string $scope = 'all', bool $dueOnly = false, ?EntityId $after = null): array
    {
        $actor = $this->manager();
        if (!in_array($scope, ['all', 'mine', 'unassigned'], true)) {
            CaseworkChecklist::invalid('scope', 'Choose all, my or unassigned casework.');
        }
        $today = $this->clock->now()->format('Y-m-d');
        $rows = $this->cases->queue(
            $scope === 'mine' ? $actor : null,
            $scope === 'unassigned',
            $dueOnly,
            $today,
            $after
        );
        $more = count($rows) > 20;
        $rows = array_slice($rows, 0, 20);
        $ids = [];
        foreach ($rows as $row) {
            if ($row['assigned_to'] !== null) {
                $ids[$row['assigned_to']] = new EntityId($row['assigned_to']);
            }
        }
        $names = $this->actors->names(array_values($ids));
        foreach ($rows as &$row) {
            $row['requests_pending'] = (int) $row['requests_pending'];
            $row['casework_missing'] = (bool) $row['casework_missing'];
            $row['assignee_name'] = $row['assigned_to'] === null ? 'Unassigned'
            : ($names[$row['assigned_to']] ?? 'Unavailable account');
            unset($row['assigned_to']);
        }
        unset($row);
        $this->manager($actor);
        return [
            'scope' => $scope,
            'due' => $dueOnly,
            'after' => $after?->value,
            'items' => $rows,
            'next_after' => $more ? end($rows)['id'] : null,
            'today' => $today,
        ];
    }
}
