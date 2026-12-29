<?php

declare(strict_types=1);

use Qubus\Expressive\Migration\Migration;
use Qubus\Expressive\Schema\CreateTable;

/**
 * Standing reviews after academic corrections.
 *
 * sis_standing_rechecks is a support queue: every change to a student's academic-credit projection adds one row in
 * the same transaction, and a background run later checks that student's GPA-based standing decisions. Rows are
 * removed once checked; they hold no academic facts.
 *
 * sis_standing_correction_reviews holds one office review item per decided standing period whose recorded GPA no
 * longer matches the corrected record. It is a reporting and work-list record, not a standing decision: a changed
 * standing is still recorded as a new decision in the student's standing history, and the original stays there.
 */
final class CreateSisStandingCorrectionReviews extends Migration
{
    public function up(): void
    {
        if (!$this->schema()->hasTable('sis_standing_rechecks', clear: true)) {
            $this->schema()->create('sis_standing_rechecks', self::rechecks(...));
        }
        if (!$this->schema()->hasTable('sis_standing_correction_reviews', clear: true)) {
            $this->schema()->create('sis_standing_correction_reviews', self::reviews(...));
        }
    }

    public static function rechecks(CreateTable $t): void
    {
        $t->string('id', 26)->primary()->notNull();
        $t->string('student_id', 26)->notNull();
        $t->integer('marked_at')->notNull();
        $t->index(['student_id', 'id'], 'ssrc_student');
        $t->foreign('student_id', 'ssrc_student_fk')->references('sis_students', 'id');
    }

    public static function reviews(CreateTable $t): void
    {
        $t->string('id', 26)->primary()->notNull();
        $t->string('student_id', 26)->notNull();
        $t->string('pursuit_id', 26)->notNull();
        $t->string('period_id', 26)->notNull();
        $t->string('decision_operation_id', 26)->notNull();
        $t->string('status', 12)->notNull();
        $t->integer('version')->notNull();
        $t->string('original_definition_id', 26)->notNull();
        $t->string('original_code', 32)->notNull();
        $t->string('original_title', 120)->notNull();
        $t->integer('original_quality_milli')->size('big')->notNull();
        $t->integer('original_credits_milli')->size('big')->notNull();
        $t->integer('baseline_quality_milli')->size('big');
        $t->integer('baseline_credits_milli')->size('big');
        $t->integer('corrected_quality_milli')->size('big');
        $t->integer('corrected_credits_milli')->size('big');
        $t->string('outcome', 16)->notNull();
        $t->string('outcome_definition_id', 26);
        $t->string('outcome_code', 32);
        $t->string('outcome_title', 120);
        $t->integer('policy_version')->notNull();
        $t->string('gpa_basis', 12)->notNull();
        $t->string('term_code', 80);
        $t->string('calculated_on', 10)->notNull();
        $t->integer('opened_at')->notNull();
        $t->integer('refreshed_at')->notNull();
        $t->integer('resolved_at');
        $t->string('resolved_by', 26);
        $t->string('resolution_operation_id', 26);
        $t->string('resolved_definition_id', 26);
        $t->string('resolved_code', 32);
        $t->string('resolved_title', 120);
        $t->text('reason_ciphertext');
        $t->index(['status', 'opened_at', 'id'], 'sscr_status');
        $t->index(['pursuit_id', 'period_id', 'id'], 'sscr_period');
        $t->index(['student_id', 'id'], 'sscr_student');
        $t->foreign('student_id', 'sscr_student_fk')->references('sis_students', 'id');
        $t->foreign('pursuit_id', 'sscr_pursuit_fk')->references('sis_student_programs', 'id');
    }

    public function down(): void
    {
        throw new LogicException('Standing correction reviews are institutional work records; keep their tables.');
    }
}
