<?php

declare(strict_types=1);

namespace Domain\Student\Service;

use DateTimeImmutable;
use DateTimeZone;
use Domain\AcademicRecord\Service\InstitutionalCreditLedger;
use Domain\Audit\Repository\AuditTrail;
use Domain\Registration\Repository\RegistrationRepository;
use Domain\Registration\Service\EnrollmentLedger;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\HistoryReadBudget;
use Domain\Shared\EventSourcing\HistoryReadLimitException;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Exception\RecordNotFoundException;
use Domain\Shared\Exception\ValidationException;
use Domain\Shared\Persistence\UnitOfWork;
use Domain\Shared\Security\StudentAccess;
use Domain\Shared\Service\Clock;
use Domain\Shared\ValueObject\EntityId;
use Domain\Student\Repository\EnrollmentLoadRepository;
use Domain\Student\Repository\TermCensusRepository;
use Domain\Student\ValueObject\EnrollmentLoadBands;

use function Codefy\Framework\Helpers\trans;

/**
 * Term census dates and census enrollment snapshots. Each term may have one census date. After the end of that day in
 * the institution's time zone, a scheduled run records every student's registered credits and load classification as
 * they were recorded at that moment: registrations and registered-credit quantities are replayed from events recorded
 * by then, and the load policy is the one published by then. So a run that happens late still answers for the census
 * moment. Rows are staged in batches and published together; a published snapshot never changes. It is a support and
 * reporting record: it writes no history event and does not affect current load, billing or eligibility.
 */
