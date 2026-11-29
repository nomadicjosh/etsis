<?php

declare(strict_types=1);

namespace Tests\Integration;

use Domain\Shared\ValueObject\EntityId;
use PHPUnit\Framework\TestCase;
use Tests\Support\SapAcademicYearsFixture;

final class SapAcademicYearsTest extends TestCase
{
    private function fixture(): SapAcademicYearsFixture
    {
        require_once dirname(__DIR__) . '/Support/SapAcademicYearsFixture.php';
        return new SapAcademicYearsFixture();
    }

    public function testSecondYearReviewIsRetainedCorrectableAndOwnerSafe(): void
    {
        $f = $this->fixture();
        $s = $f->sap->aid->g->sis;
        $money = $s->sql->rows('sis_journals');
        $m = $f->assessment();
        $id = new EntityId($f->sap->save(null, 0, $f->sap->aid->student, $m)['id']);
        $first = $f->sap->service->show($id)['definition'];
        self::assertFalse($first['result']['gpa_met']);
        self::assertEquals($m['academic_year_review'], $first['measures']['academic_year_review']);
        $m['gpa_milli'] = 2000;
        $f->sap->save($id, 1, $f->sap->aid->student, $m);
        $r = $f->sap->service->show($id);
        self::assertSame('standards_met', $r['definition']['result']['status']);
        self::assertSame($first, $r['history'][0]['definition']);
        self::assertSame($money, $s->sql->rows('sis_journals'));
        $f->sap->aid->asOwner();
        $owner = $f->sap->service->show($id, 'owner');
        self::assertSame('second_year_end_or_later', $owner['current']['measures']['academic_year_review']['stage']);
        self::assertStringNotContainsString('PRIVATE', json_encode($owner, JSON_THROW_ON_ERROR));
        self::assertArrayNotHasKey('calendar_reviewed', $owner['current']['measures']['academic_year_review']);
    }

    public function testChangedYearReviewInvalidatesProofButOriginalRetriesRemainExactAfterRetirement(): void
    {
        $f = $this->fixture();
        $m = $f->assessment();
        $reason = 'Fictional reviewed actual academic-year stage.';
        $r = $f->sap->service->review(null, 0, $f->sap->aid->student, $m, $reason);
        $confirm = fn(array $values) => $f->sap->service->confirm(
            new EntityId($r['proposal']['id']),
            0,
            $f->sap->aid->student,
            $values,
            $reason,
            new EntityId($r['operation_id']),
            $r['review_token']
        );
        $changed = $m;
        $changed['academic_year_review']['stage'] = 'before_second_year_end';
        try {
            $confirm($changed);
            self::fail('An edited stage accepted an earlier review.');
        } catch (\Domain\Shared\Exception\ValidationException) {
            self::assertNull($f->sap->ledger->load(new EntityId($r['proposal']['id'])));
        }
        $receipt = $confirm($m);
        $p = $f->sap->input;
        $p['active'] = false;
        $p['academic_years']['second_year']['minimum_gpa_milli'] = 3000;
        $f->sap->save($f->sap->policy, 2, null, $p);
        $f->sap->aid->g->sis->clock->time = $f->sap->aid->g->sis->clock->time->modify('+21 minutes');
        self::assertSame($receipt, $confirm($m));
        self::assertSame(2000, $f->sap->service->show(new EntityId($receipt['id']))['definition']
            ['result']['academic_years']['minimum_gpa_milli']);
    }

    public function testVoidsRetainTheActualAcademicYearReviewAndCannotAlterItsReference(): void
    {
        $f = $this->fixture();
        $m = $f->assessment();
        $id = new EntityId($f->sap->save(null, 0, $f->sap->aid->student, $m)['id']);
        $m['voided'] = true;
        $wrong = $m;
        $wrong['academic_year_review']['reference'] = 'Fictional replacement reference.';
        try {
            $f->sap->save($id, 1, $f->sap->aid->student, $wrong);
            self::fail('A void changed its original year-review evidence.');
        } catch (\InvalidArgumentException) {
            self::assertSame(1, $f->sap->ledger->load($id)['version']);
        }
        $f->sap->save($id, 1, $f->sap->aid->student, $m);
        $d = $f->sap->service->show($id)['definition'];
        self::assertSame('voided', $d['result']['status']);
        self::assertEquals($m['academic_year_review'], $d['measures']['academic_year_review']);
        self::assertFalse($d['result']['academic_years']['second_year_met']);
    }

