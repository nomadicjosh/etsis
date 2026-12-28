<?php

declare(strict_types=1);

namespace Domain\User\Service;

use Domain\Access\Repository\AccessRepository;
use Domain\Admissions\Repository\AdmissionsRepository;
use Domain\Audit\Repository\AuditTrail;
use Domain\Person\Service\PersonProfileAccess;
use Domain\Person\ValueObject\ProfileFacts;
use Domain\Shared\EventSourcing\{HistoryReadBudget, CorruptHistoryException};
use Domain\Shared\Exception\{AccessDeniedException, ConcurrentModificationException, ValidationException};
use Domain\Shared\Exception\RecordNotFoundException;
use Domain\Shared\Persistence\UnitOfWork;
use Domain\Shared\Security\StudentAccess;
use Domain\Shared\Service\{Clock, ReviewProof};
use Domain\Shared\ValueObject\EntityId;
use Domain\User\Repository\InstitutionalSsoSettingsRepository;
use Domain\User\ValueObject\{InstitutionalSubject, InstitutionalSsoAudience};

use function Codefy\Framework\Helpers\trans;

/** Reviewed directory provisioning only. A later verified callback must prove the same stable identity. */
final readonly class InstitutionalBindingService
{
    public const string PERMISSION = 'admin:sso:link';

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

    private function authorize(EntityId $person, ?EntityId $expected = null): array
    {
        $actor = $this->access->requirePermission(self::PERMISSION);
        $p = $this->profilesAccess->person($actor, $person, true);
        if (
            ($expected !== null && $expected->value !== $actor->value)
            || $this->access->authenticatedUserId()->value !== $actor->value
            || !$this->permissions->allows($actor->value, 'admin:dashboard')
            || !$this->permissions->allows($actor->value, self::PERMISSION)
            || !$this->permissions->allows($actor->value, 'sis:person:manage')
            || !$this->permissions->allows(
                $actor->value,
                $p->ownerUserId?->value === $actor->value ? 'admin:profile' : 'admin:edit:user'
            )
            || ($p->ownerUserId !== null && $this->permissions->isSuper($p->ownerUserId->value)
                && !$this->permissions->isSuper($actor->value))
        ) {
            throw new AccessDeniedException();
        }
        return [$actor, $p];
    }

    private function run(EntityId $person, \Closure $work): array
    {
        [$actor] = $this->authorize($person);
        return $this->transactions->run(function () use ($person, $actor, $work): array {
            $budget = new HistoryReadBudget(maximumBytes: 4194304, maximumMilliseconds: 5000);
            $this->permissions->lock();
            $this->people->lockPerson($person);
            $state = $this->state($person, $actor, $budget);
            return $work($actor, $state, $budget);
        });
    }

    private function state(EntityId $person, EntityId $actor, HistoryReadBudget $budget): array
    {
        [, $p] = $this->authorize($person, $actor);
        if ($p->ownerUserId === null) {
            throw new AccessDeniedException();
        }
        $verified = $this->accounts->current($p, $budget);
        $account = $verified['account'];
        $root = $this->bindings->load($person, $budget);
        if ($root->owner() !== null && $root->owner() !== $p->ownerUserId->value) {
            throw new CorruptHistoryException();
        }
        $providers = [];
        $references = [];
        foreach (['google', 'microsoft'] as $provider) {
            $row = $this->settings->settings($provider, true);
            $config = $this->data->configuration($row);
            $binding = $root->current($provider);
            if ($binding !== null) {
                $this->owned(new InstitutionalSubject(...array_intersect_key(
                    $binding->event->payload()['reference'],
                    array_flip(['provider', 'issuer', 'subject'])
                )), $person, $p->ownerUserId, $budget, true);
            }
            $providers[$provider] = ['row' => $row, 'config' => $config];
            $references[$provider] = $this->data->revision($row);
        }
        $contextRevision = hash('sha256', json_encode([
            ProfileFacts::of($p), $verified['core'], $verified['user_version'], $account->revision, $references,
        ], JSON_THROW_ON_ERROR));
        return ['person' => $p, 'account' => $account, 'root' => $root, 'providers' => $providers,
            'context_revision' => $contextRevision,
            'revision' => hash('sha256', json_encode([$contextRevision, $root->playhead(),
                $root->last()?->id->value, $root->last()?->hash], JSON_THROW_ON_ERROR))];
    }

    private function verify(EntityId $actor, array $state, HistoryReadBudget $budget): void
    {
        $current = $this->state($state['person']->id, $actor, $budget);
        if (!hash_equals($state['revision'], $current['revision'])) {
            throw new ConcurrentModificationException();
        }
    }

    public function context(EntityId $person): array
    {
        return $this->run($person, function (
            EntityId $actor,
            array $state,
            HistoryReadBudget $budget
        ) use ($person): array {
            $providers = [];
            foreach ($state['providers'] as $provider => $setup) {
                $link = $state['root']->current($provider);
                $ref = $link?->event->payload()['reference'];
                $connection = $setup['config']['connection'];
                $eligible = $state['account']->eligible(
                    new InstitutionalSsoAudience($setup['config']['students_enabled'])
                )
                    && $connection !== null
                    && $this->data->connection($provider, $setup['config'])->permitsEmail($state['account']->email);
                $providers[] = ['provider' => $provider, 'configured' => $connection !== null,
                    'provider_enabled' => $setup['config']['enabled'], 'eligible' => $eligible,
                    'linked' => $link !== null, 'connection_matches' => $link !== null && $connection !== null
                        && $ref['trust_id'] === $connection['trust_id'],
                    'email_matches' => $link !== null && $ref['email'] === $state['account']->email,
                    'subject' => $ref['subject'] ?? null, 'provider_email' => $ref['email'] ?? null];
            }
            $this->audit->record($actor, 'sso.bindings_read', $person);
            $this->verify($actor, $state, $budget);
            return ['person_id' => $person->value,
                'name' => $state['person']->givenName . ' ' . $state['person']->familyName,
                'institutional_id' => $state['person']->institutionalId->value, 'email' => $state['account']->email,
                'sign_in_enabled' => $state['account']->signInEnabled, 'version' => $state['root']->playhead(),
                'can_recover' => $this->permissions->isSuper($actor->value),
                'providers' => $providers];
        });
    }

    public function review(
        EntityId $person,
        int $version,
        #[\SensitiveParameter] array $input,
        #[\SensitiveParameter] string $reason
    ): array {
        [$input, $reason] = $this->normalize($input, $reason);
        return $this->run($person, function (
            EntityId $actor,
            array $state,
            HistoryReadBudget $budget
        ) use (
            $person,
            $version,
            $input,
            $reason,
        ): array {
            $reference = $this->prepare($state, $version, $input, $budget);
            $intent = $this->intent($person, $actor, $version, $input, $reason);
            $revision = hash('sha256', $intent . ':' . $state['revision']);
            $operation = EntityId::generate();
            $token = $this->proof->issue('sso-binding', $input['action'], $person, $actor, $operation, $revision);
            $this->audit->record($actor, 'sso.binding_reviewed', $person);
            $this->verify($actor, $state, $budget);
            $this->proof->validate($token, 'sso-binding', $input['action'], $person, $actor, $operation, $revision);
            return ['person_id' => $person->value, 'operation_id' => $operation->value, 'review_token' => $token,
                'provider' => $input['provider'], 'action' => $input['action'], 'subject' => $reference['subject'],
                'provider_email' => $reference['email'],
                'name' => $state['person']->givenName . ' ' . $state['person']->familyName];
        });
    }

    public function confirm(
        EntityId $person,
        int $version,
        #[\SensitiveParameter] array $input,
        #[\SensitiveParameter] string $reason,
        EntityId $operation,
        #[\SensitiveParameter] string $token
    ): array {
        return $this->confirming($person, $version, $input, $reason, $operation, $token, false);
    }

    /**
     * Reads back an accepted binding change under the change's own permission, locks and proof checks.
     * Records nothing.
     */
    public function confirmed(
        EntityId $person,
        int $version,
        #[\SensitiveParameter] array $input,
        #[\SensitiveParameter] string $reason,
        EntityId $operation,
        #[\SensitiveParameter] string $token
    ): array {
        return $this->confirming($person, $version, $input, $reason, $operation, $token, true);
    }

    private function confirming(
        EntityId $person,
        int $version,
        #[\SensitiveParameter] array $input,
        #[\SensitiveParameter] string $reason,
        EntityId $operation,
        #[\SensitiveParameter] string $token,
        bool $replay,
    ): array {
        [$input, $reason] = $this->normalize($input, $reason);
        return $this->run($person, function (
            EntityId $actor,
            array $state,
            HistoryReadBudget $budget
        ) use (
            $person,
            $version,
            $input,
            $reason,
            $operation,
            $token,
            $replay,
        ): array {
            $intent = $this->intent($person, $actor, $version, $input, $reason);
            $saved = $state['root']->receipt($operation);
            if ($saved !== null) {
                $d = $saved->event->payload();
                if ($saved->context->actor?->value !== $actor->value || $d['intent'] !== $intent) {
                    throw new AccessDeniedException();
                }
                $this->proof->validate(
                    $token,
                    'sso-binding',
                    $input['action'],
                    $person,
                    $actor,
                    $operation,
                    $d['review_revision'],
                    accepted: true
                );
                if (!$replay) {
                    $this->audit->record($actor, 'sso.binding_receipt_read', $person);
                }
                $this->verify($actor, $state, $budget);
                return $this->receipt($saved);
            }
            if ($replay) {
                throw new RecordNotFoundException(trans('Identity change not found.'));
            }
            $revision = hash('sha256', $intent . ':' . $state['revision']);
            $this->proof->validate($token, 'sso-binding', $input['action'], $person, $actor, $operation, $revision);
            $reference = $this->prepare($state, $version, $input, $budget);
            $subject = new InstitutionalSubject($reference['provider'], $reference['issuer'], $reference['subject']);
            $claim = $this->owned($subject, $person, $state['account']->user, $budget);
            $on = $this->clock->now();
            if ($claim->claim() === null) {
                $this->bindings->reserve($subject, $person, $state['account']->user, $operation, $actor, $on, $reason);
            }
            $this->bindings->record($state['root'], [
                'person_id' => $person->value, 'owner_user_id' => $state['account']->user->value,
                'operation_id' => $operation->value,
                'previous_operation_id' => $state['root']->last()?->context->correlation?->value,
                'action' => $input['action'], 'provider' => $input['provider'], 'reference' => $reference,
                'evidence_reference' => $input['evidence_reference'], 'verified_identity' => true,
                'reason' => $reason, 'intent' => $intent,
                'review_revision' => $revision, 'requested_version' => $version,
            ], $actor, $on);
            // Committed with the decision: a refused or rolled-back link change tells the owner nothing.
            $this->notices->institutionalLink(
                $state['account']->user,
                $input['action'] === 'linked',
                $input['provider'],
                $operation,
            );
            $after = $this->state($person, $actor, $budget);
            if (!hash_equals($state['context_revision'], $after['context_revision'])) {
                throw new ConcurrentModificationException();
            }
            $receipt = $after['root']->receipt($operation) ?? throw new CorruptHistoryException();
            $this->audit->record($actor, 'sso.binding_recorded', $person);
            $this->verify($actor, $after, $budget);
            $this->proof->validate($token, 'sso-binding', $input['action'], $person, $actor, $operation, $revision);
            return $this->receipt($receipt);
        });
    }

    private function owned(
        InstitutionalSubject $subject,
        EntityId $person,
        EntityId $owner,
        HistoryReadBudget $budget,
        bool $required = false
    ): \Domain\User\InstitutionalIdentityClaim {
        $claim = $this->bindings->claim($subject, $budget);
        $payload = $claim->claim()?->event->payload();
        if ($payload !== null && new InstitutionalSubject(...$payload['identity'])->fields() !== $subject->fields()) {
            throw new CorruptHistoryException();
        }
        if (
            ($required && $payload === null) || ($payload !== null
            && ($payload['person_id'] !== $person->value || $payload['owner_user_id'] !== $owner->value))
        ) {
            throw new AccessDeniedException(trans('This provider identity cannot be assigned to this account.'));
        }
        return $claim;
    }

    private function prepare(array $state, int $version, array $input, HistoryReadBudget $budget): array
    {
        if ($version !== $state['root']->playhead()) {
            throw new ConcurrentModificationException();
        }
        $existing = $state['root']->current($input['provider']);
        if ($input['action'] === 'unlinked') {
            if ($existing === null) {
                throw new ConcurrentModificationException();
            }
            return $existing->event->payload()['reference'];
        }
        $config = $state['providers'][$input['provider']]['config'];
        if (
            $existing !== null || $config['connection'] === null
            || !$state['account']->eligible(new InstitutionalSsoAudience($config['students_enabled']))
            || $input['provider_email'] !== $state['account']->email
        ) {
            throw new ValidationException([['field' => 'identity', 'message' => trans(
                'Use an eligible existing account, an exact verified email and a configured provider. '
                . 'Unlink an existing identity before replacement.'
            )]]);
        }
        $connection = $this->data->connection($input['provider'], $config);
        if (!$connection->permitsEmail($input['provider_email'])) {
            throw $this->invalid();
        }
        $issuer = $input['provider'] === 'google' ? 'https://accounts.google.com'
        : 'https://login.microsoftonline.com/' . $connection->authority . '/v2.0';
        $subject = new InstitutionalSubject($input['provider'], $issuer, $input['subject']);
        $this->owned($subject, $state['person']->id, $state['account']->user, $budget);
        return $subject->fields() + [
            'trust_id' => $config['connection']['trust_id'], 'email' => $input['provider_email'],
        ];
    }

    private function normalize(#[\SensitiveParameter] array $input, #[\SensitiveParameter] string $reason): array
    {
        $keys = array_keys($input);
        sort($keys);
        if (
            $keys !== [
                'action', 'evidence_reference', 'provider', 'provider_email', 'subject', 'verified_identity',
            ]
            || !in_array($input['provider'], ['google', 'microsoft'], true)
            || !in_array($input['action'], ['linked', 'unlinked'], true) || $input['verified_identity'] !== true
            || !is_string($input['evidence_reference']) || $input['evidence_reference'] === ''
            || $input['evidence_reference'] !== trim($input['evidence_reference'])
            || mb_strlen($input['evidence_reference']) > 255
            || !mb_check_encoding($input['evidence_reference'], 'UTF-8')
            || preg_match('/[\x00-\x1f\x7f]/u', $input['evidence_reference'])
        ) {
            throw $this->invalid();
        }
        $reason = trim($reason);
        if (
            $reason === '' || mb_strlen($reason) > 500 || !mb_check_encoding($reason, 'UTF-8')
            || preg_match('/[\x00-\x1f\x7f]/u', $reason)
        ) {
            throw $this->invalid();
        }
        if ($input['action'] === 'linked') {
            if (
                !is_string($input['subject']) || str_contains($input['subject'], '@')
                || !is_string($input['provider_email'])
                || strtolower($input['provider_email']) !== $input['provider_email']
                || strlen($input['provider_email']) > 191
                || filter_var($input['provider_email'], FILTER_VALIDATE_EMAIL) === false
            ) {
                throw $this->invalid();
            }
        } elseif ($input['subject'] !== null || $input['provider_email'] !== null) {
            throw $this->invalid();
        }
        return [array_replace(array_fill_keys([
            'provider', 'action', 'subject', 'provider_email', 'evidence_reference', 'verified_identity',
        ], null), $input), $reason];
    }

    private function intent(EntityId $person, EntityId $actor, int $version, array $input, string $reason): string
    {
        return hash('sha256', json_encode([
            $actor->value, $person->value, $version, $input, $reason,
        ], JSON_THROW_ON_ERROR));
    }

    private function receipt(\Domain\Shared\EventSourcing\StoredEvent $stored): array
    {
        $d = $stored->event->payload();
        return ['person_id' => $d['person_id'], 'operation_id' => $d['operation_id'], 'provider' => $d['provider'],
            'action' => $d['action'], 'version' => $stored->event->playhead()];
    }

    private function invalid(): ValidationException
    {
        return new ValidationException([['field' => 'identity', 'message' => trans(
            'Verify the exact provider identity and email against this person, '
            . 'and record an evidence reference and reason.'
        )]]);
    }

    public function __debugInfo(): array
    {
        return ['institutional_bindings' => '[protected]'];
    }
}
