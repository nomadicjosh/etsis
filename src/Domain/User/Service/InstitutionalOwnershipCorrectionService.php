<?php

declare(strict_types=1);

namespace Domain\User\Service;

use Closure;
use Domain\Access\Repository\AccessRepository;
use Domain\Admissions\Repository\AdmissionsRepository;
use Domain\Audit\Repository\AuditTrail;
use Domain\Person\Service\PersonProfileAccess;
use Domain\Person\ValueObject\ProfileFacts;
use Domain\Shared\EventSourcing\{CorruptHistoryException, HistoryReadBudget, StoredEvent};
use Domain\Shared\Exception\{AccessDeniedException, ConcurrentModificationException, ValidationException};
use Domain\Shared\Exception\RecordNotFoundException;
use Domain\Shared\Persistence\UnitOfWork;
use Domain\Shared\Security\StudentAccess;
use Domain\Shared\Service\{Clock, ReviewProof};
use Domain\Shared\ValueObject\{DerivedIdentity, EntityId};
use Domain\User\InstitutionalIdentityClaim;
use Domain\User\Event\InstitutionalSubjectOwnershipWasCorrected;
use Domain\User\Repository\InstitutionalSsoSettingsRepository;
use Domain\User\ValueObject\{InstitutionalOwnershipCorrection, InstitutionalSubject};
use Throwable;

use function Codefy\Framework\Helpers\trans;

