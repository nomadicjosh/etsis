<?php

declare(strict_types=1);

namespace Tests\Integration;

use DateTimeImmutable;
use Domain\AcademicRecord\Event\FinalGradeWasDecided;
use Domain\AcademicRecord\ValueObject\AcademicCreditId;
use Domain\Audit\Repository\AuditTrail;
use Domain\Gradebook\Assignment;
use Domain\Gradebook\Service\ClosedAttemptMarks;
use Domain\Shared\Exception\RecordNotFoundException;
use Infrastructure\Persistence\Repository\SqlGradebookRepository;
use Domain\Gradebook\ValueObject\CourseworkGradeEvidence;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Exception\ValidationException;
use Domain\Shared\ValueObject\EntityId;
use EventStoreFixture;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use SisFixture;

final class CourseworkGradeTest extends TestCase
{
    private function regularBonusFixture(): array
    {
        $fixture = [$f, $book, $student, $section, $a] = $this->fixture();
        $bonus = new Assignment(
            EntityId::generate(),
            $section->id,
            'Fictional regular bonus quiz',
            1000,
            $a->dueOn,
            1000
        );
        $book->addAssignment($bonus);
        $book->score($bonus->id, $student->id, 2000, 0);
        $categories = [['title' => 'Fictional regular work', 'weight_hundredths' => 10000,
            'assignments' => [$a->id->value, $bonus->id->value], 'regular_bonus_cap_hundredths' => 0]];
        $book->saveCalculation(
            $section->id,
            'category',
            [],
            $book->calculationSetup($section->id)['revision'],
            $categories
        );
        return $fixture;
    }

    public function testRegularBonusLimitRemainsInAcceptedEvidenceAfterLaterWorkingAndOwnerFeedbackChanges(): void
    {
        $fixture = [$f, $book, $student, $section] = $this->regularBonusFixture();
        $finance = $f->financialEvents();
        $scores = $f->sql->rows('sis_scores');
        $review = $this->review($fixture);
        self::assertSame('B', $review['grade']['code']);
        self::assertSame(1, $review['coursework_summary']['category_rules']['regular_bonus_limit_categories']);
        $receipt = $book->commitFinalGrade($student->id, $section->id, $review['review_token']);
        $credit = new EntityId($f->sql->rows('sis_academic_credits')[0]['id']);
        $facts = $this->evidence($f, $credit)->facts;
        self::assertSame('1020/11', $facts['exact_percent']);
        self::assertSame(0, $facts['categories'][0]['regular_bonus_cap_hundredths']);
        $this->evidence($f, $credit)->verifyCalculation();
        $setup = $book->calculationSetup($section->id);
        $categories = $setup['categories'];
        $categories[0]['regular_bonus_cap_hundredths'] = 500;
        $book->saveCalculation($section->id, 'category', [], $setup['revision'], $categories);
        self::assertSame(9773, $book->summary($student->id, $section->id)['percent_hundredths']);
        self::assertSame('B', $book->gradeChoices($student->id, $section->id)['current_grade_code']);
        $f->clock->time = $f->clock->time->modify('+1 day');
        self::assertSame($receipt, $book->commitFinalGrade($student->id, $section->id, $review['review_token']));
        self::assertSame($facts, $this->evidence($f, $credit)->facts);
        $this->evidence($f, $credit)->verifyCalculation();
        self::assertSame($finance, $f->financialEvents());
        self::assertSame($scores, $f->sql->rows('sis_scores'));
        $history = $book->gradeHistory(
            $student->id,
            $section->id,
            $f->registration->enrollment($student->id, $section->id)->id,
        )['items'];
        $decisions = array_values(array_filter(
            $history,
            static fn(array $row): bool => $row['action'] === 'grade_decided'
        ));
        self::assertSame(1, $decisions[0]['coursework_summary']['category_rules']['regular_bonus_limit_categories']);
        self::assertArrayNotHasKey('scores', $decisions[0]['coursework_summary']);
        $f->access->staff = false;
        $f->access->grants = [];
        $f->access->actor = $f->admissions->person($student->personId)->ownerUserId;
        $feedback = $book->summary($student->id, $section->id);
        self::assertSame(500, $feedback['categories'][0]['regular_bonus_applied_percent_hundredths']);
        self::assertSame(909, $feedback['categories'][0]['regular_bonus_raw_percent_hundredths']);
        $f->access->actor = $f->user();
        $this->expectException(AccessDeniedException::class);
        $book->summary($student->id, $section->id);
    }

    public function testChangedRegularBonusLimitRequiresFreshReviewEvenForAnUnchangedSuggestedGrade(): void
    {
        $fixture = [$f, $book, $student, $section] = $this->regularBonusFixture();
        $review = $this->review($fixture);
        $setup = $book->calculationSetup($section->id);
        $categories = $setup['categories'];
        $categories[0]['regular_bonus_cap_hundredths'] = 1;
        $book->saveCalculation($section->id, 'category', [], $setup['revision'], $categories);
        self::assertSame('B', $book->gradeChoices($student->id, $section->id)['coursework']['grade_code']);
        $before = EventStoreFixture::historyDigest($f->sql);
        try {
            $book->commitFinalGrade($student->id, $section->id, $review['review_token']);
            self::fail('A changed regular bonus rule reused an unaccepted review.');
        } catch (ConcurrentModificationException) {
            self::assertSame($before, EventStoreFixture::historyDigest($f->sql));
        }
    }

    public function testRegularBonusRuleDriftDuringFinalAuditRollsBackTheWholeGradeDecision(): void
    {
        $fixture = [$f, $book, $student, $section] = $this->regularBonusFixture();
        $review = $this->review($fixture);
        $tables = ['sis_academic_credits', 'sis_history_events', 'sis_history_streams', 'sis_history_operations',
            'sis_gradebook_calculations', 'sis_scores'];
        $before = array_map($f->sql->rows(...), $tables);
        $audit = $this->createStub(AuditTrail::class);
        $audit->method('record')->willReturnCallback(function () use ($f, $section): void {
            $settings = $f->sql->one('sis_gradebook_calculations', ['id' => $section->id->value]);
            $categories = json_decode($settings['categories'], true);
            $categories[0]['regular_bonus_cap_hundredths'] = 1;
            $f->sql->update(
                'sis_gradebook_calculations',
                ['categories' => json_encode($categories)],
                ['id' => $section->id->value]
            );
        });
        try {
            $f->academicCredits($audit)->commit($student->id, $section->id, $review['review_token']);
            self::fail('A regular bonus rule changed during the required audit.');
        } catch (ConcurrentModificationException) {
            self::assertSame($before, array_map($f->sql->rows(...), $tables));
        }
    }

    private function categoryFixture(): array
    {
        $fixture = [$f, $book, $student, $section, $a] = $this->fixture();
        $b = new Assignment(EntityId::generate(), $section->id, 'Fictional second exam', 10000, $a->dueOn);
        $bonus = new Assignment(EntityId::generate(), $section->id, 'Fictional bonus', 0, $a->dueOn, 10000);
        $book->addAssignment($b);
        $book->addAssignment($bonus);
        $book->score($b->id, $student->id, 10000, 0);
        $book->score($bonus->id, $student->id, 10000, 0);
        $categories = [['title' => 'Fictional exams', 'weight_hundredths' => 10000,
            'assignments' => [$a->id->value, $b->id->value, $bonus->id->value], 'drop_lowest' => 1,
            'protected_assignments' => [$a->id->value], 'cap_at_hundred' => true]];
        $book->saveCalculation(
            $section->id,
            'category',
            [],
            $book->calculationSetup($section->id)['revision'],
            $categories
        );
        return $fixture;
    }

    public function testAcceptedCategoryRulesAreRetainedAndRecalculateAfterLaterWorkingChanges(): void
    {
        $fixture = [$f, $book, $student, $section] = $this->categoryFixture();
        $finance = $f->financialEvents();
        $review = $this->review($fixture);
        self::assertSame('A', $review['grade']['code']);
        self::assertSame(
            ['capped_categories' => 1, 'protected_assignments' => 1],
            $review['coursework_summary']['category_rules']
        );
        $receipt = $book->commitFinalGrade($student->id, $section->id, $review['review_token']);
        $credit = new EntityId($f->sql->rows('sis_academic_credits')[0]['id']);
        $evidence = $this->evidence($f, $credit);
        $facts = $evidence->facts;
        $evidence->verifyCalculation();
        self::assertSame('100', $facts['exact_percent']);
        self::assertTrue($facts['categories'][0]['cap_at_hundred']);
        self::assertCount(1, $facts['categories'][0]['protected_assignments']);
        $book->saveCalculation($section->id, 'points', [], $book->calculationSetup($section->id)['revision']);
        $f->clock->time = $f->clock->time->modify('+1 day');
        self::assertSame($receipt, $book->commitFinalGrade($student->id, $section->id, $review['review_token']));
        self::assertSame($facts, $this->evidence($f, $credit)->facts);
        $this->evidence($f, $credit)->verifyCalculation();
        self::assertSame($finance, $f->financialEvents());
        $history = $book->gradeHistory(
            $student->id,
            $section->id,
            $f->registration->enrollment($student->id, $section->id)->id,
        );
        $decisions = array_values(array_filter($history['items'], static fn(array $r): bool =>
            $r['action'] === 'grade_decided'));
        self::assertSame(
            $review['coursework_summary']['category_rules'],
            $decisions[0]['coursework_summary']['category_rules']
        );
    }

