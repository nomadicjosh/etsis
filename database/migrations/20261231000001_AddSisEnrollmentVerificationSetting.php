<?php

declare(strict_types=1);

use Qubus\Expressive\Migration\Migration;
use Qubus\Expressive\Schema\AlterTable;

/**
 * The institution's switch for student self-service enrollment verification letters (on by default) and an optional
 * plain-text note printed on each letter, such as how a third party can contact the registrar.
 */
final class AddSisEnrollmentVerificationSetting extends Migration
{
    public function up(): void
    {
        $schema = $this->schema();
        if (!$schema->hasTable('sis_institution_profile', clear: true)) {
            throw new LogicException('Create the institution profile first.');
        }
        $columns = $schema->getColumns('sis_institution_profile', clear: true);
        if (!in_array('enrollment_verification_enabled', $columns, true)) {
            $schema->alter('sis_institution_profile', self::enabled(...));
        }
        $columns = $schema->getColumns('sis_institution_profile', clear: true);
        if (!in_array('enrollment_verification_note', $columns, true)) {
            $schema->alter('sis_institution_profile', self::note(...));
        }
    }

    public static function enabled(AlterTable $t): void
    {
        $t->integer('enrollment_verification_enabled')->notNull()->defaultValue(1);
    }

    public static function note(AlterTable $t): void
    {
        $t->string('enrollment_verification_note', 2000);
    }

    public function down(): void
    {
        throw new LogicException('Keep the enrollment verification setting.');
    }
}
