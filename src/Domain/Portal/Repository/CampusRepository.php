<?php

declare(strict_types=1);

namespace Domain\Portal\Repository;

use Domain\Shared\ValueObject\EntityId;

interface CampusRepository
{
    /** @return list<array<string, mixed>> */
    public function searchTerms(string $code, ?EntityId $after = null): array;
    /** @return list<array<string, mixed>> */
    public function terms(?EntityId $include = null): array;
    /** @return list<array<string, mixed>> */
    public function programs(string $search = '', ?EntityId $after = null): array;
    /** @return array{items: list<array<string, mixed>>, next_after: ?string} */
    public function sections(
        ?EntityId $term,
        string $search,
        ?EntityId $after,
        ?EntityId $courseId = null,
        ?EntityId $sectionId = null,
    ): array;
    /** @return list<array<string, mixed>> */
    public function news(?EntityId $owner, ?EntityId $after = null): array;
    /** @return array<string, mixed> */
    public function article(string $code, ?EntityId $owner): array;
    public function audience(EntityId $post): string;
    public function setAudience(EntityId $post, string $audience): void;
    public function personForUser(EntityId $user): EntityId;
    public function lockPerson(EntityId $person): void;

    public function lockTranscriptStudent(EntityId $student): void;
    public function requireOwnedAccount(EntityId $user, EntityId $account): void;
    /** @return list<array<string, mixed>> */
    public function registrationStudents(EntityId $person): array;
    public function registrationStudent(EntityId $person, EntityId $enrollment): ?EntityId;
    /** @return array{enrollments:list<array<string,mixed>>,next_after:?string} */
    public function registeredSections(
        EntityId $student,
        ?EntityId $after = null,
        ?EntityId $enrollment = null,
    ): array;
    /** @return list<array{id: string}> */
    public function studentLinks(EntityId $person): array;
    /** @return array<string, mixed> */
    public function gradeContext(EntityId $user): array;
    /** @return array{enrollments:list<array<string,mixed>>,next_after:?string} */
    public function courseworkChoices(EntityId $student, ?EntityId $after = null): array;
    /** @return array{person: array<string, mixed>, students: list<array{id: string}>} */
    public function profileContext(EntityId $user): array;
    /** @return array<string, mixed> */
    public function transcriptContext(EntityId $user): array;
    /** @return array<string, mixed> */
    public function accountOverview(EntityId $user): array;
    /** @return array{person_id: string, items: list<array<string, mixed>>, next_after: ?string} */
    public function applications(
        EntityId $user,
        ?EntityId $after = null,
        ?EntityId $application = null,
    ): array;
    /** @return array<string, mixed> */
    public function ownedStudent(EntityId $user, EntityId $student): array;
    /** @return array<string, mixed> */
    public function ownedCourseworkSection(EntityId $user, EntityId $section): array;
    /** @return list<array<string, mixed>> */
    public function enrollments(EntityId $student): array;
    /** @param array<string, scalar> $data */
    public function addTranscriptRequest(EntityId $id, array $data): void;
    /** @return list<array<string, mixed>> */
    public function transcriptRequests(
        ?EntityId $owner,
        ?EntityId $after = null,
        int $limit = 50,
    ): array;
    /** @return array<string, mixed> */
    public function transcriptRequest(EntityId $id): array;
    public function changeTranscriptStatus(EntityId $id, string $status, int $version): void;
}
