<?php

declare(strict_types=1);

use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Persistence\SqlRecords;
use Qubus\Expressive\Migration\Adapter\ConnectionAwareMigrationAdapter;
use Qubus\Expressive\Migration\Migration;
use Qubus\Expressive\Schema\CreateTable;

final class CreateSisAidEligibilityReviews extends Migration
{
    public static function reviews(CreateTable $table): void
    {
        $table->string('id', 26)->primary()->notNull();
        $table->integer('version')->notNull();
        $table->string('event_id', 26)->notNull();
        $table->string('source_hash', 64)->notNull();
        $table->string('student_id', 26)->notNull();
        $table->string('pursuit_id', 26)->notNull();
        $table->integer('year')->notNull();
        $table->string('period_id', 26)->notNull();
        $table->string('status', 24)->notNull();
        $table->index(['student_id', 'id'], 'fae_student_page');
        $table->unique(['pursuit_id', 'year', 'period_id'], 'fae_pursuit_year_term');
    }

    public function up(): void
    {
        if (!$this->schema()->hasTable('sis_aid_eligibility', clear: true)) {
            $this->schema()->create('sis_aid_eligibility', self::reviews(...));
        }
        $adapter = $this->getAdapter();
        if (!$adapter instanceof ConnectionAwareMigrationAdapter) {
            throw new LogicException('A database connection is required.');
        }
        $sql = new SqlRecords($adapter->connection()->queryBuilder());
        foreach (
            ['read' => 'Read restricted general federal aid eligibility reviews.',
            'decide' => 'Record, correct or void a reviewed general federal aid outcome.'] as $key => $description
        ) {
            $name = 'sis:aid:eligibility:' . $key;
            $permission = $sql->rows('sis_access_permissions', ['name' => $name], 1)[0] ?? null;
            if ($permission !== null && (int) $permission['is_system'] !== 1) {
                throw new LogicException('Aid eligibility authority conflicts with a custom permission.');
            }
            $id = $permission['id'] ?? EntityId::generate()->value;
            if ($permission === null) {
                $sql->insert('sis_access_permissions', [
                    'id' => $id, 'name' => $name, 'description' => $description, 'is_system' => 1,
                ]);
            }
            if ($sql->rows('sis_access_implications', ['ancestor_id' => $id, 'descendant_id' => $id], 1) === []) {
                $sql->insert('sis_access_implications', [
                    'id' => EntityId::generate()->value, 'ancestor_id' => $id, 'descendant_id' => $id,
                ]);
            }
        }
    }

    public function down(): void
    {
        throw new LogicException('Preserve general eligibility decisions and their original source evidence.');
    }
}
