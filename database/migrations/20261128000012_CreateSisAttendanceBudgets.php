<?php

declare(strict_types=1);

use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Persistence\SqlRecords;
use Qubus\Expressive\Migration\Adapter\ConnectionAwareMigrationAdapter;
use Qubus\Expressive\Migration\Migration;
use Qubus\Expressive\Schema\CreateTable;

final class CreateSisAttendanceBudgets extends Migration
{
    public function up(): void
    {
        if (!$this->schema()->hasTable('sis_attendance_budgets', clear: true)) {
            $this->schema()->create('sis_attendance_budgets', [self::class, 'budgets']);
        }
        $adapter = $this->getAdapter();
        if (!($adapter instanceof ConnectionAwareMigrationAdapter)) {
            throw new LogicException('A database connection is required.');
        }
        $sql = new SqlRecords($adapter->connection()->queryBuilder());
        foreach (
            ['read' => 'Read private attendance cost estimates.', 'manage' => 'Publish standard term cost budgets.',
            'assign' => 'Assign, adjust and withdraw student cost budgets.'] as $key => $description
        ) {
            $name = 'sis:aid:costs:' . $key;
            $p = $sql->rows('sis_access_permissions', ['name' => $name], 1)[0] ?? null;
            if ($p !== null && (int) $p['is_system'] !== 1) {
                throw new LogicException('Cost budget authority conflicts with a custom permission.');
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
    public static function budgets(CreateTable $t): void
    {
        $t->string('id', 26)->primary()->notNull();
        $t->integer('version')->notNull();
        $t->string('event_id', 26)->notNull();
        $t->string('source_hash', 64)->notNull();
        $t->string('kind', 16)->notNull()->index();
        $t->string('name', 120)->notNull();
        $t->integer('year')->notNull();
        $t->string('term_id', 26)->notNull()->index();
        $t->string('currency', 3)->notNull();
        $t->integer('active')->notNull();
        $t->string('account_id', 26)->index();
        $t->string('student_id', 26)->index();
    }
    public function down(): void
    {
        throw new LogicException('Preserve budget publications and student cost decisions.');
    }
}
