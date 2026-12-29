<?php

declare(strict_types=1);

use Qubus\Expressive\Migration\Migration;
use Qubus\Expressive\Schema\CreateTable;

/**
 * Office review flags opened when admissions staff approve an answer correction after a recorded decision. The
 * decision itself is never changed here; the corrected answers and any "keep" reason are sealed working casework.
 */
final class CreateSisApplicationDecisionReviews extends Migration
{
    public function up(): void
    {
        if (!$this->schema()->hasTable('sis_application_decision_reviews', clear: true)) {
            $this->schema()->create('sis_application_decision_reviews', self::define(...));
        }
    }

    public static function define(CreateTable $t): void
    {
        $t->string('id', 26)->primary()->notNull();
        $t->string('application_id', 26)->notNull();
        $t->string('person_id', 26)->notNull();
        $t->string('decision_id', 26)->notNull();
        $t->string('status', 12)->notNull();
        $t->integer('version')->notNull();
        $t->string('opened_at', 20)->notNull();
        $t->string('resolved_at', 20);
        $t->text('sealed_data')->size('medium')->notNull();
        $t->index(['application_id', 'status', 'id'], 'sadr_app_status');
        $t->index(['application_id', 'decision_id'], 'sadr_app_decision');
        $t->foreign('application_id', 'sadr_app_fk')->references('sis_applications', 'id');
        $t->foreign('person_id', 'sadr_person_fk')->references('sis_persons', 'id');
    }

    public function down(): void
    {
        throw new LogicException('Preserve admissions decision review flags until approved retention/disposition.');
    }
}
