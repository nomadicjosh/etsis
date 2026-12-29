<?php

declare(strict_types=1);

use Qubus\Expressive\Migration\Migration;
use Qubus\Expressive\Schema\AlterTable;

/**
 * Team teaching. A published offering records its additional instructors alongside the primary instructor, so
 * schedule conflict checks, advisor teaching calendars and Moodle teacher access follow what was published. The new
 * column stays empty for every earlier publication, which had no additional instructors.
 */
final class AddSisSectionVersionInstructors extends Migration
{
    public function up(): void
    {
        $columns = $this->schema()->getColumns('sis_section_versions', clear: true);
        if (in_array('additional_instructors', $columns, true)) {
            return;
        }
        $this->schema()->alter('sis_section_versions', static function (AlterTable $t): void {
            $t->text('additional_instructors');
        });
    }

    public function down(): void
    {
        throw new LogicException('Preserve retained offering instructors and verified history.');
    }
}