    public function testChangingProtectionRequiresFreshReviewEvenWhenTheSuggestedLetterStaysTheSame(): void
    {
        $fixture = [$f, $book, $student, $section] = $this->categoryFixture();
        $review = $this->review($fixture);
        $setup = $book->calculationSetup($section->id);
        $categories = $setup['categories'];
        unset($categories[0]['protected_assignments']);
        $book->saveCalculation($section->id, 'category', [], $setup['revision'], $categories);
        self::assertSame('A', $book->gradeChoices($student->id, $section->id)['coursework']['grade_code']);
        $before = EventStoreFixture::historyDigest($f->sql);
        try {
            $book->commitFinalGrade($student->id, $section->id, $review['review_token']);
            self::fail('An old category-policy review was accepted.');
        } catch (ConcurrentModificationException) {
            self::assertSame($before, EventStoreFixture::historyDigest($f->sql));
        }
    }

    public function testRemovingCategoryCapInvalidatesTheOldReviewAndDoesNotPostTheUncappedResult(): void
    {
        $fixture = [$f, $book, $student, $section] = $this->categoryFixture();
        $review = $this->review($fixture);
        $setup = $book->calculationSetup($section->id);
        $categories = $setup['categories'];
        unset($categories[0]['cap_at_hundred']);
        $book->saveCalculation($section->id, 'category', [], $setup['revision'], $categories);
        self::assertFalse($book->gradeChoices($student->id, $section->id)['coursework']['available']);
        $before = EventStoreFixture::historyDigest($f->sql);
        try {
            $book->commitFinalGrade($student->id, $section->id, $review['review_token']);
            self::fail('An earlier capped result was accepted after the cap was removed.');
        } catch (ConcurrentModificationException) {
            self::assertSame($before, EventStoreFixture::historyDigest($f->sql));
        }
    }

    public function testCategoryRuleDriftDuringRequiredGradeAuditRollsBackTheWholeDecision(): void
    {
        $fixture = [$f, $book, $student, $section] = $this->categoryFixture();
        $review = $this->review($fixture);
        $tables = ['sis_academic_credits', 'sis_history_events', 'sis_history_operations',
            'sis_gradebook_calculations'];
        $before = array_map($f->sql->rows(...), $tables);
        $audit = $this->createStub(AuditTrail::class);
        $audit->method('record')->willReturnCallback(function () use ($f, $book, $section): void {
            $categories = $book->calculationSetup($section->id)['categories'];
            unset($categories[0]['protected_assignments']);
            $f->sql->update(
                'sis_gradebook_calculations',
                ['categories' => json_encode($categories, JSON_THROW_ON_ERROR)],
                ['id' => $section->id->value]
            );
        });
        try {
            $f->academicCredits($audit)->commit($student->id, $section->id, $review['review_token']);
            self::fail('Category changes during required audit escaped final validation.');
        } catch (ConcurrentModificationException) {
            self::assertSame($before, array_map($f->sql->rows(...), $tables));
        }
    }

    public function testAcceptedBonusLimitsRetainExplicitZeroAfterLaterSetupAndOwnerFeedbackChanges(): void
    {
        $fixture = [$f, $book, $student, $section] = $this->categoryFixture();
        $setup = $book->calculationSetup($section->id);
        $categories = $setup['categories'];
        $categories[0]['bonus_only_cap_hundredths'] = 0;
        $book->saveCalculation($section->id, 'category', [], $setup['revision'], $categories);
        $finance = $f->financialEvents();
        $review = $this->review($fixture);
        self::assertSame('B', $review['grade']['code']);
        self::assertSame(1, $review['coursework_summary']['category_rules']['bonus_limit_categories']);
        $receipt = $book->commitFinalGrade($student->id, $section->id, $review['review_token']);
        $credit = new EntityId($f->sql->rows('sis_academic_credits')[0]['id']);
        $evidence = $this->evidence($f, $credit);
        $facts = $evidence->facts;
        self::assertSame(0, $facts['categories'][0]['bonus_only_cap_hundredths']);
        self::assertSame('92', $facts['exact_percent']);
        $evidence->verifyCalculation();
        $categories[0]['bonus_only_cap_hundredths'] = 500;
        $book->saveCalculation(
            $section->id,
            'category',
            [],
            $book->calculationSetup($section->id)['revision'],
            $categories,
        );
        self::assertSame('B', $book->gradeChoices($student->id, $section->id)['current_grade_code']);
        self::assertSame(9700, $book->summary($student->id, $section->id)['percent_hundredths']);
        $f->clock->time = $f->clock->time->modify('+1 day');
        self::assertSame($receipt, $book->commitFinalGrade($student->id, $section->id, $review['review_token']));
        self::assertSame($facts, $this->evidence($f, $credit)->facts);
        $this->evidence($f, $credit)->verifyCalculation();
        self::assertSame($finance, $f->financialEvents());
        $decisions = array_values(array_filter(
            $book->gradeHistory(
                $student->id,
                $section->id,
                $f->registration->enrollment($student->id, $section->id)->id,
            )['items'],
            static fn(array $row): bool => $row['action'] === 'grade_decided'
        ));
        self::assertSame(1, $decisions[0]['coursework_summary']['category_rules']['bonus_limit_categories']);
        $f->access->staff = false;
        $f->access->grants = [];
        $f->access->actor = $f->admissions->person($student->personId)->ownerUserId;
        $feedback = $book->summary($student->id, $section->id);
        self::assertSame(9700, $feedback['percent_hundredths']);
        self::assertSame(500, $feedback['categories'][0]['bonus_only_applied_percent_hundredths']);
        $f->access->actor = $f->user();
        $this->expectException(AccessDeniedException::class);
        $book->summary($student->id, $section->id);
    }

    public function testChangingOnlyTheBonusLimitInvalidatesAnUnacceptedReviewEvenForTheSameLetter(): void
    {
        $fixture = [$f, $book, $student, $section] = $this->categoryFixture();
        $setup = $book->calculationSetup($section->id);
        $categories = $setup['categories'];
        $categories[0]['bonus_only_cap_hundredths'] = 500;
        $book->saveCalculation($section->id, 'category', [], $setup['revision'], $categories);
        $review = $this->review($fixture);
        self::assertSame('A', $review['grade']['code']);
        $categories[0]['bonus_only_cap_hundredths'] = 600;
        $book->saveCalculation(
            $section->id,
            'category',
            [],
            $book->calculationSetup($section->id)['revision'],
            $categories,
        );
        self::assertSame('A', $book->gradeChoices($student->id, $section->id)['coursework']['grade_code']);
        $before = EventStoreFixture::historyDigest($f->sql);
        try {
            $book->commitFinalGrade($student->id, $section->id, $review['review_token']);
            self::fail('The same letter concealed a changed bonus policy.');
        } catch (ConcurrentModificationException) {
            self::assertSame($before, EventStoreFixture::historyDigest($f->sql));
        }
    }

    public function testBonusLimitDriftDuringTheRequiredAuditRollsBackTheEntireGradeDecision(): void
    {
        $fixture = [$f, $book, $student, $section] = $this->categoryFixture();
        $setup = $book->calculationSetup($section->id);
        $categories = $setup['categories'];
        $categories[0]['bonus_only_cap_hundredths'] = 500;
        $book->saveCalculation($section->id, 'category', [], $setup['revision'], $categories);
        $review = $this->review($fixture);
        $tables = [
            'sis_academic_credits', 'sis_history_events', 'sis_history_operations', 'sis_gradebook_calculations',
        ];
        $before = array_map($f->sql->rows(...), $tables);
        $audit = $this->createStub(AuditTrail::class);
        $audit->method('record')->willReturnCallback(function () use ($f, $section, $categories): void {
            $categories[0]['bonus_only_cap_hundredths'] = 600;
            $f->sql->update(
                'sis_gradebook_calculations',
                ['categories' => json_encode($categories, JSON_THROW_ON_ERROR)],
                ['id' => $section->id->value]
            );
        });
        try {
            $f->academicCredits($audit)->commit($student->id, $section->id, $review['review_token']);
            self::fail('A bonus limit changed during final audit.');
        } catch (ConcurrentModificationException) {
            self::assertSame($before, array_map($f->sql->rows(...), $tables));
        }
    }

    private function scale(): array
    {
        return [
            [
                "code" => "A",
                "min_score_milli" => 93000,
                "max_score_milli" => 100000,
                "points_milli" => 4000,
                "passes" => true,
                "counts_gpa" => true,
            ],
            [
                "code" => "B",
                "min_score_milli" => 80000,
                "max_score_milli" => 92999,
                "points_milli" => 3000,
                "passes" => true,
                "counts_gpa" => true,
            ],
            [
                "code" => "F",
                "min_score_milli" => 0,
                "max_score_milli" => 79999,
                "points_milli" => 0,
                "passes" => false,
                "counts_gpa" => true,
            ],
        ];
    }

    private function fixture(): array
    {
        require_once dirname(__DIR__) . "/Support/SisFixture.php";
        $f = new SisFixture();
        $f->gradeScale($this->scale());
        $student = $f->student($f->user());
        $section = $f->section(faculty: $f->access->actor);
        $f->service->register($student->id, $section->id, true);
        $book = $f->gradebook();
        $a = new Assignment(
            EntityId::generate(),
            $section->id,
            "Fictional exam",
            10000,
            new DateTimeImmutable("2026-09-01"),
        );
        $book->addAssignment($a);
        $book->score($a->id, $student->id, 9200, 0);
        return [$f, $book, $student, $section, $a];
    }

    private function archive(SisFixture $f, ?AuditTrail $audit = null): ClosedAttemptMarks
    {
        $history = new \Infrastructure\EventSourcing\SqlHistoricalEventStore(
            $f->sql,
            $f->transactions,
            $f->clock,
            new \Infrastructure\EventSourcing\ProtectedEventCodec(
                \EventStoreFixture::config($f->connection->queryBuilder())
            ),
            new \Infrastructure\EventSourcing\HistoricalSchemaRegistry(),
        );
        return new ClosedAttemptMarks(
            new SqlGradebookRepository($f->sql),
            $f->registration,
            $f->enrollmentLedger(),
            $f->academicCredits(),
            $f->access,
            $f->transactions,
            $audit ?? $f->audit,
            $history,
            $history,
            $f->clock,
        );
    }