/** Correct only an existing SIS reservation. Provider eligibility and a later link remain separate decisions. */
final readonly class InstitutionalOwnershipCorrectionService
{
    private const string KIND = 'institutional-ownership-correction';

    public function __construct(
        private InstitutionalBindingLedger $bindings,
        private InstitutionalSsoSettingsRepository $settings,
        private InstitutionalSsoSettingsData $data,
        private InstitutionalAccountVerifier $accounts,
        private AdmissionsRepository $people,
        private PersonProfileAccess $profilesAccess,
        private AccessRepository $permissions,
        private StudentAccess $access,
        private UnitOfWork $transactions,
        private AuditTrail $audit,
        private Clock $clock,
        private ReviewProof $proof,
        private AccountSecurityNotices $notices,
    ) {
    }

    private function authorize(EntityId $source, ?EntityId $target, ?EntityId $expected): EntityId
    {
        $actor = $this->access->requirePermission(InstitutionalBindingService::PERMISSION);
        if (
            ($expected !== null && $actor->value !== $expected->value)
            || $this->access->authenticatedUserId()->value !== $actor->value
            || !$this->permissions->isSuper($actor->value)
        ) {
            throw new AccessDeniedException();
        }
        foreach (['admin:dashboard', InstitutionalBindingService::PERMISSION, 'sis:person:manage'] as $permission) {
            if (!$this->permissions->allows($actor->value, $permission)) {
                throw new AccessDeniedException();
            }
        }
        foreach ([$source, ...($target === null ? [] : [$target])] as $id) {
            $person = $this->profilesAccess->person($actor, $id, true);
            if (
                !$this->permissions->allows(
                    $actor->value,
                    $person->ownerUserId?->value === $actor->value ? 'admin:profile' : 'admin:edit:user'
                )
            ) {
                throw new AccessDeniedException();
            }
        }
        return $actor;
    }

    private function run(EntityId $source, ?EntityId $target, Closure $work): array
    {
        $actor = $this->authorize($source, $target, null);
        return $this->transactions->run(function () use ($source, $target, $actor, $work): array {
            $this->permissions->lock();
            $ids = array_unique([$source->value, ...($target === null ? [] : [$target->value])]);
            sort($ids, SORT_STRING);
            foreach ($ids as $id) {
                $this->people->lockPerson(new EntityId($id));
            }
            $this->authorize($source, $target, $actor);
            $budget = new HistoryReadBudget(maximumBytes: 4194304, maximumMilliseconds: 5000);
            return $work($actor, $budget);
        });
    }

    private function person(EntityId $id, HistoryReadBudget $budget): array
    {
        $person = $this->people->person($id);
        $verified = $this->accounts->current($person, $budget);
        $root = $this->bindings->load($id, $budget);
        if ($root->owner() !== null && $root->owner() !== $verified['account']->user->value) {
            throw new CorruptHistoryException();
        }
        return ['person' => $person, 'verified' => $verified, 'root' => $root];
    }

    private function summary(#[\SensitiveParameter] array $person): array
    {
        $p = $person['person'];
        return ['person_id' => $p->id->value, 'name' => $p->givenName . ' ' . $p->familyName,
            'institutional_id' => $p->institutionalId->value, 'email' => $person['verified']['account']->email,
            'sign_in_enabled' => $person['verified']['account']->signInEnabled];
    }

    private function capture(
        EntityId $source,
        EntityId $target,
        InstitutionalSubject $subject,
        EntityId $actor,
        HistoryReadBudget $budget,
    ): array {
        $this->authorize($source, $target, $actor);
        $old = $this->person($source, $budget);
        $new = $this->person($target, $budget);
        $claim = $this->bindings->claim($subject, $budget);
        $settings = $this->data->revision($this->settings->settings($subject->provider, true));
        $basis = ['identity' => $subject->fields(), 'person_id' => $target->value,
            'owner_user_id' => $new['verified']['account']->user->value,
            'previous_person_id' => $source->value,
            'previous_owner_user_id' => $old['verified']['account']->user->value,
            'previous_claim' => InstitutionalIdentityClaim::reference($claim->claim()),
            'source_bindings' => InstitutionalIdentityClaim::reference($old['root']->last()),
            'target_bindings' => InstitutionalIdentityClaim::reference($new['root']->last()),
            'source_profile' => $old['verified']['core'], 'target_profile' => $new['verified']['core'],
            'source_person_revision' => hash('sha256', json_encode(
                ProfileFacts::of($old['person']),
                JSON_THROW_ON_ERROR
            )),
            'target_person_revision' => hash('sha256', json_encode(
                ProfileFacts::of($new['person']),
                JSON_THROW_ON_ERROR
            )),
            'source_user_version' => $old['verified']['user_version'],
            'target_user_version' => $new['verified']['user_version'],
            'source_account_revision' => $old['verified']['account']->revision,
            'target_account_revision' => $new['verified']['account']->revision, 'settings_revision' => $settings];
        return ['source' => $old, 'target' => $new, 'claim' => $claim, 'basis' => $basis,
            'revision' => InstitutionalOwnershipCorrection::sourceRevision($basis)];
    }

    public function context(EntityId $source): array
    {
        return $this->run($source, null, function (EntityId $actor, HistoryReadBudget $budget) use ($source): array {
            $state = $this->contextState($source, $budget);
            $this->audit->record($actor, 'sso.ownership_context_read', $source);
            $this->authorize($source, null, $actor);
            $after = $this->contextState($source, $budget);
            if ($state['revision'] !== $after['revision']) {
                throw new ConcurrentModificationException();
            }
            return ['source' => $this->summary($state['person']), 'providers' => $state['providers']];
        });
    }

    private function contextState(EntityId $source, HistoryReadBudget $budget): array
    {
        $person = $this->person($source, $budget);
        $providers = $revisions = [];
        foreach (['google', 'microsoft'] as $provider) {
            $row = $this->settings->settings($provider, true);
            $config = $this->data->configuration($row);
            $reference = $person['root']->lastForProvider($provider)?->event->payload()['reference'];
            $issuer = $provider === 'google' ? 'https://accounts.google.com'
            : ($config['connection'] === null ? ''
                    : 'https://login.microsoftonline.com/' . $config['connection']['authority'] . '/v2.0');
            $providers[] = ['provider' => $provider, 'issuer' => $reference['issuer'] ?? $issuer,
                'subject' => $reference['subject'] ?? '', 'linked' => $person['root']->current($provider) !== null];
            $revisions[$provider] = $this->data->revision($row);
        }
        return ['person' => $person, 'providers' => $providers, 'revision' => hash('sha256', json_encode([
            ProfileFacts::of($person['person']), $person['verified']['core'],
            $person['verified']['user_version'], $person['verified']['account']->revision,
            InstitutionalIdentityClaim::reference($person['root']->last()), $revisions,
        ], JSON_THROW_ON_ERROR))];
    }

    public function review(
        EntityId $source,
        #[\SensitiveParameter] array $input,
        #[\SensitiveParameter] string $reason,
    ): array {
        [$input, $reason] = $this->normalize($input, $reason);
        $target = new EntityId($input['target_person_id']);
        $subject = new InstitutionalSubject($input['provider'], $input['issuer'], $input['subject']);
        return $this->run($source, $target, function (
            EntityId $actor,
            HistoryReadBudget $budget
        ) use (
            $source,
            $target,
            $subject,
            $input,
            $reason,
        ): array {
            $state = $this->capture($source, $target, $subject, $actor, $budget);
            $unlink = $this->prepare($state, $subject);
            $intent = InstitutionalOwnershipCorrection::intent($actor, $source, $input, $reason);
            $revision = hash('sha256', $intent . ':' . $state['revision']);
            $operation = EntityId::generate();
            $token = $this->proof->issue(self::KIND, 'correct', $subject->claimId(), $actor, $operation, $revision);
            $this->audit->record($actor, 'sso.ownership_reviewed', $source);
            $this->audit->record($actor, 'sso.ownership_target_reviewed', $target);
            $after = $this->capture($source, $target, $subject, $actor, $budget);
            if ($state['revision'] !== $after['revision']) {
                throw new ConcurrentModificationException();
            }
            $this->proof->validate($token, self::KIND, 'correct', $subject->claimId(), $actor, $operation, $revision);
            return ['operation_id' => $operation->value, 'review_token' => $token,
                'version' => $state['claim']->playhead() + 1,
                'source' => $this->summary($state['source']), 'target' => $this->summary($state['target']),
                'identity' => $subject->fields(), 'will_unlink' => $unlink !== null,
                'target_has_link' => $state['target']['root']->current($subject->provider) !== null,
                'input' => $input, 'reason' => $reason];
        });
    }

    private function prepare(#[\SensitiveParameter] array $state, InstitutionalSubject $subject): ?StoredEvent
    {
        $claim = $state['claim']->claim();
        $data = $claim?->event->payload();
        if (
            $data === null || $data['person_id'] !== $state['basis']['previous_person_id']
            || $data['owner_user_id'] !== $state['basis']['previous_owner_user_id']
            || new InstitutionalSubject(...$data['identity'])->fields() !== $subject->fields()
            || $state['basis']['person_id'] === $state['basis']['previous_person_id']
            || $state['basis']['owner_user_id'] === $state['basis']['previous_owner_user_id']
        ) {
            throw new ValidationException([['field' => 'identity', 'message' => trans(
                'Select the person with the actual recorded reservation and a different existing intended person. '
                . 'Verify the exact provider issuer and subject against institutional evidence.',
            )]]);
        }
        $targetLink = $state['target']['root']->current($subject->provider);
        if ($targetLink !== null && $this->subject($targetLink)->fields() === $subject->fields()) {
            throw new CorruptHistoryException();
        }
        $sourceLink = $state['source']['root']->current($subject->provider);
        return $sourceLink !== null && $this->subject($sourceLink)->fields() === $subject->fields()
        ? $sourceLink : null;
    }

    public function confirm(
        EntityId $source,
        #[\SensitiveParameter] array $input,
        #[\SensitiveParameter] string $reason,
        EntityId $operation,
        #[\SensitiveParameter] string $token,
    ): array {
        return $this->confirming($source, $input, $reason, $operation, $token, false);
    }

    /**
     * Reads back an accepted correction under the correction's own permission, locks and proof checks.
     * Records nothing.
     */
    public function confirmed(
        EntityId $source,
        #[\SensitiveParameter] array $input,
        #[\SensitiveParameter] string $reason,
        EntityId $operation,
        #[\SensitiveParameter] string $token,
    ): array {
        return $this->confirming($source, $input, $reason, $operation, $token, true);
    }

    private function confirming(
        EntityId $source,
        #[\SensitiveParameter] array $input,
        #[\SensitiveParameter] string $reason,
        EntityId $operation,
        #[\SensitiveParameter] string $token,
        bool $replay,
    ): array {
        [$input, $reason] = $this->normalize($input, $reason);
        $target = new EntityId($input['target_person_id']);
        $subject = new InstitutionalSubject($input['provider'], $input['issuer'], $input['subject']);
        return $this->run($source, $target, function (
            EntityId $actor,
            HistoryReadBudget $budget
        ) use (
            $source,
            $target,
            $subject,
            $input,
            $reason,
            $operation,
            $token,
            $replay,
        ): array {
            $state = $this->capture($source, $target, $subject, $actor, $budget);
            $intent = InstitutionalOwnershipCorrection::intent($actor, $source, $input, $reason);
            $saved = $state['claim']->receipt($operation);
            if ($saved !== null) {
                $data = $saved->event->payload();
                if (
                    !$saved->event instanceof InstitutionalSubjectOwnershipWasCorrected
                    || $saved->context->actor?->value !== $actor->value || $data['intent'] !== $intent
                ) {
                    throw new AccessDeniedException();
                }
                $this->proof->validate(
                    $token,
                    self::KIND,
                    'correct',
                    $subject->claimId(),
                    $actor,
                    $operation,
                    $data['review_revision'],
                    accepted: true
                );
                if (!$replay) {
                    $this->audit->record($actor, 'sso.ownership_receipt_read', $source);
                }
                $after = $this->capture($source, $target, $subject, $actor, $budget);
                if ($state['revision'] !== $after['revision']) {
                    throw new ConcurrentModificationException();
                }
                return $this->receipt($saved);
            }
            if ($replay) {
                throw new RecordNotFoundException(trans('Identity correction not found.'));
            }
            $link = $this->prepare($state, $subject);
            $revision = hash('sha256', $intent . ':' . $state['revision']);
            $this->proof->validate($token, self::KIND, 'correct', $subject->claimId(), $actor, $operation, $revision);
            $on = $this->clock->now();
            $unlink = null;
            if ($link !== null) {
                $unlinkOperation = DerivedIdentity::from($operation, 'institutional-ownership-unlink');
                $root = $state['source']['root'];
                $unlinkInput = ['provider' => $subject->provider, 'action' => 'unlinked', 'subject' => null,
                    'provider_email' => null, 'evidence_reference' => $input['evidence_reference'],
                    'verified_identity' => true];
                $this->bindings->record($root, [
                    'person_id' => $source->value, 'owner_user_id' => $state['basis']['previous_owner_user_id'],
                    'operation_id' => $unlinkOperation->value,
                    'previous_operation_id' => $root->last()?->context->correlation?->value,
                    'action' => 'unlinked', 'provider' => $subject->provider,
                    'reference' => $link->event->payload()['reference'],
                    'evidence_reference' => $input['evidence_reference'], 'verified_identity' => true,
                    'reason' => $reason, 'intent' => hash('sha256', json_encode([
                        $actor->value, $source->value, $root->playhead(), $unlinkInput, $reason,
                    ], JSON_THROW_ON_ERROR)), 'review_revision' => $revision, 'requested_version' => $root->playhead(),
                ], $actor, $on, causation: $operation);
                $removed = $this->bindings->load($source, $budget);
                $receipt = $removed->receipt($unlinkOperation) ?? throw new CorruptHistoryException();
                if (
                    $removed->playhead() !== $root->playhead() + 1
                    || $removed->last()?->id->value !== $receipt->id->value
                ) {
                    throw new ConcurrentModificationException();
                }
                $unlink = InstitutionalIdentityClaim::reference($receipt);
                // The wrong person's account loses a way to sign in; tell its owner with the correction.
                $this->notices->institutionalLink(
                    new EntityId($state['basis']['previous_owner_user_id']),
                    false,
                    $subject->provider,
                    $unlinkOperation,
                );
            }
            $payload = $state['basis'] + ['operation_id' => $operation->value, 'unlink' => $unlink,
                'evidence_reference' => $input['evidence_reference'], 'verified_identity' => true,
                'reviewed_impact' => true, 'reason' => $reason, 'intent' => $intent,
                'source_revision' => $state['revision'], 'review_revision' => $revision];
            $this->bindings->correctOwnership($state['claim'], $payload, $actor, $on);
            $after = $this->capture($source, $target, $subject, $actor, $budget);
            $receipt = $after['claim']->receipt($operation) ?? throw new CorruptHistoryException();
            if (
                $after['claim']->claim()?->id->value !== $receipt->id->value
                || $receipt->event->playhead() !== $state['claim']->playhead() + 1
                || $receipt->event->payload()['intent'] !== $intent
                || $receipt->event->payload()['source_revision'] !== $state['revision']
            ) {
                throw new ConcurrentModificationException();
            }
            $expected = $state['basis'];
            $expected['previous_claim'] = InstitutionalIdentityClaim::reference($receipt);
            $expected['source_bindings'] = $unlink ?? $expected['source_bindings'];
            if (InstitutionalOwnershipCorrection::sourceRevision($expected) !== $after['revision']) {
                throw new ConcurrentModificationException();
            }
            $this->audit->record($actor, 'sso.ownership_corrected', $source);
            $this->audit->record($actor, 'sso.ownership_received', $target);
            $final = $this->capture($source, $target, $subject, $actor, $budget);
            if ($after['revision'] !== $final['revision']) {
                throw new ConcurrentModificationException();
            }
            $this->proof->validate($token, self::KIND, 'correct', $subject->claimId(), $actor, $operation, $revision);
            return $this->receipt($receipt);
        });
    }

    private function subject(StoredEvent $stored): InstitutionalSubject
    {
        $reference = $stored->event->payload()['reference'];
        return new InstitutionalSubject($reference['provider'], $reference['issuer'], $reference['subject']);
    }

    private function receipt(StoredEvent $stored): array
    {
        $data = $stored->event->payload();
        return ['source_person_id' => $data['previous_person_id'], 'target_person_id' => $data['person_id'],
            'provider' => $data['identity']['provider'], 'operation_id' => $data['operation_id'],
            'action' => 'ownership_corrected', 'version' => $stored->event->playhead(),
            'old_link_removed' => $data['unlink'] !== null];
    }

    private function normalize(#[\SensitiveParameter] array $input, #[\SensitiveParameter] string $reason): array
    {
        try {
            return InstitutionalOwnershipCorrection::input($input, $reason);
        } catch (Throwable) {
            throw new ValidationException([['field' => 'identity', 'message' => trans(
                'Verify both existing people and the exact provider issuer and subject, '
                . 'record an evidence reference and reason, and confirm the access impact.',
            )]]);
        }
    }

    public function __debugInfo(): array
    {
        return ['institutional_ownership_correction' => '[protected]'];
    }
}
