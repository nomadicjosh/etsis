<?php

declare(strict_types=1);

namespace Domain\Person\Service;

use Domain\Admissions\Repository\AdmissionsRepository;
use Domain\Audit\Repository\AuditTrail;
use Domain\Person\Person;
use Domain\Person\Repository\PersonProfileRepository;
use Domain\Person\ValueObject\ProfileCorrectionReason;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Persistence\UnitOfWork;
use Domain\Shared\Security\StudentAccess;
use Domain\Shared\ValueObject\EntityId;
use Domain\User\Repository\UserAggregateRepository;
use Domain\User\Service\UserAccountAccess;
use Domain\User\User;
use Domain\User\ValueObject\UserId;
use Qubus\ValueObjects\Person\Name;
use Qubus\ValueObjects\StringLiteral\StringLiteral;

final readonly class PersonProfileEditor
{
    public function __construct(
        private AdmissionsRepository $people,
        private PersonProfileRepository $profiles,
        private UserAggregateRepository $users,
        private UserAccountAccess $accounts,
        private StudentAccess $access,
        private UnitOfWork $transactions,
        private AuditTrail $audit,
        private ProfileLedger $history,
    ) {
    }

    /** Explicit command scope for server workers; never changes the session or container binding. */
    public function forAccess(StudentAccess $access): self
    {
        return new self(
            $this->people,
            $this->profiles,
            $this->users,
            $this->accounts->forAccess($access),
            $access,
            $this->transactions,
            $this->audit,
            $this->history,
        );
    }

    /** @return array{person: Person, revision: string, version: int} */
    public function view(EntityId $id): array
    {
        $this->access->requirePermission('sis:person:manage');
        $person = $this->people->person($id);

        $version = $this->history->verify($person);
        return ['person' => $person, 'revision' => $this->revision($person, $version), 'version' => $version];
    }

    public function receipt(EntityId $id, int $version, #[\SensitiveParameter] ?array $submission = null): ?array
    {
        $actor = $this->access->requirePermission('sis:person:manage');
        $owner = $this->people->person($id)->ownerUserId;
        if ($owner === null) {
            throw new AccessDeniedException('A linked account is required.');
        }
        $intent = null;
        if ($submission !== null) {
            foreach (['given_name', 'family_name', 'revision', 'reason'] as $field) {
                if (!is_string($submission[$field] ?? null)) {
                    throw new \InvalidArgumentException('Supply the original profile correction.');
                }
            }
            if (!is_bool($submission['directory_restricted'] ?? null)) {
                throw new \InvalidArgumentException('Supply the original directory decision.');
            }
            $intent = self::instruction(
                $submission['revision'],
                $submission['given_name'],
                $submission['family_name'],
                $submission['directory_restricted'],
                ProfileCorrectionReason::normalize($submission['reason']),
            );
        }
        return $this->accounts->update($owner, function () use ($id, $owner, $actor, $version, $intent): ?array {
            $this->profiles->lock($id);
            $current = $this->people->person($id);
            if (
                $current->ownerUserId?->value !== $owner->value
                || $this->access->requirePermission('sis:person:manage')->value !== $actor->value
            ) {
                throw new AccessDeniedException('The profile editor or linked account changed.');
            }
            $receipt = $this->history->profileCorrection($current, $actor, $version, $intent);
            if ($receipt !== null) {
                $this->audit->record($actor, 'person.profile_correction_receipt', $id);
            }
            $verified = $this->people->person($id);
            if (
                $verified->ownerUserId?->value !== $owner->value
                || $this->access->requirePermission('sis:person:manage')->value !== $actor->value
            ) {
                throw new AccessDeniedException('The profile editor or linked account changed.');
            }
            if (
                $receipt !== null &&
                $this->history->profileCorrection($verified, $actor, $version, $intent) !== $receipt
            ) {
                throw new CorruptHistoryException();
            }
            return $receipt;
        });
    }

    private static function instruction(
        string $revision,
        string $givenName,
        string $familyName,
        bool $restricted,
        #[\SensitiveParameter] string $reason,
    ): string {
        return ProfileLedger::intent([$revision, trim($givenName), trim($familyName), $restricted, $reason]);
    }

    public function save(
        EntityId $id,
        string $givenName,
        string $familyName,
        bool $restricted,
        string $revision,
        #[\SensitiveParameter] string $reason,
    ): void {
        $actor = $this->access->requirePermission('sis:person:manage');
        $reason = ProfileCorrectionReason::normalize($reason);
        $initial = $this->people->person($id);
        if ($initial->ownerUserId === null) {
            throw new \DomainException('A person must have a sign-in account.');
        }
        $intent = self::instruction($revision, $givenName, $familyName, $restricted, $reason);
        $operation = ProfileLedger::operation($id, $actor, $intent);
        $this->transactions->run(function () use (
            $id,
            $givenName,
            $familyName,
            $restricted,
            $revision,
            $actor,
            $initial,
            $intent,
            $operation,
            $reason,
        ): void {
            $save = function () use (
                $id,
                $givenName,
                $familyName,
                $restricted,
                $revision,
                $actor,
                $initial,
                $intent,
                $operation,
                $reason,
            ): void {
                $this->profiles->lock($id);
                if ($this->access->requirePermission('sis:person:manage')->value !== $actor->value) {
                    throw new \Domain\Shared\Exception\AccessDeniedException('The profile editor changed.');
                }
                if ($this->history->receipt($id, $operation, $actor, $intent) !== null) {
                    return;
                }
                $person = $this->people->person($id);
                if (
                    $person->ownerUserId?->value !== $initial->ownerUserId->value
                    || !hash_equals($this->revision($person, $this->history->verify($person)), $revision)
                ) {
                    throw new ConcurrentModificationException('Reload this person before saving.');
                }
                $given = trim($givenName);
                $family = trim($familyName);
                $changed = new Person(
                    $id,
                    $person->ownerUserId,
                    $given,
                    $family,
                    $person->institutionalId,
                    $restricted,
                    $person->identityVersion
                );
                if (
                    $person->givenName !== $given || $person->familyName !== $family
                ) {
                    /** @var User $user */
                    $user = $this->users->loadAggregateRoot(new UserId($person->ownerUserId->value));
                    $user->changeName(new Name(
                        new StringLiteral($given),
                        $user->name()->getMiddleName(),
                        new StringLiteral($family)
                    ));
                    $this->users->saveProfile($user, $this->history->accountContext(
                        $actor,
                        \Domain\Shared\ValueObject\DerivedIdentity::from($operation, 'person.account.name'),
                        reason: $reason,
                    ));
                }
                $this->profiles->save($id, $given, $family, $restricted);
                $this->history->record($person, $changed, $operation, $actor, $intent, reason: $reason);
                $position = $this->history->verify($changed);
                if ($this->access->requirePermission('sis:person:manage')->value !== $actor->value) {
                    throw new \Domain\Shared\Exception\AccessDeniedException('The profile editor changed.');
                }
                $this->audit->record($actor, 'person.profile_updated', $id);
                if ($this->access->requirePermission('sis:person:manage')->value !== $actor->value) {
                    throw new \Domain\Shared\Exception\AccessDeniedException('The profile editor changed.');
                }
                $current = $this->people->person($id);
                if (
                    \Domain\Person\ValueObject\ProfileFacts::of($current)
                    !== \Domain\Person\ValueObject\ProfileFacts::of($changed)
                    || $this->history->verify($current) !== $position
                ) {
                    throw new ConcurrentModificationException('The person changed during the profile correction.');
                }
            };
            // The shared account boundary also protects super users from profile takeover.
            $this->accounts->update($initial->ownerUserId, $save);
        });
    }

    private function revision(Person $person, int $version): string
    {
        return hash('sha256', json_encode(
            [$person->id->value, $person->ownerUserId?->value,
            $person->givenName,
                $person->familyName,
                $person->directoryRestricted,
                $version],
            JSON_THROW_ON_ERROR
        ));
    }
}