    public function testComparingTwoVerifiedRemovalsKeepsBothSeparateFromTheCurrentAttempt(): void
    {
        [$f, $book, $student, $section, $assignment] = $this->fixture();
        $archive = $this->archive($f);
        $first = $f->registration->enrollment($student->id, $section->id)->id;
        $f->drops->drop($student->id, $section->id);
        $f->service->register($student->id, $section->id, true);
        $second = $f->registration->enrollment($student->id, $section->id)->id;
        $book->score($assignment->id, $student->id, 0, 0);
        $f->drops->drop($student->id, $section->id);
        $f->service->register($student->id, $section->id, true);
        $current = $f->registration->enrollment($student->id, $section->id)->id;
        $f->sql->execute('CREATE TABLE sis_scores_unassigned AS SELECT id, assignment_id, student_id, '
            . 'earned_hundredths, version, excused FROM sis_scores WHERE 1=0');
        $mark = EntityId::generate();
        $f->sql->insert('sis_scores_unassigned', [
            'id' => $mark->value, 'assignment_id' => $assignment->id->value, 'student_id' => $student->id->value,
            'earned_hundredths' => 8400, 'version' => 1, 'excused' => 0,
        ]);
        $another = $f->student($f->user());
        $f->service->register($another->id, $section->id, true);
        $foreign = $f->registration->enrollment($another->id, $section->id)->id;
        $f->drops->drop($another->id, $section->id);
        $before = $f->sql->rows('sis_scores');
        $events = $f->sql->rows('sis_history_events');
        $compare = fn(EntityId $other, ?EntityId $active = null): array => $archive->compare(
            $student->id,
            $section->id,
            $first,
            'unassigned_scores',
            $mark,
            1,
            $active,
            $other,
        );
        $result = $compare($second, $current);
        self::assertSame(8400, $result['unassigned']['earned_hundredths']);
        self::assertSame(9200, $result['removed']['earned_hundredths']);
        self::assertSame($first->value, $result['removed']['enrollment_id']);
        self::assertSame($second->value, $result['other_removed_enrollment_id']);
        self::assertSame($second->value, $result['other_removed']['enrollment_id']);
        self::assertSame(0, $result['other_removed']['earned_hundredths']);
        self::assertSame($current->value, $result['current_enrollment_id']);
        self::assertNull($result['current']);
        self::assertSame($result['other_removed'], $compare($second)['other_removed']);
        self::assertCount(2, $f->sql->rows('sis_audit', ['action' => 'gradebook.removed_mark_compared']));
        $retained = $archive->compare(
            $student->id,
            $section->id,
            $first,
            'scores',
            new EntityId($result['removed']['id']),
            $result['removed']['version'],
            $current,
            $second,
        );
        self::assertSame('scores', $retained['kind']);
        self::assertNull($retained['unassigned']);
        self::assertSame($result['removed'], $retained['removed']);
        self::assertSame($result['other_removed'], $retained['other_removed']);
        self::assertNull($retained['current']);
        self::assertCount(1, $f->sql->rows('sis_audit', ['action' => 'gradebook.removed_scores_compared']));
        $afterValidReads = $f->sql->rows('sis_audit');
        $invalidAttempts = [
            [$first, null], [$current, $current], [$current, null], [EntityId::generate(), null],
        ];
        foreach ($invalidAttempts as $invalid) {
            try {
                $compare(...$invalid);
                self::fail('A repeated or unverified removal reached the comparison.');
            } catch (ConcurrentModificationException | RecordNotFoundException) {
                self::assertSame($before, $f->sql->rows('sis_scores'));
            }
        }
        try {
            $compare($foreign);
            self::fail('Another student’s removal was included.');
        } catch (AccessDeniedException) {
            self::assertSame($afterValidReads, $f->sql->rows('sis_audit'));
        }
        $audit = $this->createMock(AuditTrail::class);
        $audit->expects(self::exactly(2))->method('record')->willReturnCallback(
            static function (EntityId $actor, string $action, EntityId $subject) use ($f, $second): void {
                $f->audit->record($actor, $action, $subject);
                if ($subject->value === $second->value) {
                    throw new \RuntimeException('Second audit failed.');
                }
            },
        );
        $auditBefore = $f->sql->rows('sis_audit');
        try {
            $this->archive($f, $audit)->compare(
                $student->id,
                $section->id,
                $first,
                'unassigned_scores',
                $mark,
                1,
                otherRemoved: $second,
            );
            self::fail('Both audit records must be saved before returning a comparison.');
        } catch (\RuntimeException $failure) {
            self::assertSame('Second audit failed.', $failure->getMessage());
            self::assertSame($auditBefore, $f->sql->rows('sis_audit'));
        }
        self::assertSame($events, $f->sql->rows('sis_history_events'));
        self::assertSame([$mark->value], array_column($f->sql->rows('sis_scores_unassigned'), 'id'));
    }

