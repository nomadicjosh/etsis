<?php

declare(strict_types=1);

use Qubus\Expressive\Migration\Migration;
use Qubus\Expressive\Schema\CreateTable;

/**
 * Delivery records for the email reminder sent the day before an advising appointment. One row per appointment
 * revision, so a rescheduled appointment gets a new reminder and a repeated run never sends a second one. The rows
 * hold routing and delivery state only, never the message, and are discarded thirty days after they were queued.
 */
final class CreateSisAdvisingAppointmentReminders extends Migration
{
    public function up(): void
    {
        if (!$this->schema()->hasTable('sis_advising_appointment_reminders', clear: true)) {
            $this->schema()->create('sis_advising_appointment_reminders', self::define(...));
        }
    }

    public static function define(CreateTable $t): void
    {
        $t->string('id', 26)->primary()->notNull();
        $t->string('appointment_id', 26)->notNull();
        $t->string('student_id', 26)->notNull();
        $t->integer('appointment_version')->notNull();
        $t->string('starts_at', 20)->notNull();
        $t->string('state', 12)->notNull();
        $t->integer('version')->notNull();
        $t->string('attempt_id', 26)->notNull();
        $t->integer('lease_until')->notNull();
        $t->integer('created_at')->notNull();
        $t->integer('finished_at');
        $t->unique(['appointment_id', 'appointment_version'], 'saar_revision');
        $t->index(['state', 'starts_at', 'id'], 'saar_due');
        $t->index(['student_id'], 'saar_student');
        $t->index(['created_at', 'id'], 'saar_age');
        $t->foreign('appointment_id', 'saar_appointment_fk')->references('sis_advising_appointments', 'id');
        $t->foreign('student_id', 'saar_student_fk')->references('sis_students', 'id');
    }

    public function down(): void
    {
        throw new LogicException('Let advising appointment reminder records expire before removing their table.');
    }
}
