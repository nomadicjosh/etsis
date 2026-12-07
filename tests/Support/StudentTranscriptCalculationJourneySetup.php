<?php

declare(strict_types=1);

namespace Tests\Support;

use Domain\Finance\ValueObject\Money;
use Domain\Registration\Section;
use Domain\Shared\Service\ReviewProof;
use Domain\Shared\ValueObject\EntityId;
use Domain\Transcript\Service\TranscriptCalculationLedger;
use Domain\Transcript\Service\TranscriptCalculationPolicyService;
use EventStoreFixture;
use Infrastructure\Persistence\Repository\SqlAccessRepository;
use Infrastructure\Persistence\Repository\SqlClassificationRepository;
use SisFixture;

/** Genuine attempts, grades and published profile for the isolated connected browser journey. */
final class StudentTranscriptCalculationJourneySetup
{
    public static function create(SisFixture $sis, EntityId $student, bool $scoped = false): array
    {
        $staff = $sis->registrationService()->register(
            EntityId::generate(),
            'Fictional',
            'Transcript Registrar',
            'transcript.registrar@example.invalid',
            'transcript_staff',
            \Codefy\Framework\Support\Password::hash('Fictional transcript registrar password only.')
        );
        $sis->access->actor = $staff->ownerUserId;
        StudentJourneyStaffSetup::grant($sis, [
            'admin:dashboard', 'sis:student:read', 'sis:transcript:manage', 'sis:transcript:policy',
            ...$scoped ? ['sis:academic-work:scope'] : [],
        ]);
        $sis->gradeScale([
            ['code' => 'A', 'min_score_milli' => 90000, 'max_score_milli' => 100000,
                'points_milli' => 4000, 'passes' => true, 'counts_gpa' => true],
            ['code' => 'B', 'min_score_milli' => 80000, 'max_score_milli' => 89999,
                'points_milli' => 3000, 'passes' => true, 'counts_gpa' => true],
        ]);
        $first = $sis->section();
        $second = new Section(
            EntityId::generate(),
            $first->courseId,
            $first->termId,
            null,
            'FICTIONAL.REPEAT',
            20,
            true,
            true,
            new Money(10000, 'USD')
        );
        $sis->registration->addSection($second);
        foreach ([[$first, 'A'], [$second, 'B']] as [$section, $code]) {
            $enrollment = $sis->service->register($student, $section->id, true);
            $ledger = $sis->academicCredits();
            $grades = array_column($ledger->choices($student, $section->id, $enrollment->id)['items'], 'id', 'code');
            $review = $ledger->review($student, $section->id, $enrollment->id, new EntityId($grades[$code]), 0);
            $ledger->commit($student, $section->id, $review['review_token']);
        }
        $publisher = new TranscriptCalculationPolicyService(
            new TranscriptCalculationLedger(EventStoreFixture::history($sis->connection->queryBuilder())),
            $sis->access,
            new SqlAccessRepository($sis->sql),
            new SqlClassificationRepository($sis->sql),
            $sis->transactions,
            $sis->audit,
            $sis->clock,
            new ReviewProof($sis->dropCipher, $sis->clock)
        );
        $profile = ['id' => EntityId::generate()->value, 'code' => 'FICT', 'label' => 'Fictional repeat policy',
            'active' => true, 'levels' => [], 'repeat_credit' => 'highest_earned', 'repeat_gpa' => 'highest_grade',
            'transfer_gpa' => 'exclude', 'attempt_order' => 'academic_period'];
        $review = $publisher->review(0, [$profile], 'Fictional transcript calculation approval.');
        $publisher->confirm(
            new EntityId($review['operation_id']),
            0,
            [$profile],
            $review['reason'],
            $review['revision'],
            $review['review_token']
        );
        $level = EntityId::generate();
        $sis->sql->insert('sis_catalog_classifications', [
            'id' => $level->value,
            'kind' => 'academic_level',
            'code' => 'FICT.CALC',
            'title' => 'Fictional calculation level',
            'active' => 1,
        ]);
        $scope = [];
        if ($scoped) {
            $prior = $sis->workPursuits()->activePursuit($student);
            $program = EntityId::generate();
            $sis->sql->insert('sis_programs', ['id' => $program->value, 'code' => 'NEXT',
                'title' => 'Fictional later program']);
            $identity = $sis->admissions->student($student);
            $revision = hash('sha256', json_encode([$identity->id->value, $identity->personId->value,
                $identity->programId->value, $identity->entryTermId->value, $identity->active], JSON_THROW_ON_ERROR));
            $change = $sis->programAssignmentService()->reviewChange(
                $student,
                $program,
                $sis->term,
                $revision,
                'Fictional reviewed later program.'
            );
            $current = $sis->programAssignmentService()->changeProgram($student, $change['review_token']);
            $later = $sis->section();
            $enrollment = $sis->service->register($student, $later->id, true);
            $ledger = $sis->academicCredits();
            $grades = array_column($ledger->choices($student, $later->id, $enrollment->id)['items'], 'id', 'code');
            $grade = $ledger->review($student, $later->id, $enrollment->id, new EntityId($grades['B']), 0);
            $ledger->commit($student, $later->id, $grade['review_token']);
            $source = $sis->registration->enrollment($student, $first->id);
            $scope = ['prior_pursuit' => $prior->value, 'current_pursuit' => $current['assignment_id'],
                'prior_credit' => $sis->sql->one('sis_academic_credits', ['source_id' => $source->id->value])['id']];
        }
        return $scope + ['section' => $first->id->value,
            'course_code' => $sis->registration->course($first->courseId)->code,
            'calculation_profile' => $profile['id'], 'calculation_level' => $level->value,
            'checked_authority' => true];
    }
}