    public function testUnassignedRowsRemainSeparateEvenWithMatchingWorkingMarksAndLaterEnrollment(): void
    {
        [$f, $book, $student, $section, $assignment] = $this->fixture();
        $archive = $this->archive($f);
        $id = $f->registration->enrollment($student->id, $section->id)->id;
        $f->drops->drop($student->id, $section->id);
        $f->service->register($student->id, $section->id, true);
        $book->score($assignment->id, $student->id, 7500, 0);
        $review = fn(string $kind, ?EntityId $after = null) =>
            $archive->page($student->id, $section->id, $id, 'unassigned_' . $kind, $after);
        self::assertSame([], $review('scores')['items']);
        $f->sql->execute('CREATE TABLE sis_scores_unassigned AS SELECT id, assignment_id, student_id, '
            . 'earned_hundredths, version, excused FROM sis_scores WHERE 1=0');
        $f->sql->execute('CREATE TABLE sis_attendance_unassigned AS SELECT id, section_id, student_id, '
            . 'held_on, status, version FROM sis_attendance WHERE 1=0');
        $score = [
            'id' => EntityId::generate()->value, 'assignment_id' => $assignment->id->value,
            'student_id' => $student->id->value, 'earned_hundredths' => 0, 'version' => 2, 'excused' => 1,
        ];
        $f->sql->insert('sis_scores_unassigned', $score);
        $foreign = EntityId::generate();
        $f->sql->insert('sis_scores_unassigned', [
            'id' => $foreign->value, 'student_id' => EntityId::generate()->value,
        ] + $score);
        $f->sql->insert('sis_scores_unassigned', [
            'id' => EntityId::generate()->value, 'assignment_id' => EntityId::generate()->value,
        ] + $score);
        for ($i = 1; $i <= 27; ++$i) {
            $f->sql->insert('sis_attendance_unassigned', [
                'id' => EntityId::generate()->value,
                'section_id' => $i === 27 ? EntityId::generate()->value : $section->id->value,
                'student_id' => $student->id->value, 'held_on' => sprintf('2026-09-%02d', $i),
                'status' => 'late', 'version' => 2,
            ]);
        }
        $before = $f->sql->rows('sis_scores');
        $events = $f->sql->rows('sis_history_events');
        $result = $review('scores');
        self::assertNull($result['enrollment_id']);
        self::assertSame($id->value, $result['review_enrollment_id']);
        self::assertSame([$score['id']], array_column($result['items'], 'id'));
        self::assertSame(0, $result['items'][0]['earned_hundredths']);
        self::assertTrue($result['items'][0]['excused']);
        $first = $review('attendance');
        self::assertCount(25, $first['items']);
        $last = $review('attendance', new EntityId($first['next_after']));
        self::assertNull($first['after']);
        self::assertSame($first['next_after'], $last['after']);
        self::assertCount(1, $last['items']);
        self::assertNull($last['next_after']);
        $retained = $archive->page($student->id, $section->id, $id, 'scores');
        self::assertSame(9200, $retained['items'][0]['earned_hundredths']);
        $lookup = fn(string $kind, string $mark): array =>
            $archive->page($student->id, $section->id, $id, $kind, mark: new EntityId($mark));
        $reference = $retained['items'][0]['id'];
        self::assertSame($retained['items'], $lookup('scores', $reference)['items']);
        self::assertSame([], $lookup('unassigned_scores', $reference)['items']);
        self::assertSame([], $lookup('scores', $score['id'])['items']);
        self::assertSame([], $lookup('unassigned_scores', $foreign->value)['items']);
        self::assertSame($result['items'], $lookup('unassigned_scores', $score['id'])['items']);
        $selected = $lookup('unassigned_attendance', $last['items'][0]['id']);
        self::assertSame($last['items'], $selected['items']);
        self::assertSame($last['items'][0]['id'], $selected['mark_id']);
        self::assertNull($selected['enrollment_id']);
        self::assertNull($selected['next_after']);
        $compare = fn(string $kind, string $mark, ?EntityId $active = null, int $version = 2): array =>
            $archive->compare($student->id, $section->id, $id, $kind, new EntityId($mark), $version, $active);
        $current = $f->registration->enrollment($student->id, $section->id)->id;
        $pair = $compare('unassigned_scores', $score['id']);
        self::assertSame($result['items'][0], $pair['unassigned']);
        $operation = new EntityId($pair['attribution_operation_id']);
        $attribute = fn(EntityId $reference, bool $verified, string $hash): array => $archive->attribute(
            $student->id,
            $section->id,
            $id,
            'unassigned_scores',
            new EntityId($score['id']),
            2,
            $reference,
            $hash,
            'Fictional registrar register 42',
            'Fictional register verifies the exact removed enrollment.',
            $verified
        );
        foreach ([[false, $pair['source_hash']], [true, str_repeat('0', 64)]] as [$verified, $hash]) {
            try {
                $attribute($operation, $verified, $hash);
                self::fail('Unverified attribution was accepted.');
            } catch (\Domain\Shared\Exception\ValidationException | ConcurrentModificationException) {
                self::assertNull($compare('unassigned_scores', $score['id'])['attribution']);
            }
        }
        $source = $f->sql->rows('sis_scores_unassigned');
        $working = $f->sql->rows('sis_scores');
        $attributed = fn(EntityId $reference): array => $archive->attributed(
            $student->id,
            $section->id,
            $id,
            'unassigned_scores',
            new EntityId($score['id']),
            2,
            $reference,
            $pair['source_hash'],
            'Fictional registrar register 42',
            'Fictional register verifies the exact removed enrollment.',
            true,
        );
        $unchanged = fn(): array => array_map(
            static fn(string $table): array => $f->sql->rows($table),
            ['sis_history_events', 'sis_history_operations', 'sis_audit', 'sis_scores', 'sis_scores_unassigned'],
        );
        $quiet = $unchanged();
        try {
            $attributed($operation);
            self::fail('An attribution that was never recorded was read back.');
        } catch (RecordNotFoundException) {
            self::assertSame($quiet, $unchanged());
        }
        $attribution = $attribute($operation, true, $pair['source_hash']);
        self::assertSame($id->value, $attribution['enrollment_id']);
        $recorded = $unchanged();
        self::assertSame($attribution, $attributed($operation));
        self::assertSame($recorded, $unchanged());
        $owner = [$f->access->actor, $f->access->staff, $f->access->grants];
        $f->access->actor = $f->user();
        try {
            $attributed($operation);
            self::fail('Another staff member read the attribution confirmation.');
        } catch (ConcurrentModificationException) {
            self::assertSame($recorded, $unchanged());
        }
        [$f->access->actor, $f->access->staff, $f->access->grants] = $owner;
        self::assertSame($attribution, $attribute($operation, true, $pair['source_hash']));
        self::assertSame($id->value, $compare('unassigned_scores', $score['id'])['attribution']['enrollment_id']);
        self::assertSame($source, $f->sql->rows('sis_scores_unassigned'));
        self::assertSame($working, $f->sql->rows('sis_scores'));
        $recordedEvents = $f->sql->rows('sis_history_events');
        self::assertCount(count($events) + 1, $recordedEvents);
        $events = $recordedEvents;
        try {
            $attribute(EntityId::generate(), true, $pair['source_hash']);
            self::fail('A second operation attributed the same mark.');
        } catch (ConcurrentModificationException) {
            self::assertSame($id->value, $compare('unassigned_scores', $score['id'])['attribution']['enrollment_id']);
        }
        self::assertSame(['enrollment_id' => $id->value] + $retained['items'][0], $pair['removed']);
        self::assertNull($pair['other_removed']);
        self::assertNull($pair['other_removed_enrollment_id']);
        self::assertNull($pair['current']);
        self::assertNull($pair['current_enrollment_id']);
        $previous = $compare('unassigned_scores', $score['id']);
        $voidOperation = EntityId::generate();
        $void = fn(EntityId $target): array => $archive->attribute(
            $student->id,
            $section->id,
            $id,
            'unassigned_scores',
            new EntityId($score['id']),
            2,
            $voidOperation,
            $pair['source_hash'],
            'Fictional register correction 43',
            'The fictional registrar confirmed the evidence was superseded.',
            true,
            $previous['attribution_version'],
            $target,
        );
        try {
            $void(EntityId::generate());
            self::fail('A void used a different attribution reference.');
        } catch (ConcurrentModificationException) {
            self::assertNotNull($compare('unassigned_scores', $score['id'])['attribution']);
        }
        $voidReceipt = $void($operation);
        self::assertSame('voided', $voidReceipt['status']);
        self::assertSame($voidReceipt, $void($operation));
        self::assertSame(
            array_replace($attribution, ['current_version' => $voidReceipt['version']]),
            $attribute($operation, true, $pair['source_hash'])
        );
        self::assertNull($compare('unassigned_scores', $score['id'])['attribution']);
        $afterVoid = $f->sql->rows('sis_history_events');
        self::assertCount(count($events) + 1, $afterVoid);
        $events = $afterVoid;
        $all = $compare('unassigned_scores', $score['id'], $current);
        self::assertSame($current->value, $all['current_enrollment_id']);
        self::assertSame(7500, $all['current']['earned_hundredths']);
        self::assertSame($assignment->id->value, $all['current']['assignment_id']);
        $newTarget = $archive->compare(
            $student->id,
            $section->id,
            $current,
            'unassigned_scores',
            new EntityId($score['id']),
            2
        );
        $corrected = $archive->attribute(
            $student->id,
            $section->id,
            $current,
            'unassigned_scores',
            new EntityId($score['id']),
            2,
            new EntityId($newTarget['attribution_operation_id']),
            $newTarget['source_hash'],
            'Fictional register with verified enrollment 44',
            'The corrected register identifies the second enrollment.',
            true,
            $newTarget['attribution_version']
        );
        self::assertSame($current->value, $corrected['enrollment_id']);
        self::assertSame(3, $corrected['version']);
        self::assertSame($current->value, $compare('unassigned_scores', $score['id'])['attribution']['enrollment_id']);
        self::assertSame(array_replace($attribution, ['current_version' => 3]), $attribute(
            $operation,
            true,
            $pair['source_hash']
        ));
        self::assertSame(array_replace($voidReceipt, ['current_version' => 3]), $void($operation));
        self::assertSame($source, $f->sql->rows('sis_scores_unassigned'));
        self::assertSame($working, $f->sql->rows('sis_scores'));
        $afterCorrection = $f->sql->rows('sis_history_events');
        self::assertCount(count($events) + 1, $afterCorrection);
        $events = $afterCorrection;
        $attendance = $compare('unassigned_attendance', $selected['mark_id'], $current);
        self::assertSame($selected['items'][0], $attendance['unassigned']);
        $attendanceBefore = $f->sql->rows('sis_attendance');
        $attendanceMark = new EntityId($selected['mark_id']);
        $activeArchive = $archive->compare(
            $student->id,
            $section->id,
            $current,
            'unassigned_attendance',
            $attendanceMark,
            $selected['items'][0]['version']
        );
        $attendanceReceipt = $archive->attribute(
            $student->id,
            $section->id,
            $current,
            'unassigned_attendance',
            $attendanceMark,
            $selected['items'][0]['version'],
            new EntityId($activeArchive['attribution_operation_id']),
            $activeArchive['source_hash'],
            'Fictional attendance register 24',
            'The fictional attendance register names this enrollment.',
            true
        );
        self::assertSame($current->value, $attendanceReceipt['enrollment_id']);
        self::assertSame($attendanceBefore, $f->sql->rows('sis_attendance'));
        $expectedEvents = $f->sql->rows('sis_history_events');
        self::assertCount(count($events) + 1, $expectedEvents);
        $events = $expectedEvents;
        self::assertNull($attendance['removed']);
        self::assertNull($attendance['current']);
        $invalid = [
            [$score['id'], $id, 2],
            [$score['id'], $current, 1],
            [$score['id'], $foreign, 2],
            [$foreign->value, $current, 2],
        ];
        foreach ($invalid as [$markId, $attempt, $version]) {
            try {
                $compare('unassigned_scores', $markId, $attempt, $version);
                self::fail('An unverified mark or enrollment reached comparison.');
            } catch (ConcurrentModificationException) {
                self::assertSame($before, $f->sql->rows('sis_scores'));
            }
        }
        try {
            $archive->page($student->id, $section->id, $id, 'scores', $foreign, new EntityId($reference));
            self::fail('Lookup and paging cannot be combined.');
        } catch (RecordNotFoundException) {
            self::assertSame($events, $f->sql->rows('sis_history_events'));
        }
        try {
            $review('scores', $foreign);
            self::fail('A cursor for a different student was accepted.');
        } catch (RecordNotFoundException) {
            self::assertSame($before, $f->sql->rows('sis_scores'));
            self::assertSame($events, $f->sql->rows('sis_history_events'));
            self::assertCount(3, $f->sql->rows('sis_scores_unassigned'));
        }
        $f->access->staff = false;
        $f->access->grants = ['sis:student:read', 'sis:registration:manage', 'sis:gradebook:manage'];
        try {
            $compare('unassigned_scores', $score['id'], $current);
            self::fail('A comparison bypassed closed-record access.');
        } catch (AccessDeniedException) {
            self::assertSame($events, $f->sql->rows('sis_history_events'));
        }
        $this->expectException(AccessDeniedException::class);
        $review('scores');
    }

