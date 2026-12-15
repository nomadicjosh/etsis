<?php

declare(strict_types=1);

use Infrastructure\Persistence\Migration\GradebookTables;
use Qubus\Expressive\Migration\Migration;

final class AddSisGradebookEnrollmentScope extends Migration
{
    public function up(): void
    {
        $schema = $this->schema();
        $tables = [
            'sis_scores' => GradebookTables::scores(...),
            'sis_attendance' => GradebookTables::attendance(...),
        ];
        foreach ($tables as $name => $definition) {
            $archive = $name . '_unassigned';
            if ($schema->hasTable($name, clear: true)) {
                if (in_array('enrollment_id', $schema->getColumns($name, clear: true), true)) {
                    continue;
                }
                if ($schema->hasTable($archive, clear: true)) {
                    throw new LogicException('An unassigned gradebook archive already exists. Verify both sources.');
                }
                // Student and section alone cannot establish which attempt earned a historical mark.
                $schema->renameTable($name, $archive);
            }
            if (!$schema->hasTable($archive, clear: true)) {
                throw new LogicException('The original gradebook table is missing. Verify the upgrade source.');
            }
            $schema->create($name, $definition);
        }
    }

    public function down(): void
    {
        throw new LogicException('Preserve attempt-specific marks and any unassigned earlier records.');
    }
}
