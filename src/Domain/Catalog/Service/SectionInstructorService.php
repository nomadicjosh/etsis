<?php

declare(strict_types=1);

namespace Domain\Catalog\Service;

use DateTimeZone;
use Domain\Audit\Repository\AuditTrail;
use Domain\Catalog\Repository\SectionInstructorRepository;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Exception\ValidationException;
use Domain\Shared\Persistence\UnitOfWork;
use Domain\Shared\Security\StudentAccess;
use Domain\Shared\Service\Clock;
use Domain\Shared\ValueObject\EntityId;

use function Codefy\Framework\Helpers\trans;

/**
 * Team teaching. A section has one primary instructor, kept on the section itself, and up to 20 additional
 * instructors. Every assigned instructor may grade the section and teaches it in Moodle once the offering is
 * published again. Only faculty-role accounts with a person record can be added. Changes are checked against the
 * reviewed revision, audited, and kept: a removal ends the assignment instead of deleting it.
 */
final readonly class SectionInstructorService
{
    public const string PERMISSION = 'sis:catalog:manage';
    private const int LIMIT = 20;

    public function __construct(
        private SectionInstructorRepository $records,
        private StudentAccess $access,
        private UnitOfWork $transactions,
        private AuditTrail $audit,
        private Clock $clock,
    ) {
    }

    /** @return array<string,mixed> */
    public function view(EntityId $section): array
    {
        $actor = $this->access->requirePermission(self::PERMISSION);
        $view = $this->current($section);
        $this->same($actor);
        return $view;
    }

    /** @return array<string,mixed> */
    public function add(EntityId $section, EntityId $user, string $revision): array
    {
        return $this->change($section, $revision, function (
            array $row,
            array $additional,
            EntityId $actor
        ) use (
            $section,
            $user,
        ): void {
            if ($row['faculty_user_id'] === null) {
                $this->invalid(trans('Choose a primary instructor for this section first.'));
            }
            $assigned = [$row['faculty_user_id'], ...array_column($additional, 'user_id')];
            if (in_array($user->value, $assigned, true)) {
                $this->invalid(trans('This person already teaches this section.'));
            }
            if (count($additional) >= self::LIMIT) {
                $this->invalid(trans('A section can have up to 20 additional instructors.'));
            }
            $account = $this->records->account($user);
            if ($account === null || !$this->records->hasFacultyRole($user)) {
                $this->invalid(trans('Choose a person with a faculty sign-in account.'));
            }
            $this->records->add($section, $user, new EntityId($account['person_id']), $actor, $this->now());
            $this->audit->record($actor, 'catalog.sections.instructor_added', $section);
        });
    }

    /** @return array<string,mixed> */
    public function remove(EntityId $section, EntityId $user, string $revision): array
    {
        return $this->change($section, $revision, function (
            array $row,
            array $additional,
            EntityId $actor
        ) use (
            $section,
            $user,
        ): void {
            if (!$this->records->end($section, $user, $actor, $this->now())) {
                $this->invalid(trans('This person is not an additional instructor of this section.'));
            }
            $this->audit->record($actor, 'catalog.sections.instructor_removed', $section);
        });
    }

    /**
     * Swap the primary with one of the additional instructors in one step. The former primary stays on the section
     * as an additional instructor.
     *
     * @return array<string,mixed>
     */
    public function makePrimary(EntityId $section, EntityId $user, string $revision): array
    {
        return $this->change($section, $revision, function (
            array $row,
            array $additional,
            EntityId $actor
        ) use (
            $section,
            $user,
        ): void {
            if (!in_array($user->value, array_column($additional, 'user_id'), true)) {
                $this->invalid(trans('Choose one of the additional instructors.'));
            }
            $now = $this->now();
            $this->records->end($section, $user, $actor, $now);
            $former = $row['faculty_user_id'] === null ? null : new EntityId($row['faculty_user_id']);
            $this->records->setPrimary($section, $user);
            if ($former !== null) {
                $account = $this->records->account($former);
                if ($account !== null) {
                    $this->records->add($section, $former, new EntityId($account['person_id']), $actor, $now);
                }
            }
            $this->audit->record($actor, 'catalog.sections.primary_instructor_changed', $section);
        });
    }

    /**
     * @param callable(array{id:string,code:string,faculty_user_id:?string}, list<array<string,string>>, EntityId):void
     *     $apply
     * @return array<string,mixed>
     */
    private function change(EntityId $section, string $revision, callable $apply): array
    {
        $actor = $this->access->requirePermission(self::PERMISSION);
        return $this->transactions->run(function () use ($section, $revision, $apply, $actor): array {
            $this->records->lock($section);
            $this->same($actor);
            $before = $this->current($section);
            if (!hash_equals($before['revision'], $revision)) {
                throw new ConcurrentModificationException(
                    trans('The section instructors changed. Review the current list before saving.'),
                );
            }
            $apply($this->records->section($section), $this->records->additional($section), $actor);
            $this->same($actor);
            return $this->current($section);
        });
    }

    /** @return array<string,mixed> */
    private function current(EntityId $section): array
    {
        $row = $this->records->section($section);
        $primary = $row['faculty_user_id'] === null
        ? null
        : $this->records->account(new EntityId($row['faculty_user_id']));
        $additional = array_values(array_filter(
            $this->records->additional($section),
            static fn(array $a): bool => $a['user_id'] !== $row['faculty_user_id'],
        ));
        $people = array_map(
            static fn(array $a): array => ['user_id' => $a['user_id'], 'name' => $a['name']],
            $additional,
        );
        return [
            'section_id' => $row['id'],
            'section_code' => $row['code'],
            'primary' => $row['faculty_user_id'] === null ? null : [
                'user_id' => $row['faculty_user_id'],
                'name' => $primary['name'] ?? trans('Account without a person record'),
            ],
            'additional' => $people,
            'limit' => self::LIMIT,
            'revision' => hash('sha256', json_encode(
                [$row['id'], $row['faculty_user_id'], array_column($additional, 'user_id')],
                JSON_THROW_ON_ERROR,
            )),
        ];
    }

    private function same(EntityId $actor): void
    {
        if (
            $this->access->requirePermission(self::PERMISSION)->value !== $actor->value
            || $this->access->authenticatedUserId()->value !== $actor->value
        ) {
            throw new AccessDeniedException();
        }
    }

    private function now(): string
    {
        return $this->clock->now()->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z');
    }

    private function invalid(string $message): never
    {
        throw new ValidationException([['field' => 'user_id', 'message' => $message]]);
    }
}