    public function testRetainedWorkingMarksRequireTheOriginalClosedAttemptAndAllCurrentDuties(): void
    {
        [$f, $book, $student, $section, $assignment] = $this->fixture();
        $archive = $this->archive($f);
        $id = $f->registration->enrollment($student->id, $section->id)->id;
        try {
            $archive->page($student->id, $section->id, $id, 'scores');
            self::fail('A live attempt cannot be opened as removed.');
        } catch (RecordNotFoundException) {
            self::assertCount(1, $f->sql->rows('sis_scores'));
        }
        for ($i = 1; $i <= 26; ++$i) {
            $date = new DateTimeImmutable(sprintf('2026-09-%02d', $i));
            $book->attendance($student->id, $section->id, $date, 'present');
        }
        $book->score($assignment->id, $student->id, 9200, 1, true);
        $f->drops->drop($student->id, $section->id);
        $first = $archive->page($student->id, $section->id, $id, 'attendance');
        self::assertCount(25, $first['items']);
        $cursor = new EntityId($first['next_after']);
        $last = $archive->page($student->id, $section->id, $id, 'attendance', $cursor);
        self::assertCount(1, $last['items']);
        self::assertNull($last['next_after']);
        self::assertNotContains($last['items'][0]['id'], array_column($first['items'], 'id'));
        try {
            $archive->page($student->id, $section->id, $id, 'scores', $cursor);
            self::fail('A cursor cannot cross mark types.');
        } catch (RecordNotFoundException) {
            $scores = $archive->page($student->id, $section->id, $id, 'scores');
            self::assertTrue($scores['items'][0]['excused']);
            self::assertSame(2, $scores['items'][0]['version']);
            self::assertArrayNotHasKey('possible_hundredths', $scores['items'][0]);
        }
        $f->access->staff = false;
        $duties = ['sis:student:read', 'sis:registration:manage', 'sis:gradebook:manage', 'sis:gradebook:closed'];
        foreach ($duties as $duty) {
            $f->access->grants = array_values(array_diff($duties, [$duty]));
            try {
                $archive->page($student->id, $section->id, $id, 'scores');
                self::fail('An incomplete set of duties must not expose working marks.');
            } catch (AccessDeniedException) {
                self::assertCount(1, $f->sql->rows('sis_scores'));
            }
        }
        $f->access->grants = $duties;
        $audit = $this->createMock(AuditTrail::class);
        $audit->expects(self::once())->method('record')->willReturnCallback(static function () use ($f): void {
            $f->access->grants = [];
        });
        $this->expectException(AccessDeniedException::class);
        $this->archive($f, $audit)->page($student->id, $section->id, $id, 'attendance');
    }

    public function testRemovedMarksDistinguishZeroFromMissingAndRejectDamagedValues(): void
    {
        [$f, $book, $student, $section, $assignment] = $this->fixture();
        $id = $f->registration->enrollment($student->id, $section->id)->id;
        $book->score($assignment->id, $student->id, 0, 1);
        $f->drops->drop($student->id, $section->id);
        $archive = $this->archive($f);
        $read = static fn(): array => $archive->page($student->id, $section->id, $id, 'scores')['items'];
        self::assertSame([], $archive->page($student->id, $section->id, $id, 'attendance')['items']);
        self::assertSame(0, $read()[0]['earned_hundredths']);
        $scope = ['enrollment_id' => $id->value];
        $f->sql->update('sis_scores', ['earned_hundredths' => null], $scope);
        self::assertNull($read()[0]['earned_hundredths']);
        foreach (['earned_hundredths', 'excused', 'version'] as $field) {
            $f->sql->update('sis_scores', ['earned_hundredths' => 0, 'excused' => 0, $field => '1x'], $scope);
            try {
                $read();
                self::fail('Malformed retained values must stop the read.');
            } catch (\Domain\Shared\EventSourcing\CorruptHistoryException) {
                self::assertSame('1x', $f->sql->one('sis_scores', $scope)[$field]);
            }
        }
    }

    public function testCompareRemovedScoresToTheExactLaterWithdrawal(): void
    {
        [$f, $book, $student, $section, $assignment] = $this->fixture();
        $original = $f->sql->rows('sis_scores')[0];
        $earlier = new EntityId($original['enrollment_id']);
        $f->drops->drop($student->id, $section->id);
        $current = $f->service->register($student->id, $section->id, true)->id;
        $book->score($assignment->id, $student->id, 0, 0, enrollmentId: $current);
        $f->publishDropPolicy($f->term, -1, new \Domain\Registration\ValueObject\DropWindows([
            ['through' => null, 'grade_code' => 'F'],
        ]));
        $f->clock->time = new DateTimeImmutable('2026-08-20T10:00:00-07:00');
        $f->drops->drop($student->id, $section->id);
        $sequence = $f->enrollmentLedger()->summary($current)['items'][1]['section_sequence'];
        $marks = $this->archive($f);
        $compare = fn(?EntityId $attempt, ?int $order): array => $marks->compare(
            $student->id,
            $section->id,
            $earlier,
            'scores',
            new EntityId($original['id']),
            (int) $original['version'],
            current: $attempt,
            withdrawalSequence: $order,
        );
        $before = $f->sql->rows('sis_history_events');
        $scores = $f->sql->rows('sis_scores');
        $result = $compare($current, $sequence);
        self::assertSame($sequence, $result['withdrawal_sequence']);
        self::assertSame(9200, $result['removed']['earned_hundredths']);
        self::assertSame(0, $result['current']['earned_hundredths']);
        self::assertCount(1, $f->sql->rows('sis_audit', ['action' => 'gradebook.withdrawn_mark_compared']));
        $audit = $f->sql->rows('sis_audit');
        foreach ([[$current, null], [null, $sequence], [$current, $sequence - 1], [$earlier, $sequence]] as $args) {
            try {
                $compare(...$args);
                self::fail('A different or stale withdrawal was compared.');
            } catch (ConcurrentModificationException | RecordNotFoundException) {
                self::assertSame($audit, $f->sql->rows('sis_audit'));
            }
        }
        self::assertSame($before, $f->sql->rows('sis_history_events'));
        self::assertSame($scores, $f->sql->rows('sis_scores'));
    }

    public function testWithdrawnMarksRequireTheCurrentClosureEvenAfterAnotherWithdrawal(): void
    {
        require_once dirname(__DIR__) . '/Support/SisFixture.php';
        require_once dirname(__DIR__) . '/Support/EnrollmentReinstatementFixture.php';
        $fixture = new \Tests\Support\EnrollmentReinstatementFixture();
        $sis = $fixture->sis;
        $student = $fixture->student->id;
        $section = $fixture->section->id;
        $enrollment = $fixture->enrollment->id;
        $marks = $this->archive($sis);
        $read = fn(int $sequence, string $kind = 'attendance'): array => $marks->page(
            $student,
            $section,
            $enrollment,
            $kind,
            withdrawalSequence: $sequence,
        );
        $sequence = $sis->enrollmentLedger()->summary($enrollment)['items'][1]['section_sequence'];
        $before = $sis->sql->rows('sis_history_events');
        self::assertSame($sequence, $read($sequence)['withdrawal_sequence']);
        self::assertSame([], $read($sequence, 'scores')['items']);
        self::assertSame($before, $sis->sql->rows('sis_history_events'));
        $missing = static function (callable $request) use ($sis): void {
            $before = $sis->sql->rows('sis_audit');
            try {
                $request();
                self::fail('A stale or unrelated withdrawal revealed working marks.');
            } catch (RecordNotFoundException) {
                self::assertSame($before, $sis->sql->rows('sis_audit'));
            }
        };
        $missing(fn() => $read($sequence, 'unassigned_scores'));
        $missing(fn() => $read($sequence + 1));
        $fixture->confirm($fixture->review());
        $missing(fn() => $read($sequence));
        $sis->gradebook()->attendance($student, $section, new DateTimeImmutable('2026-08-11'), 'late');
        $sis->drops->drop($student, $section);
        $next = $sis->enrollmentLedger()->summary($enrollment)['items'][3]['section_sequence'];
        $missing(fn() => $read($sequence));
        self::assertSame('late', $read($next)['items'][0]['status']);
        self::assertCount(2, $sis->sql->rows('sis_audit', ['action' => 'gradebook.withdrawn_attendance_read']));
    }

    public function testAReplacementAttemptStartsWithoutEarlierScoresOrAttendance(): void
    {
        [$f, $book, $student, $section, $assignment] = $this->fixture();
        $day = new DateTimeImmutable('2026-08-11');
        $book->attendance($student->id, $section->id, $day, 'late');
        $score = $f->sql->rows('sis_scores')[0];
        $mark = $f->sql->rows('sis_attendance')[0];
        $drop = $f->drops->review($student->id, $section->id);
        self::assertSame($drop['enrollment_id'], $score['enrollment_id']);
        self::assertSame($drop['enrollment_id'], $mark['enrollment_id']);
        $f->drops->commit(
            $student->id,
            $section->id,
            new EntityId($drop['enrollment_id']),
            $drop['version'],
            new EntityId($drop['operation_id']),
            $drop['revision'],
            $drop['effective_on'],
        );
        $next = $f->service->register($student->id, $section->id, true);
        self::assertNotSame($drop['enrollment_id'], $next->id->value);
        try {
            $book->gradeChoices($student->id, $section->id, expectedEnrollment: new EntityId($drop['enrollment_id']));
            self::fail('An earlier registration read the replacement grading choices.');
        } catch (ConcurrentModificationException) {
            $choices = $book->gradeChoices($student->id, $section->id, expectedEnrollment: $next->id);
            self::assertSame($next->id->value, $choices['enrollment_id']);
            self::assertFalse($choices['coursework']['available']);
        }
        self::assertNull($book->scores($student->id, $section->id)[0]['earned_hundredths']);
        self::assertSame([], $book->scoreRoster($assignment->id, state: 'scored')['items']);
        self::assertSame(0, $book->scoreRoster($assignment->id, state: 'pending')['items'][0]['version']);
        self::assertSame([], $book->attendanceRoster($section->id, $day, state: 'late')['items']);
        self::assertCount(1, $book->attendanceRoster($section->id, $day, state: 'unmarked')['items']);
        $attendance = $book->attendanceHistory($student->id, $section->id);
        self::assertSame([], $attendance['items']);
        self::assertSame(0, array_sum($attendance['counts']));

        $book->score($assignment->id, $student->id, 8000, 0, enrollmentId: $next->id);
        $book->attendance($student->id, $section->id, $day, 'present', enrollmentId: $next->id);
        self::assertSame(8000, $book->scorePage($student->id, $section->id)['items'][0]['earned_hundredths']);
        self::assertSame('present', $book->attendanceHistory($student->id, $section->id)['items'][0]['status']);
        $archive = $this->archive($f);
        $earlier = new EntityId($drop['enrollment_id']);
        $saved = $archive->page($student->id, $section->id, $earlier, 'scores');
        self::assertSame([9200], array_column($saved['items'], 'earned_hundredths'));
        self::assertSame([$assignment->id->value], array_column($saved['items'], 'assignment_id'));
        $days = $archive->page($student->id, $section->id, $earlier, 'attendance');
        self::assertSame(['late'], array_column($days['items'], 'status'));
        $compare = fn(string $kind, string $reference, int $version, ?EntityId $current): array =>
            $archive->compare(
                $student->id,
                $section->id,
                $earlier,
                $kind,
                new EntityId($reference),
                $version,
                $current,
            );
        $scores = $compare('scores', $score['id'], (int) $score['version'], $next->id);
        self::assertSame(9200, $scores['removed']['earned_hundredths']);
        self::assertSame(8000, $scores['current']['earned_hundredths']);
        $comparison = $compare('attendance', $mark['id'], (int) $mark['version'], $next->id);
        self::assertNull($comparison['unassigned']);
        self::assertSame('late', $comparison['removed']['status']);
        self::assertSame('present', $comparison['current']['status']);
        $audits = $f->sql->rows('sis_audit');
        $invalidMarks = [
            ['scores', $score['id'], (int) $score['version'] + 1, $next->id],
            ['scores', $scores['current']['id'], $scores['current']['version'], $next->id],
            ['attendance', $score['id'], (int) $score['version'], $next->id],
            ['attendance', $mark['id'], (int) $mark['version'], null],
        ];
        foreach ($invalidMarks as $invalid) {
            try {
                $compare(...$invalid);
                self::fail('A stale or unrelated retained mark was compared.');
            } catch (ConcurrentModificationException) {
                self::assertSame($audits, $f->sql->rows('sis_audit'));
            }
        }
        self::assertSame($score, $f->sql->one('sis_scores', ['id' => $score['id']]));
        self::assertSame($mark, $f->sql->one('sis_attendance', ['id' => $mark['id']]));
    }

