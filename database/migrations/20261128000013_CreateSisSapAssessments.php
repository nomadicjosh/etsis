<?php

declare(strict_types=1);

use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Persistence\SqlRecords;
use Qubus\Expressive\Migration\Adapter\ConnectionAwareMigrationAdapter;
use Qubus\Expressive\Migration\Migration;
use Qubus\Expressive\Schema\CreateTable;

final class CreateSisSapAssessments extends Migration
{
    public function up(): void
    {
        if (!$this->schema()->hasTable('sis_sap_assessments', clear: true)) {
            $this->schema()->create('sis_sap_assessments', [self::class, 'assessments']);
        }
        $adapter = $this->getAdapter();
        if (!($adapter instanceof ConnectionAwareMigrationAdapter)) {
            throw new LogicException('A database connection is required.');
        }
        $sql = new SqlRecords($adapter->connection()->queryBuilder());
        foreach (
            ['read' => 'Read private SAP assessments.', 'manage' => 'Publish institutional SAP policies.',
            'evaluate' => 'Record and correct documented SAP measurements.'] as $key => $description
        ) {
            $name = 'sis:aid:sap:' . $key;
            $p = $sql->rows('sis_access_permissions', ['name' => $name], 1)[0] ?? null;
            if ($p !== null && (int) $p['is_system'] !== 1) {
                throw new LogicException('SAP authority conflicts with a custom permission.');
            }
            $id = $p['id'] ?? EntityId::generate()->value;
            if ($p === null) {
                $sql->insert('sis_access_permissions', [
                'id' => $id, 'name' => $name, 'description' => $description, 'is_system' => 1,
                ]);
            }
            if ($sql->rows('sis_access_implications', ['ancestor_id' => $id, 'descendant_id' => $id], 1) === []) {
                $sql->insert('sis_access_implications', ['id' => EntityId::generate()->value,
                    'ancestor_id' => $id, 'descendant_id' => $id]);
            }
        }
    }
    public static function assessments(CreateTable $t): void
    {
        $t->string('id', 26)->primary()->notNull();
        $t->integer('version')->notNull();
        $t->string('event_id', 26)->notNull();
        $t->string('source_hash', 64)->notNull();
        $t->string('kind', 16)->notNull()->index();
        $t->string('name', 120)->notNull();
        $t->string('program_id', 26)->notNull()->index();
        $t->string('term_id', 26)->index();
        $t->integer('active')->notNull();
        $t->string('student_id', 26)->index();
    }
    public function down(): void
    {
        throw new LogicException('Preserve SAP publications and student assessments.');
    }
}
