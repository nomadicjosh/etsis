<?php

declare(strict_types=1);

use Qubus\Expressive\Migration\Migration;
use Qubus\Expressive\Schema\CreateTable;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Persistence\SqlRecords;
use Infrastructure\Persistence\PortableTransactions;
use Qubus\Expressive\Migration\Adapter\ConnectionAwareMigrationAdapter;

final class CreateSisEnrollmentAgreements extends Migration
{
    public function up(): void
    {
        foreach (
            ['sis_agreement_templates' => 'templates', 'sis_student_agreements' => 'agreements',
            'sis_agreement_documents' => 'documents'] as $name => $method
        ) {
            if (!$this->schema()->hasTable($name, clear: true)) {
                $this->schema()->create($name, [self::class, $method]);
            }
        }
        $adapter = $this->getAdapter();
        if (!$adapter instanceof ConnectionAwareMigrationAdapter) {
            throw new LogicException('Agreement permission setup requires a database connection.');
        }
        $db = $adapter->connection()->queryBuilder();
        $sql = new SqlRecords($db);
        PortableTransactions::run($db, static function () use ($sql): void {
            foreach (
                ['sis:agreements:read' => 'Read assigned enrollment agreements and retained copies.',
                'sis:agreements:manage' => 'Assign and withdraw enrollment agreement requirements.',
                'sis:agreements:publish' => 'Publish and retire enrollment agreement terms.'] as $name => $description
            ) {
                $existing = $sql->rows('sis_access_permissions', ['name' => $name], 1)[0] ?? null;
                if ($existing !== null && (int) $existing['is_system'] !== 1) {
                    throw new LogicException('Conflicting agreement permission.');
                }
                if ($existing === null) {
                    $id = EntityId::generate()->value;
                    $sql->insert('sis_access_permissions', ['id' => $id,
                    'name' => $name, 'description' => $description, 'is_system' => 1]);
                } else {
                    $id = $existing['id'];
                }
                if ($sql->rows('sis_access_implications', ['ancestor_id' => $id, 'descendant_id' => $id], 1) === []) {
                    $sql->insert('sis_access_implications', ['id' => EntityId::generate()->value,
                    'ancestor_id' => $id, 'descendant_id' => $id]);
                }
            }
        });
    }

    private static function head(CreateTable $t): void
    {
        $t->string('id', 26)->primary()->notNull();
        $t->integer('version')->notNull();
        $t->string('event_id', 26)->notNull();
        $t->string('source_hash', 64)->notNull();
    }

    public static function templates(CreateTable $t): void
    {
        self::head($t);
        $t->string('title', 191)->notNull();
    }

    public static function agreements(CreateTable $t): void
    {
        self::head($t);
        $t->string('student_id', 26)->notNull();
        $t->string('person_id', 26)->notNull();
        $t->string('term_id', 26)->notNull();
        $t->string('template_id', 26)->notNull();
        $t->string('status', 16)->notNull();
        $t->index(['student_id', 'id'], 'agreement_student_page');
    }

    public static function documents(CreateTable $t): void
    {
        $t->string('id', 26)->primary()->notNull();
        $t->string('agreement_id', 26)->notNull();
        $t->string('kind', 4)->notNull();
        $t->integer('part')->notNull();
        $t->text('ciphertext')->notNull();
        $t->unique(['agreement_id', 'kind', 'part'], 'agreement_document_part');
    }

    public function down(): void
    {
        throw new LogicException('Preserve published agreements, signatures and original document copies.');
    }
}