    private function review(array $fixture): array
    {
        [, $book, $student, $section] = $fixture;
        $choices = $book->gradeChoices($student->id, $section->id);
        self::assertTrue($choices["coursework"]["available"]);
        self::assertArrayNotHasKey("evidence", $choices["coursework"]);
        return $book->reviewFinalGrade(
            $student->id,
            $section->id,
            new EntityId($choices["coursework"]["grade_id"]),
            $choices["current_version"],
            courseworkRevision: $choices["coursework"]["revision"],
        );
    }

    private function evidence(SisFixture $f, EntityId $credit): CourseworkGradeEvidence
    {
        $events = EventStoreFixture::framework($f->connection->queryBuilder())->getAggregateHistoryFor(
            new AcademicCreditId($credit->value),
        );
        foreach ($events as $event) {
            if ($event instanceof FinalGradeWasDecided && $event->metaParam("coursework", null) !== null) {
                return new CourseworkGradeEvidence($event->metaParam("coursework"));
            }
        }
        self::fail("No retained coursework evidence was recorded.");
    }

    public static function modes(): array
    {
        return [["points"], ["weighted"], ["category"]];
    }

    #[DataProvider("modes")]
    public function testReviewRetainsActualInputsWithoutPostingAutomaticallyOrChangingFinance(
        string $mode,
    ): void {
        $fixture = [$f, $book, $student, $section, $a] = $this->fixture();
        $setup = $book->calculationSetup($section->id);
        $book->saveCalculation(
            $section->id,
            $mode,
            $mode === "weighted" ? [$a->id->value => 10000] : [],
            $setup["revision"],
            $mode === "category"
                ? [["title" => "Exams", "weight_hundredths" => 10000, "assignments" => [$a->id->value]]]
                : [],
        );
        $events = $f->sql->rows("sis_history_events");
        $finance = $f->financialEvents();
        $review = $this->review($fixture);
        self::assertSame("B", $review["grade"]["code"]);
        self::assertSame("92%", $review["coursework_summary"]["score_display"]);
        self::assertArrayNotHasKey("coursework", $review);
        self::assertSame($events, $f->sql->rows("sis_history_events"));
        $receipt = $book->commitFinalGrade($student->id, $section->id, $review["review_token"]);
        $credit = $f->sql->rows("sis_academic_credits")[0];
        self::assertSame(9000, (int) $credit["grade_points_milli"]);
        $evidence = $this->evidence($f, new EntityId($credit["id"]));
        $evidence->verifyCalculation();
        self::assertSame(9200, $evidence->facts["scores"][0][3]);
        self::assertSame($mode, $evidence->facts["mode"]);
        self::assertStringNotContainsString("scores", json_encode($evidence, JSON_THROW_ON_ERROR));
        $book->score($a->id, $student->id, 10000, 1);
        $f->clock->time = $f->clock->time->modify("+21 minutes");
        self::assertSame(
            $receipt,
            $book->commitFinalGrade($student->id, $section->id, $review["review_token"]),
        );
        self::assertSame($credit, $f->sql->rows("sis_academic_credits")[0]);
        self::assertSame($finance, $f->financialEvents());
        $history = $book->gradeHistory(
            $student->id,
            $section->id,
            $f->registration->enrollment($student->id, $section->id)->id,
        );
        $decisions = array_values(
            array_filter(
                $history["items"],
                static fn(array $r): bool => $r["action"] === "grade_decided",
            ),
        );
        self::assertSame(
            [
                "score_display" => "92%",
                "grade_policy" => \Domain\Gradebook\ValueObject\CourseworkGradePolicy::DEFAULT,
                "grading_display" => "92%",
                "mode" => $mode,
            ],
            $decisions[0]["coursework_summary"],
        );
        self::assertStringNotContainsString(
            "earned_hundredths",
            json_encode($history, JSON_THROW_ON_ERROR),
        );
    }

    public function testAcceptedScoresRequireTheExactGradeAndCurrentTeachingAccess(): void
    {
        $fixture = [$f, $book, $student, $section, $assignment] = $this->fixture();
        $enrollment = $f->registration->enrollment($student->id, $section->id)->id;
        $review = $this->review($fixture);
        $book->commitFinalGrade($student->id, $section->id, $review['review_token']);
        $history = $book->gradeHistory($student->id, $section->id, $enrollment);
        self::assertSame($student->id->value, $history['student_id']);
        self::assertSame($section->id->value, $history['section_id']);
        self::assertSame($enrollment->value, $history['enrollment_id']);
        self::assertTrue($history['can_review_scores']);
        $credit = new EntityId($history['credit_id']);
        $version = array_values(array_filter(
            $history['items'],
            static fn(array $item): bool => isset($item['coursework_summary']),
        ))[0]['version'];
        $book->score($assignment->id, $student->id, 10000, 1);
        $before = $f->sql->rows('sis_history_events');
        $read = fn(EntityId $id, int $decision, int $page = 1) =>
            $book->acceptedScores($student->id, $section->id, $enrollment, $id, $decision, $page);
        $saved = $read($credit, $version);
        self::assertSame(1, $saved['total']);
        self::assertSame([[
            'assignment_id' => $assignment->id->value,
            'possible_hundredths' => 10000,
            'bonus_hundredths' => 0,
            'earned_hundredths' => 9200,
            'excused' => false,
            'version' => 1,
        ]], $saved['items']);
        self::assertCount(1, $f->sql->rows('sis_audit', ['action' => 'gradebook.accepted_scores_read']));
        foreach ([[$credit, 1], [EntityId::generate(), $version], [$credit, $version, 2]] as $invalid) {
            try {
                $read(...$invalid);
                self::fail('Unrelated evidence was accepted.');
            } catch (RecordNotFoundException) {
                self::assertSame($before, $f->sql->rows('sis_history_events'));
            }
        }
        try {
            $book->acceptedScores($student->id, $section->id, EntityId::generate(), $credit, $version);
            self::fail('A stale enrollment exposed scores.');
        } catch (ConcurrentModificationException) {
            self::assertSame($before, $f->sql->rows('sis_history_events'));
        }
        $audit = $this->createMock(AuditTrail::class);
        $audit->expects(self::once())->method('record')->willReturnCallback(static function () use ($f): void {
            $f->access->actor = $f->user();
        });
        try {
            $f->gradebook($audit)->acceptedScores($student->id, $section->id, $enrollment, $credit, $version);
            self::fail('Changed authority must prevent release of the recorded scores.');
        } catch (AccessDeniedException) {
            self::assertSame($before, $f->sql->rows('sis_history_events'));
        }
        $f->access->actor = $f->user();
        $f->access->staff = false;
        $f->access->grants = ['sis:student:read', 'sis:gradebook:amend'];
        $ordinary = $book->gradeHistory($student->id, $section->id, $enrollment);
        self::assertFalse($ordinary['can_review_scores']);
        self::assertStringNotContainsString('earned_hundredths', json_encode($ordinary, JSON_THROW_ON_ERROR));
        $this->expectException(AccessDeniedException::class);
        $read($credit, $version);
    }

    public function testScoresAndSetupAreCheckedAtReviewAndAgainAtConfirmation(): void
    {
        $fixture = [$f, $book, $student, $section, $a] = $this->fixture();
        $first = $book->gradeChoices($student->id, $section->id)["coursework"];
        $book->score($a->id, $student->id, 9300, 1);
        try {
            $book->reviewFinalGrade(
                $student->id,
                $section->id,
                new EntityId($first["grade_id"]),
                0,
                courseworkRevision: $first["revision"],
            );
            self::fail("A stale displayed suggestion was reviewed.");
        } catch (ValidationException) {
            self::assertNull($f->sql->rows("sis_academic_credits")[0]["grade_id"]);
        }
        $review = $this->review($fixture);
        $events = $f->sql->rows("sis_history_events");
        $book->score($a->id, $student->id, 9400, 2);
        try {
            $book->commitFinalGrade($student->id, $section->id, $review["review_token"]);
            self::fail("A changed score with the same recommended grade was accepted.");
        } catch (ConcurrentModificationException) {
            self::assertSame($events, $f->sql->rows("sis_history_events"));
        }
        $review = $this->review($fixture);
        $setup = $book->calculationSetup($section->id);
        $book->saveCalculation($section->id, "weighted", [$a->id->value => 10000], $setup["revision"]);
        $this->expectException(ConcurrentModificationException::class);
        $book->commitFinalGrade($student->id, $section->id, $review["review_token"]);
    }

