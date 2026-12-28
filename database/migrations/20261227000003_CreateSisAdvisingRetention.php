<?php

declare(strict_types=1);

use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Persistence\PortableTransactions;
use Infrastructure\Persistence\SqlRecords;
use Qubus\Expressive\Migration\Adapter\ConnectionAwareMigrationAdapter;
use Qubus\Expressive\Migration\Migration;
use Qubus\Expressive\Schema\CreateTable;

/**
 * Advising record retention: the institution's retention period, a review queue of students whose advising working
 * records are past it, per-student legal holds and the decisions staff made. Nothing here deletes a record; deletion
 * happens only after a reviewed staff approval. The two duties are protected and granted to no role.
 */
final class CreateSisAdvisingRetention extends Migration
{
    public const string POLICY = '00000000000000000000000000';
    private const array PERMISSIONS = [
        'sis:advising:retention' => 'Set the advising record retention period and approve deleting advising records.',
        'sis:advising:legal-hold' => 'Place and release legal holds on a student\'s advising records.',
    ];

    public function up(): void
    {
        $schema = $this->schema();
        foreach (['sis_advising_checkins', 'sis_advising_appointments', 'sis_enrollments'] as $required) {
            if (!$schema->hasTable($required, clear: true)) {
                throw new LogicException('Create the advising and enrollment tables first.');
            }
        }
        $tables = [
            'sis_advising_retention_policy' => self::policy(...),
            'sis_advising_legal_holds' => self::holds(...),
            'sis_advising_retention_queue' => self::queue(...),
            'sis_advising_retention_decisions' => self::decisions(...),
        ];
        foreach ($tables as $table => $define) {
            if (!$schema->hasTable($table, clear: true)) {
                $schema->create($table, $define);
            }
        }
        $adapter = $this->getAdapter();
        if (!$adapter instanceof ConnectionAwareMigrationAdapter) {
            throw new LogicException('Advising record retention requires a database connection.');
        }
        $db = $adapter->connection()->queryBuilder();
        $sql = new SqlRecords($db);
        PortableTransactions::run($db, static function () use ($sql): void {
            if ($sql->rows('sis_advising_retention_policy', ['id' => self::POLICY], 1) === []) {
                // The approved default: five years after the student's last enrollment.
                $sql->insert('sis_advising_retention_policy', ['id' => self::POLICY, 'years' => 5, 'version' => 1,
                    'updated_by' => null, 'updated_at' => 0, 'scan_after' => null]);
            }
            $sql->lock('sis_access_state', '00000000000000000000000000', 'id');
            foreach (self::PERMISSIONS as $name => $description) {
                $permission = $sql->rows('sis_access_permissions', ['name' => $name], 1)[0] ?? null;
                if ($permission !== null && (int) $permission['is_system'] !== 1) {
                    throw new LogicException('Advising retention authority conflicts with a custom permission.');
                }
                if ($permission !== null) {
                    continue;
                }
                $id = EntityId::generate()->value;
                $sql->insert('sis_access_permissions', ['id' => $id, 'name' => $name, 'description' => $description,
                    'is_system' => 1]);
                $sql->insert('sis_access_implications', ['id' => EntityId::generate()->value,
                    'ancestor_id' => $id, 'descendant_id' => $id]);
            }
        });
    }

    /** One row: years after the last enrollment, its version and where the background scan continues. */
    public static function policy(CreateTable $t): void
    {
        $t->string('id', 26)->primary()->notNull();
        $t->integer('years')->notNull();
        $t->integer('version')->notNull();
        $t->string('updated_by', 36);
        $t->integer('updated_at')->notNull();
        $t->string('scan_after', 26);
    }

    /** A legal hold pauses deletion of one student's advising records. Reasons are sealed. */
    public static function holds(CreateTable $t): void
    {
        $t->string('id', 26)->primary()->notNull();
        $t->string('student_id', 26)->notNull();
        $t->string('state', 12)->notNull();
        $t->integer('version')->notNull();
        $t->string('placed_by', 36)->notNull();
        $t->integer('placed_at')->notNull();
        $t->text('sealed_reason')->notNull();
        $t->string('released_by', 36);
        $t->integer('released_at');
        $t->string('release_operation', 26);
        $t->text('sealed_release');
        $t->index(['student_id', 'state'], 'salh_student');
        $t->index(['state', 'placed_at', 'id'], 'salh_page');
        $t->foreign('student_id', 'salh_student_fk')->references('sis_students', 'id');
    }

    /** Working queue: students whose advising records are past retention, with counts but never content. */
    public static function queue(CreateTable $t): void
    {
        $t->string('id', 26)->primary()->notNull();
        $t->string('student_id', 26)->notNull()->unique('sarq_student');
        $t->string('state', 12)->notNull();
        $t->integer('version')->notNull();
        $t->string('last_enrolled_on', 10);
        $t->string('latest_record_on', 10)->notNull();
        $t->string('eligible_on', 10)->notNull();
        $t->string('earliest_on', 10)->notNull();
        $t->integer('checkins')->notNull();
        $t->integer('appointments')->notNull();
        $t->integer('updates')->notNull();
        $t->integer('queued_at')->notNull();
        $t->string('keep_until', 10);
        $t->index(['state', 'eligible_on', 'id'], 'sarq_page');
        $t->foreign('student_id', 'sarq_student_fk')->references('sis_students', 'id');
    }

    /**
     * One row per accepted decision: deletion (the disposition record) or keeping records longer. Types, counts and
     * the date range only; the reason is sealed. Support data, not academic history.
     */
    public static function decisions(CreateTable $t): void
    {
        $t->string('id', 26)->primary()->notNull();
        $t->string('queue_id', 26)->notNull();
        $t->string('student_id', 26)->notNull();
        $t->string('action', 12)->notNull();
        $t->string('actor_id', 36)->notNull();
        $t->integer('queue_version')->notNull();
        $t->integer('decided_at')->notNull();
        $t->integer('checkins')->notNull();
        $t->integer('appointments')->notNull();
        $t->integer('updates')->notNull();
        $t->string('earliest_on', 10)->notNull();
        $t->string('latest_record_on', 10)->notNull();
        $t->string('last_enrolled_on', 10);
        $t->integer('keep_years')->notNull();
        $t->integer('policy_years')->notNull();
        $t->text('sealed_reason')->notNull();
        $t->index(['student_id', 'action', 'decided_at'], 'sard_student');
    }

    public function down(): void
    {
        throw new LogicException('Keep advising retention decisions, legal holds and their authority.');
    }
}
