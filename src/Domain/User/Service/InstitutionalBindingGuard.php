<?php

declare(strict_types=1);

namespace Domain\User\Service;

use Closure;
use Domain\Access\Repository\AccessRepository;
use Domain\Admissions\Repository\AdmissionsRepository;
use Domain\Person\ValueObject\ProfileFacts;
use Domain\Shared\EventSourcing\HistoryReadBudget;
use Domain\Shared\Exception\{AccessDeniedException, ConcurrentModificationException};
use Domain\Shared\Persistence\UnitOfWork;
use Domain\Shared\ValueObject\EntityId;
use Domain\User\Repository\InstitutionalSsoSettingsRepository;
use Domain\User\ValueObject\{
InstitutionalIdentity,
InstitutionalSubject,
InstitutionalSsoAudience,
InstitutionalBoundAccount
};

/** Internal coordinator boundary: consume browser-bound state and verify the provider token before calling. */
final readonly class InstitutionalBindingGuard implements InstitutionalSessionValidator
{
    public function __construct(
        private InstitutionalBindingLedger $bindings,
        private InstitutionalSsoSettingsRepository $settings,
        private InstitutionalSsoSettingsData $data,
        private InstitutionalAccountVerifier $accounts,
        private AdmissionsRepository $people,
        private AccessRepository $permissions,
        private UnitOfWork $transactions,
    ) {
    }

    /**
     * @template T
     * @param Closure(InstitutionalBoundAccount):T $acceptance Writes the SIS session atomically, without external IO.
     * @return T
     */
    public function withAccount(InstitutionalIdentity $identity, Closure $acceptance): mixed
    {
        return $this->transactions->run(function () use ($identity, $acceptance): mixed {
            $this->permissions->lock();
            $budget = new HistoryReadBudget(maximumBytes: 4194304, maximumMilliseconds: 5000);
            $before = $this->current($identity, $budget);
            $result = $acceptance($before);
            $after = $this->current($identity, $budget);
            if (!hash_equals($before->revision, $after->revision)) {
                throw new ConcurrentModificationException();
            }
            return $result;
        });
    }

    public function permits(\Domain\User\ValueObject\InstitutionalSessionContext $context): bool
    {
        try {
            return $this->transactions->run(function () use ($context): bool {
                $this->permissions->lock();
                $this->people->lockPerson($context->person);
                $budget = new HistoryReadBudget(maximumBytes: 4194304, maximumMilliseconds: 5000);
                $root = $this->bindings->load($context->person, $budget);
                $link = $root->current($context->provider);
                if ($link === null) {
                    return false;
                }
                $reference = $link->event->payload()['reference'];
                $current = $this->current(new InstitutionalIdentity(
                    $reference['provider'],
                    $reference['issuer'],
                    $reference['subject'],
                    $reference['email']
                ), $budget);
                $accepted = \Domain\User\ValueObject\InstitutionalSessionContext::of($current);
                return $accepted->fields() === $context->fields();
            });
        } catch (\Throwable) {
            return false;
        }
    }

    private function current(InstitutionalIdentity $identity, HistoryReadBudget $budget): InstitutionalBoundAccount
    {
        $subject = new InstitutionalSubject($identity->provider, $identity->issuer, $identity->subject);
        $claim = $this->bindings->claim($subject, $budget)->claim();
        if ($claim === null) {
            throw new AccessDeniedException();
        }
        $d = $claim->event->payload();
        if (new InstitutionalSubject(...$d['identity'])->fields() !== $subject->fields()) {
            throw new AccessDeniedException();
        }
        $person = new EntityId($d['person_id']);
        $this->people->lockPerson($person);
        $p = $this->people->person($person);
        $verified = $this->accounts->current($p, $budget);
        $account = $verified['account'];
        $root = $this->bindings->load($person, $budget);
        $binding = $root->current($identity->provider);
        $row = $this->settings->settings($identity->provider, true);
        $setup = $this->data->configuration($row);
        $reference = $binding?->event->payload()['reference'];
        if (
            $root->owner() !== $account->user->value || $d['owner_user_id'] !== $account->user->value
            || !$setup['enabled'] || $setup['connection'] === null || $binding === null
            || !$account->eligible(new InstitutionalSsoAudience($setup['students_enabled']))
            || $reference['trust_id'] !== $setup['connection']['trust_id']
            || new InstitutionalSubject($reference['provider'], $reference['issuer'], $reference['subject'])->fields()
                !== $subject->fields()
            || $reference['email'] !== $identity->email || $account->email !== $identity->email
            || !$this->data->connection($identity->provider, $setup)->permitsEmail($identity->email)
        ) {
            throw new AccessDeniedException();
        }
        $expectedIssuer = $identity->provider === 'google' ? 'https://accounts.google.com'
        : 'https://login.microsoftonline.com/' . $setup['connection']['authority'] . '/v2.0';
        if ($identity->issuer !== $expectedIssuer) {
            throw new AccessDeniedException();
        }
        $revision = hash('sha256', json_encode([ProfileFacts::of($p), $verified['core'], $verified['user_version'],
            $account->revision, $this->data->revision($row), $binding->id->value, $binding->hash,
            $claim->id->value, $claim->hash, $root->last()?->id->value, $root->last()?->hash], JSON_THROW_ON_ERROR));
        return new InstitutionalBoundAccount(
            $account,
            $identity->provider,
            $binding->id,
            new EntityId($reference['trust_id']),
            $root->last()->id,
            $root->last()->hash,
            $revision
        );
    }

    public function __debugInfo(): array
    {
        return ['institutional_binding_guard' => '[protected]'];
    }
}
