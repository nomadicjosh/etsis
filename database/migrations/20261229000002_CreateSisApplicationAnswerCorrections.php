<?php

declare(strict_types=1);

use Qubus\Expressive\Migration\Migration;
use Qubus\Expressive\Schema\CreateTable;

/**
 * Applicant requests to correct one submitted application answer. The proposal, reason and office reply are
 * sealed working casework; an approved correction is recorded through the protected answer history, never here.
 */
final class CreateSisApplicationAnswerCorrections extends Migration
{
    public function up(): void
    {
        if (!$this->schema()->hasTable('sis_application_answer_corrections', clear: true)) {
            $this->schema()->create('sis_application_answer_corrections', self::define(...));
        }
    }

    public static function define(CreateTable $t): void
    {
        $t->string('id', 26)->primary()->notNull();
        $t->string('application_id', 26)->notNull();
        $t->string('person_id', 26)->notNull();
        $t->string('owner_user_id', 26)->notNull();
        $t->string('field_key', 40)->notNull();
        $t->string('status', 12)->notNull();
        $t->integer('version')->notNull();
        $t->string('created_at', 20)->notNull();
        $t->string('resolved_at', 20);
        $t->text('sealed_data')->size('medium')->notNull();
        $t->index(['application_id', 'status', 'id'], 'saac_app_page');
        $t->index(['application_id', 'field_key', 'status'], 'saac_open_field');
        $t->foreign('application_id', 'saac_app_fk')->references('sis_applications', 'id');
        $t->foreign('person_id', 'saac_person_fk')->references('sis_persons', 'id');
    }

    public function down(): void
    {
        throw new LogicException('Preserve applicant answer correction requests until approved retention/disposition.');
    }
}