    public function testRecordedCourseworkUsesTheReviewedYearStageAndRetainsItAfterGradeCorrection(): void
    {
        require_once dirname(__DIR__) . '/Support/SapCourseworkFixture.php';
        $f = new \Tests\Support\SapCourseworkFixture();
        $p = $f->sap->input;
        $p['academic_years'] = ['program_length' => 'over_two',
            'second_year' => ['basis' => 'c_equivalent', 'minimum_gpa_milli' => 2000]];
        $f->sap->save($f->sap->policy, 2, null, $p);
        $context = array_replace($f->context(), ['policy_version' => 3, 'academic_year_review' => [
            'stage' => 'second_year_end_or_later', 'reference' => 'FICTIONAL.PRIVATE.YEAR.COURSEWORK',
            'calendar_reviewed' => true,
        ]]);
        $e = $f->sap->service->courseworkPreview($f->sap->aid->student, $context);
        $m = array_replace(
            $f->sap->assessment(),
            $context,
            array_intersect_key($e['totals'], array_flip(['attempted_milli', 'completed_milli', 'gpa_milli'])),
            ['coursework_hash' => $e['source_hash'], 'source_qualified' => true]
        );
        $id = new EntityId($f->sap->save(null, 0, $f->sap->aid->student, $m)['id']);
        $before = $f->sap->service->show($id)['definition'];
        self::assertTrue($before['result']['academic_years']['second_year_met']);
        $f->grade('F', 1);
        self::assertFalse($f->sap->service->show($id)['sources_current']);
        self::assertSame($before, $f->sap->service->show($id)['definition']);
        $e = $f->sap->service->courseworkPreview($f->sap->aid->student, $context);
        $m = array_replace($m, array_intersect_key($e['totals'], array_flip([
            'attempted_milli', 'completed_milli', 'gpa_milli',
        ])), ['coursework_hash' => $e['source_hash']]);
        $f->sap->save($id, 1, $f->sap->aid->student, $m);
        self::assertFalse($f->sap->service->show($id)['definition']['result']['academic_years']['second_year_met']);
    }

    public function testTheActualOutcomeWorkflowUsesTheSecondYearFailureAndItsReasonedCorrection(): void
    {
        require_once dirname(__DIR__) . '/Support/SapOutcomeFixture.php';
        $f = new \Tests\Support\SapOutcomeFixture();
        $p = $f->sap->input;
        $p['minimum_gpa_milli'] = 1500;
        $p['academic_years'] = ['program_length' => 'over_two',
            'second_year' => ['basis' => 'graduation_consistent', 'minimum_gpa_milli' => 2000]];
        $f->sap->save($f->sap->policy, 2, null, $p);
        $m = array_replace($f->sap->assessment(), ['policy_version' => 3, 'gpa_milli' => 1900,
            'academic_year_review' => ['stage' => 'second_year_end_or_later',
                'reference' => 'Fictional actual calendar review.', 'calendar_reviewed' => true]]);
        $f->sap->save($f->assessment, 1, $f->sap->aid->student, $m);
        $id = new EntityId($f->save(null, 0, $f->decision())['id']);
        self::assertSame('ineligible', $f->service->show($id)['state']['decision']['outcome']);
        $original = $f->service->show($id)['history'][0];
        $m['gpa_milli'] = 2000;
        $f->sap->save($f->assessment, 2, $f->sap->aid->student, $m);
        $f->save($id, 1, $f->decision());
        $r = $f->service->show($id);
        self::assertSame('satisfactory', $r['state']['decision']['outcome']);
        self::assertSame($original, $r['history'][0]);
    }
}