    public function testExactComparisonDoesNotRoundAcrossAnInstitutionalGradeGap(): void
    {
        [, $book, $student, $section, $a] = $this->fixture();
        $record = $book->assignment($a->id);
        $book->editAssignment($a->id, $a->title, 1000000, $a->dueOn, $record["revision"]);
        $book->score($a->id, $student->id, 929994, 1);
        self::assertSame(9300, $book->summary($student->id, $section->id)["percent_hundredths"]);
        self::assertFalse($book->gradeChoices($student->id, $section->id)["coursework"]["available"]);
        $book->score($a->id, $student->id, 930000, 2);
        self::assertSame("A", $book->gradeChoices($student->id, $section->id)["coursework"]["grade_code"]);
    }

    public function testIncompleteWorkOverOneHundredAndAdministrativeGradesNeverAutoSelect(): void
    {
        [$f, $book, $student, $section, $a] = $this->fixture();
        $b = new Assignment(EntityId::generate(), $section->id, "Pending exam", 10000, $a->dueOn);
        $book->addAssignment($b);
        $choices = $book->gradeChoices($student->id, $section->id);
        self::assertFalse($choices["coursework"]["available"]);
        $manual = $book->reviewFinalGrade(
            $student->id,
            $section->id,
            new EntityId($choices["items"][0]["id"]),
            0,
        );
        self::assertArrayNotHasKey("coursework_summary", $manual);
        $book->score($b->id, $student->id, null, 0, true);
        self::assertTrue($book->gradeChoices($student->id, $section->id)["coursework"]["available"]);
        $record = $book->assignment($a->id);
        $book->editAssignment($a->id, $a->title, 10000, $a->dueOn, $record["revision"], 2000);
        $book->score($a->id, $student->id, 11000, 1);
        self::assertFalse($book->gradeChoices($student->id, $section->id)["coursework"]["available"]);
        self::assertNull($f->sql->rows("sis_academic_credits")[0]["grade_id"]);
    }

    public function testOptionalBonusScoresCanStayPendingAndLaterChangesCannotRewriteTheAcceptedEvidence(): void
    {
        $fixture = [$f, $book, $student, $section, $a] = $this->fixture();
        $bonus = new Assignment(EntityId::generate(), $section->id, "Optional work", 0, $a->dueOn, 1000);
        $book->addAssignment($bonus);
        $review = $this->review($fixture);
        $book->commitFinalGrade($student->id, $section->id, $review["review_token"]);
        $credit = new EntityId($f->sql->rows("sis_academic_credits")[0]["id"]);
        $before = $this->evidence($f, $credit)->facts;
        $book->score($bonus->id, $student->id, 1000, 0);
        self::assertSame($before, $this->evidence($f, $credit)->facts);
        self::assertArrayNotHasKey("coursework", $book->gradeChoices($student->id, $section->id));
    }

    public function testRetainedProgramScaleSurvivesLaterGlobalAndProgramChanges(): void
    {
        require_once dirname(__DIR__) . "/Support/SisFixture.php";
        $f = new SisFixture();
        $f->gradeScale($this->scale());
        $program = $this->scale();
        $program[0]["min_score_milli"] = 90000;
        $program[0]["points_milli"] = 5000;
        $program[1]["max_score_milli"] = 89999;
        $f->gradeScale($program, $f->program);
        $student = $f->student($f->user());
        $section = $f->section(faculty: $f->access->actor);
        $f->service->register($student->id, $section->id, true);
        $book = $f->gradebook();
        $a = new Assignment(
            EntityId::generate(),
            $section->id,
            "Exam",
            10000,
            new DateTimeImmutable("2026-09-01"),
        );
        $book->addAssignment($a);
        $book->score($a->id, $student->id, 9200, 0);
        $f->gradeScale($this->scale(), $f->program);
        $review = $this->review([$f, $book, $student, $section]);
        self::assertSame("A", $review["grade"]["code"]);
        self::assertSame(5000, $review["grade"]["points_milli"]);
        $book->commitFinalGrade($student->id, $section->id, $review["review_token"]);
        self::assertSame(15000, (int) $f->sql->rows("sis_academic_credits")[0]["grade_points_milli"]);
    }

    public static function failures(): array
    {
        return [["audit"], ["actor"], ["expiry"], ["policy"]];
    }

    #[DataProvider("failures")]
    public function testFinalChecksRollBackTheGradeEvidenceAndReceiptTogether(string $failure): void
    {
        $fixture = [$f, , $student, $section] = $this->fixture();
        $review = $this->review($fixture);
        $before = array_map($f->sql->rows(...), [
            "sis_history_events",
            "sis_history_operations",
            "sis_academic_credits",
        ]);
        $audit = $this->createStub(AuditTrail::class);
        $audit->method("record")->willReturnCallback(function () use ($f, $failure, $section): void {
            if ($failure === "audit") {
                throw new \RuntimeException("Fictional audit failure.");
            }
            if ($failure === "actor") {
                $f->access->actor = EntityId::generate();
            } elseif ($failure === "policy") {
                $f->sql->insert("sis_gradebook_calculations", [
                    "id" => $section->id->value,
                    "mode" => "points",
                    "weights" => "[]",
                    "revision" => 1,
                    "grade_policy_json" => '{"rounding":"half_up","decimal_places":0,"cap_at_hundred":true}',
                ]);
            } else {
                $f->clock->time = $f->clock->time->modify("+21 minutes");
            }
        });
        try {
            $f->academicCredits($audit)->commit($student->id, $section->id, $review["review_token"]);
            self::fail("A final command check did not roll back.");
        } catch (\RuntimeException $error) {
            self::assertSame(
                $failure === "audit"
                    ? \RuntimeException::class
                    : ($failure === "actor"
                        ? AccessDeniedException::class
                        : ConcurrentModificationException::class),
                $error::class,
            );
            self::assertSame(
                $before,
                array_map($f->sql->rows(...), [
                    "sis_history_events",
                    "sis_history_operations",
                    "sis_academic_credits",
                ]),
            );
        }
    }

    public function testGradeHistoryReadDoesNotGrantWorkingCourseworkAccessToOtherRegistrars(): void
    {
        [$f, $book, $student, $section] = $this->fixture();
        $f->access->actor = $f->user();
        $f->access->staff = false;
        $f->access->grants = ["sis:gradebook:amend", "sis:student:read"];
        self::assertArrayNotHasKey("coursework", $book->gradeChoices($student->id, $section->id));
        $f->access->grants = [];
        $this->expectException(AccessDeniedException::class);
        $book->gradeChoices($student->id, $section->id);
    }

    public function testExactCategorySuggestionUsesDropsExcusalsAndBonusWithoutChangingTheirMarks(): void
    {
        $fixture = [$f, $book, $student, $section, $a] = $this->fixture();
        $ids = [$a->id->value];
        $work = [
            ["Low quiz", 10000, 4000, 0, false],
            ["Excused", 10000, 0, 0, true],
            ["Bonus", 0, 500, 1000, false],
        ];
        foreach ($work as [$name, $possible, $earned, $bonus, $excused]) {
            $assignment = new Assignment(
                EntityId::generate(),
                $section->id,
                $name,
                $possible,
                $a->dueOn,
                $bonus,
            );
            $book->addAssignment($assignment);
            $book->score($assignment->id, $student->id, $earned, 0, $excused);
            $ids[] = $assignment->id->value;
        }
        $setup = $book->calculationSetup($section->id);
        $book->saveCalculation($section->id, "category", [], $setup["revision"], [
            [
                "title" => "Coursework",
                "weight_hundredths" => 10000,
                "assignments" => $ids,
                "drop_lowest" => 1,
            ],
        ]);
        $scores = $f->sql->rows("sis_scores");
        $review = $this->review($fixture);
        self::assertSame("97%", $review["coursework_summary"]["score_display"]);
        self::assertSame("A", $review["grade"]["code"]);
        $book->commitFinalGrade($student->id, $section->id, $review["review_token"]);
        $this->evidence(
            $f,
            new EntityId($f->sql->rows("sis_academic_credits")[0]["id"]),
        )->verifyCalculation();
        self::assertSame($scores, $f->sql->rows("sis_scores"));
    }

    public function testWeightedBonusAddsItsSeparatePercentagePointsToTheExactRegularAverage(): void
    {
        $fixture = [$f, $book, $student, $section, $a] = $this->fixture();
        $b = new Assignment(EntityId::generate(), $section->id, "Short task", 1000, $a->dueOn);
        $bonus = new Assignment(EntityId::generate(), $section->id, "Optional task", 0, $a->dueOn, 1000);
        $book->addAssignment($b);
        $book->addAssignment($bonus);
        $book->score($b->id, $student->id, 900, 0);
        $book->score($bonus->id, $student->id, 500, 0);
        $setup = $book->calculationSetup($section->id);
        $book->saveCalculation(
            $section->id,
            "weighted",
            [$a->id->value => 5000, $b->id->value => 5000, $bonus->id->value => 1000],
            $setup["revision"],
        );
        $review = $this->review($fixture);
        self::assertSame("96%", $review["coursework_summary"]["score_display"]);
        $book->commitFinalGrade($student->id, $section->id, $review["review_token"]);
        $this->evidence(
            $f,
            new EntityId($f->sql->rows("sis_academic_credits")[0]["id"]),
        )->verifyCalculation();
    }

