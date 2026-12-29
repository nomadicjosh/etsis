<?php

declare(strict_types=1);

use Qubus\Expressive\Migration\Adapter\ConnectionAwareMigrationAdapter;
use Qubus\Expressive\Migration\Migration;
use Qubus\Expressive\Schema\CreateTable;

/**
 * Team teaching. The section's own faculty account stays its primary instructor. This table lists the additional
 * instructors assigned to a section. A removal ends the row instead of deleting it, so who was assigned, by whom and
 * when stays on record. Existing sections keep their one instructor as primary; nothing needs converting.
 */
final class CreateSisSectionInstructors extends Migration
{
    public function up(): void
    {
        if (!$this->getAdapter() instanceof ConnectionAwareMigrationAdapter) {
            throw new LogicException('Section instructors require a database connection.');
        }
        if ($this->schema()->hasTable('sis_section_instructors', clear: true)) {
            return;
        }
        $this->schema()->create('sis_section_instructors', static function (CreateTable $t): void {
            $t->string('id', 26)->primary()->notNull();
            $t->string('section_id', 26)->notNull();
            $t->string('user_id', 36)->notNull();
            $t->string('person_id', 26)->notNull();
            $t->string('added_by', 36)->notNull();
            $t->string('added_at', 20)->notNull();
            $t->string('removed_by', 36);
            $t->string('removed_at', 20);
            $t->index(['section_id', 'removed_at'], 'ssi_section');
            $t->index(['user_id', 'section_id'], 'ssi_user');
            $t->index(['person_id', 'section_id'], 'ssi_person');
            $t->foreign('section_id', 'ssi_section_fk')->references('sis_sections', 'id');
            $t->foreign('user_id', 'ssi_user_fk')->references('users', 'user_id');
            $t->foreign('person_id', 'ssi_person_fk')->references('sis_persons', 'id');
        });
    }

    public function down(): void
    {
        throw new LogicException('Preserve recorded section instructor assignments.');
    }
}