final readonly class TermCensusService
{
    public const string READ = 'sis:student:read';
    public const string EDIT = 'sis:catalog:manage';
    public const int PAGE = 25;
    public const int MAX_BATCH = 500;
    private const int MAX_REGISTRATIONS = 200;

    public function __construct(
        private TermCensusRepository $records,
        private EnrollmentLoadRepository $inventory,
        private EnrollmentLoadPolicyService $policies,
        private RegistrationRepository $registration,
        private EnrollmentLedger $enrollments,
        private InstitutionalCreditLedger $credits,
        private StudentAccess $access,
        private UnitOfWork $transactions,
        private AuditTrail $audit,
        private Clock $clock,
    ) {
    }

    /** @return array<string,mixed> */
    public function terms(string $search = '', int $offset = 0): array
    {
        $this->access->requirePermission(self::READ);
        $search = trim($search);
        if (
            !mb_check_encoding($search, 'UTF-8') || mb_strlen($search) > 22
            || preg_match('/[\x00-\x1F\x7F]/', $search)
        ) {
            throw new ValidationException([
                ['field' => 'search', 'message' => trans('Search by term code, using up to 22 characters.')],
            ]);
        }
        if ($offset < 0 || $offset > 100000) {
            throw new ValidationException([['field' => 'offset', 'message' => trans('Choose a valid page.')]]);
        }
        $rows = $this->records->terms($search, $offset, self::PAGE + 1);
        return [
            'search' => $search,
            'offset' => $offset,
            'items' => array_slice($rows, 0, self::PAGE),
            'next_offset' => count($rows) > self::PAGE ? $offset + self::PAGE : null,
        ];
    }

    /** @return array<string,mixed> */
    public function view(EntityId $term, int $offset = 0): array
    {
        $actor = $this->access->requirePermission(self::READ);
        if ($offset < 0 || $offset > 1000000) {
            throw new ValidationException([['field' => 'offset', 'message' => trans('Choose a valid page.')]]);
        }
        $period = $this->records->term($term);
        $date = $this->records->censusDate($term);
        $snapshot = $this->records->snapshot($term);
        $this->audit->record($actor, 'student.census_viewed', $term);
        $result = [
            'term' => $period,
            'census_on' => $date['census_on'] ?? null,
            'version' => $date['version'] ?? 0,
            'can_edit' => $this->canEdit(),
            'locked' => $snapshot !== null,
            'snapshot' => $snapshot === null ? null : [
                'status' => $snapshot['status'],
                'census_on' => $snapshot['census_on'],
                'census_at' => $snapshot['census_at'],
                'timezone' => $snapshot['timezone'],
                'started_at' => $snapshot['started_at'],
                'completed_at' => $snapshot['completed_at'],
                'headcount' => $snapshot['headcount'],
            ],
            'counts' => [],
            'items' => [],
            'offset' => $offset,
            'next_offset' => null,
        ];
        if (($snapshot['status'] ?? null) === 'complete') {
            $rows = $this->records->rows((string) $snapshot['id'], $offset, self::PAGE + 1);
            $result['counts'] = $this->records->counts((string) $snapshot['id']);
            $result['items'] = array_slice($rows, 0, self::PAGE);
            $result['next_offset'] = count($rows) > self::PAGE ? $offset + self::PAGE : null;
        }
        if ($this->access->requirePermission(self::READ)->value !== $actor->value) {
            throw new AccessDeniedException();
        }
        return $result;
    }

    /**
     * Set, change or clear a term's census date against the version staff reviewed. Refused once the term's census
     * snapshot has started, so a recorded census always matches its date.
     *
     * @return array{term_id:string,census_on:?string,version:int}
     */
    public function saveDate(EntityId $term, ?string $censusOn, int $version): array
    {
        $actor = $this->access->requirePermission(self::EDIT);
        if ($censusOn !== null) {
            $date = DateTimeImmutable::createFromFormat('!Y-m-d', $censusOn);
            if ($date === false || $date->format('Y-m-d') !== $censusOn) {
                throw new ValidationException([
                    ['field' => 'census_on', 'message' => trans('Enter a valid calendar date.')],
                ]);
            }
        }
        return $this->transactions->run(function () use ($term, $censusOn, $version, $actor): array {
            $this->records->lockTerm($term);
            $period = $this->records->term($term);
            $current = $this->records->censusDate($term);
            $saved = $current['census_on'] ?? null;
            $currentVersion = $current['version'] ?? 0;
            $answer = static fn(?string $on, int $v): array => ['term_id' => $term->value, 'census_on' => $on,
                'version' => $v];
            if ($version !== $currentVersion) {
                if ($saved === $censusOn) {
                    return $answer($saved, $currentVersion);
                }
                throw new ConcurrentModificationException(trans('The census date changed. Reload it.'));
            }
            if ($saved === $censusOn) {
                return $answer($saved, $currentVersion);
            }
            if ($this->records->snapshot($term) !== null) {
                throw new ValidationException([['field' => 'census_on', 'message' => trans(
                    'This term’s census enrollment has already been recorded, so its census date can no longer change.'
                )]]);
            }
            if ($censusOn !== null && ($censusOn < $period['starts_on'] || $censusOn > $period['ends_on'])) {
                throw new ValidationException([
                    ['field' => 'census_on', 'message' => trans('The census date must fall within the term.')],
                ]);
            }
            $this->records->saveCensusDate(
                $term,
                $censusOn,
                $currentVersion + 1,
                $actor->value,
                $this->clock->now()->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s'),
            );
            $this->audit->record(
                $actor,
                $censusOn === null ? 'calendar.census_date_cleared' : 'calendar.census_date_set',
                $term,
            );
            if ($this->access->requirePermission(self::EDIT)->value !== $actor->value) {
                throw new AccessDeniedException();
            }
            return $answer($censusOn, $currentVersion + 1);
        });
    }

    /**
     * Record census enrollment for terms whose census day has ended, in a bounded batch that resumes where the last run
     * stopped. Each term's batch runs in one transaction holding the term lock, so concurrent runs wait their turn.
     *
     * @return array{terms:int,examined:int,published:int}
     */
    public function run(int $limit): array
    {
        if ($limit < 1 || $limit > self::MAX_BATCH) {
            throw new \InvalidArgumentException('Choose a batch size from 1 to 500.');
        }
        $now = $this->clock->now();
        $examined = 0;
        $terms = 0;
        $published = 0;
        foreach ($this->records->dueTerms($now->format('Y-m-d'), 20) as $id) {
            if ($examined >= $limit) {
                break;
            }
            [$count, $done] = $this->transactions->run(
                fn(): array => $this->batch(new EntityId($id), $limit - $examined, $now),
            );
            $examined += $count;
            ++$terms;
            $published += $done ? 1 : 0;
        }
        return ['terms' => $terms, 'examined' => $examined, 'published' => $published];
    }

    /** @return array{0:int,1:bool} */
    private function batch(EntityId $term, int $limit, DateTimeImmutable $now): array
    {
        $this->records->lockTerm($term);
        $date = $this->records->censusDate($term)['census_on'] ?? null;
        if ($date === null) {
            return [0, false];
        }
        $snapshot = $this->records->snapshot($term);
        if ($snapshot === null) {
            $zone = $now->getTimezone();
            $moment = new DateTimeImmutable($date . ' 00:00:00', $zone)->modify('+1 day');
            if ($moment > $now) {
                return [0, false];
            }
            $this->records->startSnapshot([
                'id' => EntityId::generate()->value,
                'term_id' => $term->value,
                'census_on' => $date,
                'census_at' => $moment->format(DATE_ATOM),
                'timezone' => $zone->getName(),
                'status' => 'in_progress',
                'resume_after' => null,
                'examined' => 0,
                'headcount' => null,
                'started_at' => $now->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s'),
                'completed_at' => null,
            ]);
            $snapshot = $this->records->snapshot($term) ?? throw new CorruptHistoryException();
        }
        if ($snapshot['status'] === 'complete') {
            return [0, false];
        }
        $moment = new DateTimeImmutable((string) $snapshot['census_at']);
        $period = $this->records->term($term);
        $students = $this->records->students($term, $snapshot['resume_after'], $limit);
        foreach ($students as $id) {
            $row = $this->student(new EntityId($id), $term, $moment);
            if ($row === null) {
                continue;
            }
            $this->records->stage($row + [
                'id' => EntityId::generate()->value,
                'snapshot_id' => (string) $snapshot['id'],
                'term_id' => $term->value,
                'term_code' => $period['code'],
                'census_on' => (string) $snapshot['census_on'],
                'student_id' => $id,
            ]);
        }
        $this->records->advance(
            (string) $snapshot['id'],
            $students === [] ? $snapshot['resume_after'] : end($students),
            count($students),
        );
        if (count($students) < $limit) {
            $this->records->publish(
                (string) $snapshot['id'],
                $now->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s'),
            );
            return [count($students), true];
        }
        return [count($students), false];
    }

    /**
     * One student's load as recorded at the census moment, or null when no registration was active then.
     *
     * @return array<string,mixed>|null
     */
    private function student(EntityId $student, EntityId $term, DateTimeImmutable $moment): ?array
    {
        $this->registration->lockStudent($student);
        $program = $this->records->primaryProgram($student);
        $row = [
            'pursuit_id' => $program['pursuit_id'] ?? null,
            'program_code' => $program['program_code'] ?? null,
            'program_title' => $program['program_title'] ?? null,
            'status' => 'needs_review',
            'credits_milli' => null,
            'enrollment_count' => 0,
            'classification_code' => null,
            'classification_title' => null,
            'policy_source' => null,
        ];
        $budget = new HistoryReadBudget();
        try {
            $candidates = $this->inventory->inventory($student, $term);
            if (count($candidates) > self::MAX_REGISTRATIONS) {
                throw new HistoryReadLimitException();
            }
            $total = 0;
            $count = 0;
            $unknown = false;
            foreach ($candidates as $candidate) {
                $enrollment = new EntityId($candidate['id']);
                $at = $this->enrollments->factsRecordedBy($enrollment, $student, $moment, $budget);
                if ($at === null) {
                    continue;
                }
                if ($at['facts']['term_id'] !== $term->value) {
                    throw new CorruptHistoryException();
                }
                if (!in_array($at['facts']['status'], ['A', 'N'], true)) {
                    continue;
                }
                ++$count;
                $credit = $this->credits->registeredCreditsRecordedBy(
                    $enrollment,
                    $student,
                    new EntityId($at['facts']['section_id']),
                    $moment,
                    $budget,
                );
                if (
                    $at['earlier_history_unknown'] || $credit['earlier_history_unknown']
                    || $credit['credits_milli'] === null
                ) {
                    $unknown = true;
                    continue;
                }
                if ($total > PHP_INT_MAX - $credit['credits_milli']) {
                    throw new CorruptHistoryException();
                }
                $total += $credit['credits_milli'];
            }
            if ($count === 0) {
                return null;
            }
            $row['enrollment_count'] = $count;
            if ($unknown) {
                return $row;
            }
            $policy = $this->policies->resolvePublishedBy(
                $program === null ? null : new EntityId($program['program_id']),
                $moment,
                $budget,
            );
            $band = $policy['definition'] === null ? null : new EnrollmentLoadBands($policy['definition'])
                ->classify($total);
            return [
                'status' => 'counted',
                'credits_milli' => $total,
                'classification_code' => $band['code'] ?? null,
                'classification_title' => $band['label'] ?? null,
                'policy_source' => $policy['source'],
            ] + $row;
        } catch (HistoryReadLimitException | CorruptHistoryException | RecordNotFoundException) {
            return $row;
        }
    }

    private function canEdit(): bool
    {
        try {
            $this->access->requirePermission(self::EDIT);
            return true;
        } catch (AccessDeniedException) {
            return false;
        }
    }
}
