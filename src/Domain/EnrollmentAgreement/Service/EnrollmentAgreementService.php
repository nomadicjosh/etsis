<?php

declare(strict_types=1);

namespace Domain\EnrollmentAgreement\Service;

use Domain\Admissions\Repository\AdmissionsRepository;
use Domain\Audit\Repository\AuditTrail;
use Domain\EnrollmentAgreement\ValueObject\AgreementSchema;
use Domain\Finance\ValueObject\LedgerSchema;
use Domain\Person\Repository\PersonAccountRepository;
use Domain\Registration\Repository\RegistrationRepository;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\EventContext;
use Domain\Shared\EventSourcing\HistoryReadBudget;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Exception\RecordNotFoundException;
use InvalidArgumentException;
use Domain\Shared\Persistence\UnitOfWork;
use Domain\Shared\Security\StudentAccess;
use Domain\Shared\Service\Clock;
use Domain\Shared\Service\ReviewProof;
use Domain\Shared\ValueObject\EntityId;
use Domain\Student\Student;

use function Codefy\Framework\Helpers\trans;

final readonly class EnrollmentAgreementService
{
    public function __construct(
        private AgreementLedger $ledger,
        private AdmissionsRepository $people,
        private RegistrationRepository $registration,
        private StudentAccess $access,
        private UnitOfWork $transactions,
        private AuditTrail $audit,
        private Clock $clock,
        private ReviewProof $proofs,
        private AgreementRenderer $renderer,
        private \Domain\Person\Service\ProfileLedger $profiles,
        private PersonAccountRepository $personAccounts,
    ) {
    }

    private function actor(string $mode, string $action = 'read'): EntityId
    {
        if ($mode === 'owner') {
            if (!in_array($action, ['read', 'sign', 'decline'], true)) {
                throw new AccessDeniedException();
            }
            return $this->access->authenticatedUserId();
        }
        if ($mode !== 'staff' || in_array($action, ['sign', 'decline'], true)) {
            throw new AccessDeniedException();
        }
        $actor = $this->access->requirePermission('sis:agreements:read');
        $this->access->requirePermission('sis:student:read');
        if ($action !== 'read') {
            $this->access->requirePermission($action === 'publish'
                ? 'sis:agreements:publish' : 'sis:agreements:manage');
        }
        if ($this->access->authenticatedUserId()->value !== $actor->value) {
            throw new AccessDeniedException();
        }
        return $actor;
    }

    private function student(
        EntityId $id,
        string $mode,
        EntityId $actor,
        HistoryReadBudget $budget,
        bool $lock = false
    ): array {
        $student = $this->people->student($id);
        if ($lock) {
            $this->registration->lockStudent($id);
            $this->people->lockPerson($student->personId);
            $again = $this->people->student($id);
            if ($again->personId->value !== $student->personId->value) {
                throw new ConcurrentModificationException();
            }
            $student = $again;
        }
        $person = $this->people->person($student->personId);
        if ($person->ownerUserId === null || ($mode === 'owner' && $person->ownerUserId->value !== $actor->value)) {
            throw new AccessDeniedException();
        }
        return [$student, $person, $this->profiles->coreReference($person, $budget)];
    }

    private function context(
        string $action,
        EntityId $id,
        array $input,
        string $mode,
        HistoryReadBudget $budget,
        bool $lock = false,
        ?Student $lockedStudent = null
    ): array {
        $actor = $this->actor($mode, $action);
        if ($action === 'publish') {
            return ['current' => $this->ledger->load(true, $id, $budget), 'basis' => [], 'actor' => $actor];
        }
        $studentId = $this->studentId($action, $id, $input);
        if ($lockedStudent !== null && $studentId->value !== $lockedStudent->id->value) {
            throw new ConcurrentModificationException();
        }
        [$student, $person, $identity] = $this->student($studentId, $mode, $actor, $budget, $lock);
        if ($lockedStudent !== null && $person->id->value !== $lockedStudent->personId->value) {
            throw new ConcurrentModificationException();
        }
        $current = $this->ledger->load(false, $id, $budget);
        if (
            $current !== null && ($current['definition']['student_id'] !== $studentId->value
            || $current['definition']['person_id'] !== $person->id->value)
        ) {
            throw new CorruptHistoryException();
        }
        $basis = ['person' => [$studentId->value, $person->id->value, $person->ownerUserId->value,
            $person->givenName, $person->familyName, $person->institutionalId->value]];
        $basis['identity'] = $identity;
        if ($action === 'assign') {
            $template = $this->ledger->load(true, new EntityId($input['template_id']), $budget)
            ?? throw new RecordNotFoundException();
            $this->registration->term(new EntityId($input['term_id']));
            $basis['template'] = $template;
            $basis['term'] = $this->ledger->records->termLabel(new EntityId($input['term_id']));
            if ($input['replaces_id'] !== null) {
                $old = $this->ledger->load(false, new EntityId($input['replaces_id']), $budget)
                ?? throw new RecordNotFoundException();
                if (
                    $old['definition']['student_id'] !== $studentId->value
                    || $old['definition']['person_id'] !== $person->id->value
                    || $old['definition']['term_id'] !== $input['term_id']
                ) {
                    throw new AccessDeniedException();
                }
                $basis['replaces'] = $old;
            }
        }
        return ['current' => $current, 'basis' => $basis, 'actor' => $actor];
    }

    private function studentId(string $action, EntityId $id, array $input): EntityId
    {
        if ($action === 'assign') {
            return new EntityId($input['student_id']);
        }
        $header = $this->ledger->records->find(false, $id);
        return new EntityId($header['student_id'] ?? throw new RecordNotFoundException());
    }

    private function input(string $action, array $input): void
    {
        if ($action === 'publish') {
            AgreementSchema::template($input);
        } elseif ($action === 'assign') {
            LedgerSchema::keys($input, ['student_id', 'term_id', 'template_id', 'deadline', 'replaces_id']);
            foreach (['student_id', 'term_id', 'template_id'] as $key) {
                new EntityId($input[$key]);
            }
            if ($input['replaces_id'] !== null) {
                new EntityId($input['replaces_id']);
            }
            AgreementSchema::date($input['deadline']);
        } elseif ($action === 'sign') {
            LedgerSchema::keys($input, ['name', 'consented', 'intended', 'copy_acknowledged']);
            AgreementSchema::text($input['name'], 200);
            if ($input['consented'] !== true || $input['intended'] !== true || $input['copy_acknowledged'] !== true) {
                throw new InvalidArgumentException(
                    trans('Confirm electronic consent, signature intent and copy access.')
                );
            }
        } elseif (in_array($action, ['decline', 'withdraw'], true)) {
            LedgerSchema::keys($input, []);
        } else {
            throw new AccessDeniedException();
        }
    }

    private function eligible(string $action, array $context, array $input, HistoryReadBudget $budget): void
    {
        $current = $context['current'];
        if ($action === 'assign') {
            if (
                $current !== null || !$context['basis']['template']['definition']['active']
                || ($input['deadline'] !== null && $input['deadline'] < $this->clock->now()->format('Y-m-d'))
                || (isset($context['basis']['replaces'])
                    && $context['basis']['replaces']['definition']['status'] !== 'withdrawn')
            ) {
                throw new ConcurrentModificationException(
                    trans('Review a current publication and withdrawn replacement source.')
                );
            }
            if (
                isset($context['basis']['replaces'])
                && $this->ledger->replacementId($context['basis']['replaces'], $budget, currentRead: true) !== null
            ) {
                throw new ConcurrentModificationException(
                    trans('This agreement already has a replacement. Open that assignment to continue.')
                );
            }
        } elseif ($action !== 'publish') {
            $d = $current['definition'] ?? throw new RecordNotFoundException();
            if (
                $d['status'] === 'withdrawn' || ($action !== 'withdraw' && $d['status'] !== 'pending')
                || ($action === 'sign' && ($d['owner_id'] !== $context['actor']->value
                    || ($d['deadline'] !== null && $d['deadline'] < $this->clock->now()->format('Y-m-d'))))
            ) {
                throw new ConcurrentModificationException(
                    trans('This agreement needs a fresh review or staff follow-up.')
                );
            }
        }
    }

    public function review(
        string $action,
        ?EntityId $id,
        int $version,
        array $input,
        ?string $reason,
        string $mode = 'staff'
    ): array {
        $actor = $this->actor($mode, $action);
        $this->input($action, $input);
        if ($mode === 'staff') {
            $reason = trim(AgreementSchema::text($reason, 2000));
        } elseif ($reason !== null) {
            throw new AccessDeniedException();
        }
        if ($id === null && !in_array($action, ['publish', 'assign'], true)) {
            throw new RecordNotFoundException();
        }
        $id ??= EntityId::generate();
        return $this->transactions->run(function () use (
            $action,
            $id,
            $version,
            $input,
            $reason,
            $mode,
            $actor
        ): array {
            $budget = AgreementLedger::budget();
            $context = $this->context($action, $id, $input, $mode, $budget, true);
            if (($context['current']['version'] ?? 0) !== $version || $version < 0) {
                throw new ConcurrentModificationException();
            }
            $this->eligible($action, $context, $input, $budget);
            $command = ['action' => $action, 'id' => $id->value, 'version' => $version, 'input' => $input,
                'reason' => $reason, 'source' => LedgerSchema::hash([$context['current']['event_id'] ?? null,
                    $context['basis']]), 'operation' => EntityId::generate()->value];
            $requestHash = LedgerSchema::hash($command);
            $command['proof'] = $this->proofs->issue(
                'enrollment-agreement',
                $mode . '.' . $action,
                $id,
                $actor,
                new EntityId($command['operation']),
                $requestHash
            );
            if ($this->actor($mode, $action)->value !== $actor->value) {
                throw new AccessDeniedException();
            }
            return ['request_hash' => $requestHash, 'command' => $command,
                'comparison' => $action === 'publish' ? $input
                : ($action === 'assign' ? $context['basis']['template']['definition']
                    : $this->publicRecord($context['current'], $mode)['definition']),
                'expires_at' => $this->clock->now()->modify('+20 minutes')->format(DATE_ATOM)];
        });
    }

    public function confirm(#[\SensitiveParameter] array $command, string $mode = 'staff'): array
    {
        [$command, $action, $actor, $id, $operation, $proof, $hash, $selected] = $this->instruction($command, $mode);
        return $this->transactions->run(function () use (
            $command,
            $action,
            $actor,
            $id,
            $operation,
            $mode,
            $proof,
            $hash,
            $selected
        ): array {
            if ($selected !== null) {
                // Acquire both locks before a repeatable-read snapshot can hide a competing confirmation.
                $this->registration->lockStudent($selected->id);
                $this->people->lockPerson($selected->personId);
            }
            $budget = AgreementLedger::budget();
            $context = $this->context($action, $id, $command['input'], $mode, $budget, lockedStudent: $selected);
            if ($context['actor']->value !== $actor->value) {
                throw new AccessDeniedException();
            }
            $receipt = $this->ledger->receipt($action === 'publish', $id, $operation, $actor, $hash);
            $this->proofs->validate(
                $proof,
                'enrollment-agreement',
                $mode . '.' . $action,
                $id,
                $actor,
                $operation,
                $hash,
                $receipt !== null
            );
            if ($receipt !== null) {
                return $receipt;
            }
            if (
                ($context['current']['version'] ?? 0) !== $command['version']
                || !hash_equals($command['source'], LedgerSchema::hash([
                    $context['current']['event_id'] ?? null, $context['basis']]))
            ) {
                throw new ConcurrentModificationException();
            }
            $this->eligible($action, $context, $command['input'], $budget);
            $confirmedAt = $this->clock->now();
            $d = $this->definition($action, $context, $command['input'], $confirmedAt);
            if ($action === 'sign') {
                $html = $this->renderer->html($id->value, $d);
                $pdf = $this->renderer->pdf($html);
                foreach (['html' => $html, 'pdf' => $pdf] as $kind => $bytes) {
                    $this->ledger->records->storeDocument($id, $kind, $bytes);
                    $d['signature'][$kind] = ['sha256' => hash('sha256', $bytes), 'bytes' => strlen($bytes)];
                }
            }
            AgreementSchema::transition($context['current']['definition'] ?? null, $d, $action);
            $eventContext = new EventContext($actor, $confirmedAt, $operation, $id, reason: $command['reason']);
            $this->ledger->append($action === 'publish', $id, $action, $d, $command['version'], $hash, $eventContext);
            $this->audit->record($actor, 'agreement.' . $action, $id);
            $fresh = $this->context($action, $id, $command['input'], $mode, $budget, lockedStudent: $selected);
            if (
                $fresh['actor']->value !== $actor->value
                || LedgerSchema::hash($fresh['current']['definition']) !== LedgerSchema::hash($d)
                || LedgerSchema::hash($fresh['basis']) !== LedgerSchema::hash($context['basis'])
            ) {
                throw new ConcurrentModificationException();
            }
            $this->proofs->validate(
                $proof,
                'enrollment-agreement',
                $mode . '.' . $action,
                $id,
                $actor,
                $operation,
                $hash
            );
            return $this->ledger->receipt($action === 'publish', $id, $operation, $actor, $hash)
                ?? throw new CorruptHistoryException();
        });
    }

    /**
     * Checks a reviewed instruction and its signer before any confirmation or receipt read.
     *
     * @return array{0: array<string, mixed>, 1: string, 2: EntityId, 3: EntityId, 4: EntityId, 5: string,
     *     6: string, 7: mixed}
     */
    private function instruction(#[\SensitiveParameter] array $command, string $mode): array
    {
        LedgerSchema::keys($command, ['action', 'id', 'version', 'input', 'reason', 'source', 'operation', 'proof']);
        if (
            !is_string($command['action']) || !is_string($command['id'])
            || !is_int($command['version']) || $command['version'] < 0 || !is_array($command['input'])
            || ($command['reason'] !== null && !is_string($command['reason']))
            || !is_string($command['operation']) || !is_string($command['proof'])
            || !is_string($command['source']) || preg_match('/^[a-f0-9]{64}$/D', $command['source']) !== 1
        ) {
            throw new InvalidArgumentException(trans('Retain the exact reviewed agreement instruction.'));
        }
        $action = $command['action'];
        $actor = $this->actor($mode, $action);
        $id = new EntityId($command['id']);
        $operation = new EntityId($command['operation']);
        $this->input($action, $command['input']);
        $proof = $command['proof'];
        unset($command['proof']);
        $hash = LedgerSchema::hash($command);
        $selected = null;
        if ($action !== 'publish') {
            $selected = $this->people->student($this->studentId($action, $id, $command['input']));
        }
        return [$command, $action, $actor, $id, $operation, $proof, $hash, $selected];
    }

    /**
     * The receipt of the caller's own confirmed agreement instruction, read with confirm()'s replay checks:
     * the same locks, actor and proof. Records nothing; refuses an instruction that was not confirmed.
     */
    public function confirmation(#[\SensitiveParameter] array $command, string $mode = 'staff'): array
    {
        [$command, $action, $actor, $id, $operation, $proof, $hash, $selected] = $this->instruction($command, $mode);
        return $this->transactions->run(function () use (
            $command,
            $action,
            $actor,
            $id,
            $operation,
            $mode,
            $proof,
            $hash,
            $selected
        ): array {
            if ($selected !== null) {
                $this->registration->lockStudent($selected->id);
                $this->people->lockPerson($selected->personId);
            }
            $context = $this->context(
                $action,
                $id,
                $command['input'],
                $mode,
                AgreementLedger::budget(),
                lockedStudent: $selected,
            );
            if ($context['actor']->value !== $actor->value) {
                throw new AccessDeniedException();
            }
            $receipt = $this->ledger->receipt($action === 'publish', $id, $operation, $actor, $hash)
                ?? throw new RecordNotFoundException();
            $this->proofs->validate(
                $proof,
                'enrollment-agreement',
                $mode . '.' . $action,
                $id,
                $actor,
                $operation,
                $hash,
                true
            );
            return $receipt;
        });
    }

    private function definition(string $action, array $context, array $input, \DateTimeImmutable $confirmedAt): array
    {
        if ($action === 'publish') {
            return $input;
        }
        if ($action === 'assign') {
            $person = $context['basis']['person'];
            return ['student_id' => $person[0], 'person_id' => $person[1], 'owner_id' => $person[2],
                'recipient' => $person[5] . ' · ' . trim($person[3] . ' ' . $person[4]), 'term_id' => $input['term_id'],
                'term_label' => $context['basis']['term'], 'template' => $context['basis']['template'],
                'deadline' => $input['deadline'], 'replaces_id' => $input['replaces_id'],
                'status' => 'pending', 'signature' => null];
        }
        $d = $context['current']['definition'];
        $d['status'] = match ($action) {
            'sign' => 'signed', 'decline' => 'declined', 'withdraw' => 'withdrawn'
        };
        if ($action === 'sign') {
            $d['signature'] = ['name' => trim($input['name']), 'owner_id' => $context['actor']->value,
                'recorded_at' => $confirmedAt->format(DATE_ATOM), 'consented' => true, 'intended' => true,
                'copy_acknowledged' => true, 'html' => null, 'pdf' => null];
        }
        return $d;
    }

    public function templates(?EntityId $after = null): array
    {
        $actor = $this->actor('staff');
        $budget = AgreementLedger::budget();
        $rows = $this->ledger->records->page(true, after: $after);
        $items = array_map(
            fn(array $row): array => $this->ledger->load(true, new EntityId($row['id']), $budget)
                ?? throw new CorruptHistoryException(),
            $rows,
        );
        if ($this->actor('staff')->value !== $actor->value) {
            throw new AccessDeniedException();
        }
        return ['after' => $after?->value, 'items' => array_slice($items, 0, 20),
            'next_after' => count($rows) > 20 ? $rows[19]['id'] : null];
    }

    public function template(EntityId $id): array
    {
        $actor = $this->actor('staff');
        $record = $this->ledger->load(true, $id, AgreementLedger::budget()) ?? throw new RecordNotFoundException();
        if ($this->actor('staff')->value !== $actor->value) {
            throw new AccessDeniedException();
        }
        return $record;
    }

    public function terms(?EntityId $after = null): array
    {
        $actor = $this->actor('staff');
        $rows = $this->ledger->records->terms($after);
        if ($this->actor('staff')->value !== $actor->value) {
            throw new AccessDeniedException();
        }
        return ['after' => $after?->value, 'items' => array_slice($rows, 0, 20),
            'next_after' => count($rows) > 20 ? $rows[19]['id'] : null];
    }

    public function findReceipt(
        EntityId $operation,
        string $mode,
        ?EntityId $student = null,
        ?string $expected = null,
    ): ?array {
        $template = $student === null;
        $permission = $template ? 'publish' : ($mode === 'owner' ? 'read' : 'assign');
        $actor = $this->actor($mode, $permission);
        return $this->transactions->run(function () use (
            $operation,
            $mode,
            $student,
            $expected,
            $template,
            $actor
        ): ?array {
            $budget = AgreementLedger::budget();
            if ($student !== null) {
                $this->student($student, $mode, $actor, $budget, true);
            }
            $saved = $this->ledger->recordedDecision($operation, $actor, $template, $expected);
            if ($saved === null) {
                return null;
            }
            $d = $saved['definition'];
            unset($saved['definition']);
            if (
                (!$template && $d['student_id'] !== $student->value)
                || ($mode === 'owner') !== in_array($saved['action'], ['sign', 'decline'], true)
            ) {
                return null;
            }
            $id = new EntityId($saved['id']);
            $this->audit->record($actor, 'agreement.receipt_read', $id);
            $context = $this->context($template ? 'publish' : 'read', $id, [], $mode, $budget);
            if (
                $context['actor']->value !== $actor->value
                || $this->actor($mode, $saved['action'])->value !== $actor->value
            ) {
                throw new AccessDeniedException();
            }
            $record = $context['current'];
            if ($record === null || $record['version'] < $saved['version']) {
                throw new CorruptHistoryException();
            }
            if ($template) {
                return $saved + ['title' => $d['title'], 'active' => $d['active']];
            }
            $entry = $record['history'][$saved['version'] - 1] ?? null;
            if (
                $entry === null || $entry['action'] !== $saved['action']
                || $entry['recorded_at'] !== $saved['recorded_at']
                || $record['definition']['student_id'] !== $student->value
                || $record['definition']['template'] !== $d['template']
                || $record['definition']['term_id'] !== $d['term_id']
            ) {
                throw new CorruptHistoryException();
            }
            return $saved + [
                'title' => $d['template']['definition']['title'],
                'template_version' => $d['template']['version'],
                'student_id' => $student->value,
                'term_id' => $d['term_id'],
                'term_label' => $d['term_label'],
            ];
        });
    }

    public function show(EntityId $id, string $mode = 'staff'): array
    {
        return $this->transactions->run(function () use ($id, $mode): array {
            $budget = AgreementLedger::budget();
            $context = $this->context('read', $id, [], $mode, $budget);
            $replacement = $context['current']['definition']['status'] === 'withdrawn'
                ? $this->ledger->replacementId($context['current'], $budget)
                : null;
            $this->audit->record($context['actor'], 'agreement.read', $id);
            $fresh = $this->context('read', $id, [], $mode, $budget);
            if ($fresh['actor']->value !== $context['actor']->value || $fresh['basis'] !== $context['basis']) {
                throw new AccessDeniedException();
            }
            return $this->publicRecord($fresh['current'], $mode)
                + ($mode === 'staff' || $replacement !== null ? ['replacement_id' => $replacement] : []);
        });
    }

    private function publicRecord(array $record, string $mode): array
    {
        $d = $record['definition'];
        unset($d['owner_id']);
        if ($d['signature'] !== null) {
            unset($d['signature']['owner_id']);
        }
        unset($d['template']['event_id']);
        $display = ['id' => $record['id'], 'version' => $record['version'], 'channel' => $mode,
            'definition' => $d, 'history' => $record['history']];
        if ($mode === 'owner') {
            $display['next_action'] = $this->nextAction($d, $this->clock->now()->format('Y-m-d'));
        }
        return $display;
    }

    private function nextAction(array $definition, string $today): string
    {
        if ($definition['status'] === 'pending') {
            return $definition['deadline'] !== null && $definition['deadline'] < $today ? 'deadline_passed' : 'decide';
        }
        return $definition['signature'] !== null ? 'signed_copy' : 'review_record';
    }

    public function ownerHome(?EntityId $after = null): array
    {
        $actor = $this->actor('owner');
        $person = $this->personAccounts->findByUser($actor) ?? throw new AccessDeniedException();
        if ($person->ownerUserId?->value !== $actor->value) {
            throw new AccessDeniedException();
        }
        $student = $this->people->studentForPerson($person->id);
        $page = ['student_id' => null, 'after' => $after?->value, 'items' => [], 'next_after' => null];
        if ($student !== null) {
            $page = $this->listing($student, 'owner', $after);
        }
        $currentPerson = $this->personAccounts->findByUser($actor);
        $currentStudent = $this->people->studentForPerson($person->id);
        if (
            $this->actor('owner')->value !== $actor->value
            || $currentPerson?->id->value !== $person->id->value
            || $currentPerson->ownerUserId?->value !== $actor->value
            || $currentStudent?->value !== $student?->value
        ) {
            throw new AccessDeniedException();
        }
        return $page;
    }

    public function listing(EntityId $student, string $mode = 'staff', ?EntityId $after = null): array
    {
        $actor = $this->actor($mode);
        $budget = AgreementLedger::budget();
        [, $person] = $this->student($student, $mode, $actor, $budget);
        $rows = $this->ledger->records->page(false, $student, $after);
        $items = [];
        $today = $this->clock->now()->format('Y-m-d');
        foreach ($rows as $index => $row) {
            $record = $this->ledger->load(false, new EntityId($row['id']), $budget)
            ?? throw new CorruptHistoryException();
            $d = $record['definition'];
            if ($d['student_id'] !== $student->value || $d['person_id'] !== $person->id->value) {
                throw new CorruptHistoryException();
            }
            if ($index === 20) {
                break;
            }
            $item = ['id' => $row['id'], 'version' => $record['version'],
                'title' => $d['template']['definition']['title'], 'term_label' => $d['term_label'],
                'status' => $d['status']];
            if ($mode === 'owner') {
                $item['deadline'] = $d['deadline'];
                $item['next_action'] = $this->nextAction($d, $today);
            }
            $items[] = $item;
        }
        [, $currentPerson] = $this->student($student, $mode, $actor, $budget);
        if ($this->actor($mode)->value !== $actor->value || $currentPerson->id->value !== $person->id->value) {
            throw new AccessDeniedException();
        }
        return ['student_id' => $student->value, 'after' => $after?->value, 'items' => $items,
            'next_after' => count($rows) > 20 ? $rows[19]['id'] : null];
    }

    public function copy(EntityId $id, string $kind, string $mode = 'staff'): string
    {
        if (!in_array($kind, ['html', 'pdf'], true)) {
            throw new RecordNotFoundException();
        }
        return $this->transactions->run(function () use ($id, $kind, $mode): string {
            $context = $this->context('read', $id, [], $mode, AgreementLedger::budget());
            $d = $context['current']['definition'];
            if ($d['signature'] !== null) {
                $bytes = $this->ledger->records->document($id, $kind);
                $expected = $d['signature'][$kind];
                if (
                    strlen($bytes) !== $expected['bytes']
                    || !hash_equals($expected['sha256'], hash('sha256', $bytes))
                ) {
                    throw new CorruptHistoryException();
                }
            } else {
                $bytes = $this->renderer->html($id->value, $d);
                if ($kind === 'pdf') {
                    $bytes = $this->renderer->pdf($bytes);
                }
            }
            $this->audit->record($context['actor'], 'agreement.copy_read', $id);
            $fresh = $this->context('read', $id, [], $mode, AgreementLedger::budget());
            if ($fresh['actor']->value !== $context['actor']->value || $fresh['basis'] !== $context['basis']) {
                throw new AccessDeniedException();
            }
            return $bytes;
        });
    }
}