    public function testSuggestedFailingGradeUsesItsPublishedCreditAndGpaChoices(): void
    {
        $fixture = [$f, $book, $student, $section, $a] = $this->fixture();
        $book->score($a->id, $student->id, 7000, 1);
        $review = $this->review($fixture);
        self::assertSame("F", $review["grade"]["code"]);
        $book->commitFinalGrade($student->id, $section->id, $review["review_token"]);
        $credit = $f->sql->rows("sis_academic_credits")[0];
        self::assertSame(0, (int) $credit["completed_milli"]);
        self::assertSame(0, (int) $credit["grade_points_milli"]);
    }

    public function testWrongEvidenceScopeRollsBackEvenWhenTheOuterReviewNamesTheRightStudent(): void
    {
        $fixture = [$f, $book, $student, $section] = $this->fixture();
        $review = $this->review($fixture);
        $data = json_decode($f->dropCipher->open($review["review_token"]), true, flags: JSON_THROW_ON_ERROR);
        $data["coursework"]["student_id"] = EntityId::generate()->value;
        $token = $f->dropCipher->seal(json_encode($data, JSON_THROW_ON_ERROR));
        $events = $f->sql->rows("sis_history_events");
        try {
            $book->commitFinalGrade($student->id, $section->id, $token);
            self::fail("Another student's coursework evidence was accepted.");
        } catch (ConcurrentModificationException | \Domain\Shared\EventSourcing\CorruptHistoryException) {
            self::assertSame($events, $f->sql->rows("sis_history_events"));
            self::assertNull($f->sql->rows("sis_academic_credits")[0]["grade_id"]);
        }
    }

    public function testMaximumStandardBookRetainsOneBoundedDecision(): void
    {
        $fixture = [$f, $book, $student, $section, $a] = $this->fixture();
        $enrollment = $f->registration->enrollment($student->id, $section->id);
        for ($i = 0; $i < 499; ++$i) {
            $id = EntityId::generate()->value;
            $f->sql->insert("sis_assignments", [
                "id" => $id,
                "section_id" => $section->id->value,
                "title" => "Fictional assessment",
                "possible_hundredths" => 10000,
                "due_on" => "2026-09-01",
            ]);
            $f->sql->insert("sis_scores", [
                "enrollment_id" => $enrollment->id->value,
                "id" => EntityId::generate()->value,
                "assignment_id" => $id,
                "student_id" => $student->id->value,
                "earned_hundredths" => 9200,
                "version" => 1,
            ]);
        }
        $setup = $book->calculationSetup($section->id);
        $weights = array_fill_keys(array_column($setup["assignments"], "id"), 20);
        $book->saveCalculation($section->id, "weighted", $weights, $setup["revision"]);
        $review = $this->review($fixture);
        $before = count($f->sql->rows("sis_history_events"));
        $book->commitFinalGrade($student->id, $section->id, $review["review_token"]);
        self::assertCount($before + 1, $f->sql->rows("sis_history_events"));
        $evidence = $this->evidence($f, new EntityId($f->sql->rows("sis_academic_credits")[0]["id"]));
        self::assertCount(500, $evidence->facts["scores"]);
        $history = $book->gradeHistory($student->id, $section->id, $enrollment->id);
        $version = array_values(array_filter(
            $history['items'],
            static fn(array $item): bool => isset($item['coursework_summary']),
        ))[0]['version'];
        $last = $book->acceptedScores(
            $student->id,
            $section->id,
            $enrollment->id,
            new EntityId($history['credit_id']),
            $version,
            20,
        );
        self::assertSame(500, $last['total']);
        self::assertCount(25, $last['items']);
        self::assertSame($evidence->facts['scores'][499][0], $last['items'][24]['assignment_id']);
        $find = fn(EntityId $reference) => $book->acceptedScores(
            $student->id,
            $section->id,
            $enrollment->id,
            new EntityId($history['credit_id']),
            $version,
            assignmentId: $reference,
        );
        $exact = $find(new EntityId($last['items'][24]['assignment_id']));
        self::assertNull($exact['page']);
        self::assertSame($last['items'][24]['assignment_id'], $exact['assignment_id']);
        self::assertSame([$last['items'][24]], $exact['items']);
        self::assertSame([], $find(EntityId::generate())['items']);
        $evidence->verifyCalculation();
    }
    #[DataProvider("modes")]
    public function testPolicyChangeStalesUnacceptedReviewsAndRetainsAcceptedBasisAndOriginalRetries(
        string $mode,
    ): void {
        $fixture = [$f, $book, $student, $section, $a] = $this->fixture();
        $book->score($a->id, $student->id, 9250, 1);
        $old = $this->review($fixture);
        $setup = $book->calculationSetup($section->id);
        $policy = new \Domain\Gradebook\ValueObject\CourseworkGradePolicy([
            "rounding" => "half_up",
            "decimal_places" => 0,
            "cap_at_hundred" => false,
        ]);
        $book->saveCalculation(
            $section->id,
            $mode,
            $mode === "weighted" ? [$a->id->value => 10000] : [],
            $setup["revision"],
            $mode === "category"
                ? [
                    [
                        "title" => "Exams",
                        "weight_hundredths" => 10000,
                        "assignments" => [$a->id->value],
                    ],
                ]
                : [],
            $policy,
        );
        $events = $f->sql->rows("sis_history_events");
        $money = $f->financialEvents();
        try {
            $book->commitFinalGrade($student->id, $section->id, $old["review_token"]);
            self::fail("A policy change must invalidate an unaccepted grade review.");
        } catch (ConcurrentModificationException) {
            self::assertSame($events, $f->sql->rows("sis_history_events"));
        }
        $review = $this->review($fixture);
        self::assertSame("A", $review["grade"]["code"]);
        self::assertSame("92.5%", $review["coursework_summary"]["score_display"]);
        self::assertSame("93%", $review["coursework_summary"]["grading_display"]);
        $receipt = $book->commitFinalGrade($student->id, $section->id, $review["review_token"]);
        $credit = $f->sql->rows("sis_academic_credits")[0];
        $evidence = $this->evidence($f, new EntityId($credit["id"]));
        $evidence->verifyCalculation();
        self::assertEquals($policy->facts, $evidence->facts["grade_policy"]);
        self::assertSame("93", $evidence->facts["grading_percent"]);
        self::assertSame("185/2", $evidence->facts["exact_percent"]);
        self::assertSame(12000, (int) $credit["grade_points_milli"]);
        $setup = $book->calculationSetup($section->id);
        $book->saveCalculation(
            $section->id,
            "points",
            [],
            $setup["revision"],
            gradePolicy: new \Domain\Gradebook\ValueObject\CourseworkGradePolicy(),
        );
        $f->clock->time = $f->clock->time->modify("+21 minutes");
        self::assertSame(
            $receipt,
            $book->commitFinalGrade($student->id, $section->id, $review["review_token"]),
        );
        self::assertSame($credit, $f->sql->rows("sis_academic_credits")[0]);
        self::assertSame($money, $f->financialEvents());
        $decisions = array_values(
            array_filter(
                $book->gradeHistory(
                    $student->id,
                    $section->id,
                    $f->registration->enrollment($student->id, $section->id)->id,
                )["items"],
                static fn(array $row): bool => $row["action"] === "grade_decided",
            ),
        );
        self::assertSame($policy->facts, $decisions[0]["coursework_summary"]["grade_policy"]);
        self::assertSame("93%", $decisions[0]["coursework_summary"]["grading_display"]);
        self::assertStringNotContainsString("scores", json_encode($decisions, JSON_THROW_ON_ERROR));
    }

    public function testExplicitCapEnablesBonusSuggestionWithoutChangingWorkingAverageOrOwnerScope(): void
    {
        [$f, $book, $student, $section, $a] = $this->fixture();
        $assignment = $book->assignment($a->id);
        $book->editAssignment($a->id, $a->title, 10000, $a->dueOn, $assignment["revision"], 2000);
        $book->score($a->id, $student->id, 11000, 1);
        self::assertFalse(
            $book->gradeChoices($student->id, $section->id)["coursework"]["available"],
        );
        $setup = $book->calculationSetup($section->id);
        $policy = new \Domain\Gradebook\ValueObject\CourseworkGradePolicy([
            "rounding" => "none",
            "decimal_places" => null,
            "cap_at_hundred" => true,
        ]);
        $book->saveCalculation(
            $section->id,
            "points",
            [],
            $setup["revision"],
            gradePolicy: $policy,
        );
        $suggestion = $book->gradeChoices($student->id, $section->id)["coursework"];
        self::assertTrue($suggestion["available"]);
        self::assertSame("110%", $suggestion["score_display"]);
        self::assertSame("100%", $suggestion["grading_display"]);
        self::assertSame("A", $suggestion["grade_code"]);
        $review = $this->review([$f, $book, $student, $section]);
        $book->commitFinalGrade($student->id, $section->id, $review['review_token']);
        $credit = new EntityId($f->sql->rows('sis_academic_credits')[0]['id']);
        $ledger = $f->academicCredits();
        self::assertArrayNotHasKey('current_coursework', $ledger->auditFacts($credit, $student->id));
        $facts = $ledger->auditFacts($credit, $student->id, includeCoursework: true);
        self::assertSame($policy->facts + [
            'mode' => 'points',
            'assignment_count' => 1,
            'score_display' => '110%',
            'grading_display' => '100%',
        ], $facts['current_coursework']);
        $f->access->staff = false;
        $f->access->grants = [];
        $f->access->actor = $f->admissions->person($student->personId)->ownerUserId;
        $summary = $book->summary($student->id, $section->id);
        self::assertSame(11000, $summary["percent_hundredths"]);
        self::assertSame($policy->facts, $summary["grade_policy"]);
        $f->access->actor = $f->user();
        $this->expectException(AccessDeniedException::class);
        $book->summary($student->id, $section->id);
    }
}
