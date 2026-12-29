<?php

declare(strict_types=1);

use Infrastructure\Persistence\PortableTransactions;
use Infrastructure\Persistence\SqlRecords;
use Qubus\Expressive\Migration\Adapter\ConnectionAwareMigrationAdapter;
use Qubus\Expressive\Migration\Migration;
use Qubus\Expressive\Schema\CreateTable;

/**
 * Uploaded document retention review: the institution's periods (years after the admissions decision for applicants
 * who never enrolled, and years after the last enrollment for students), a review list of people whose uploaded
 * documents are past those periods, and the decisions staff made. Nothing here deletes a document; removal happens
 * only after a reviewed staff approval, through the existing document disposal worker. The existing protected
 * document retention duty governs it, so no permission is added.
 */
final class CreateSisDocumentRetentionReview extends Migration
{
    public const string POLICY = '00000000000000000000000000';

    public function up(): void
    {
        $schema = $this->schema();
        foreach (['sis_admission_documents', 'sis_applications', 'sis_enrollments', 'sis_terms'] as $required) {
            if (!$schema->hasTable($required, clear: true)) {
                throw new LogicException('Create the admissions document and enrollment tables first.');
            }
        }
        $tables = [
            'sis_document_retention_policy' => self::policy(...),
            'sis_document_retention_queue' => self::queue(...),
            'sis_document_retention_decisions' => self::decisions(...),
        ];
        foreach ($tables as $table => $define) {
            if (!$schema->hasTable($table, clear: true)) {
                $schema->create($table, $define);
            }
        }
        $adapter = $this->getAdapter();
        if (!$adapter instanceof ConnectionAwareMigrationAdapter) {
            throw new LogicException('Document retention review requires a database connection.');
        }
        $db = $adapter->connection()->queryBuilder();
        $sql = new SqlRecords($db);
        PortableTransactions::run($db, static function () use ($sql): void {
            if ($sql->rows('sis_document_retention_policy', ['id' => self::POLICY], 1) === []) {
                // The approved defaults: three years after the decision for applicants who never enrolled, five
                // years after the last enrollment for students.
                $sql->insert('sis_document_retention_policy', ['id' => self::POLICY, 'applicant_years' => 3,
                    'student_years' => 5, 'version' => 1, 'updated_by' => null, 'updated_at' => 0,
                    'scan_after' => null]);
            }
        });
    }

    /** One row: both periods, their version and where the background scan continues. */
    public static function policy(CreateTable $t): void
    {
        $t->string('id', 26)->primary()->notNull();
        $t->integer('applicant_years')->notNull();
        $t->integer('student_years')->notNull();
        $t->integer('version')->notNull();
        $t->string('updated_by', 36);
        $t->integer('updated_at')->notNull();
        $t->string('scan_after', 26);
    }

    /** Working list: people whose uploaded documents are past retention, with dates and counts but no file details. */
    public static function queue(CreateTable $t): void
    {
        $t->string('id', 26)->primary()->notNull();
        $t->string('person_id', 26)->notNull()->unique('sdrq_person');
        $t->string('state', 12)->notNull();
        $t->integer('version')->notNull();
        $t->string('basis', 12)->notNull();
        $t->string('last_enrolled_on', 10);
        $t->string('decided_on', 10);
        $t->string('latest_upload_on', 10)->notNull();
        $t->string('earliest_upload_on', 10)->notNull();
        $t->string('eligible_on', 10)->notNull();
        $t->integer('documents')->notNull();
        $t->integer('removable')->notNull();
        $t->integer('queued_at')->notNull();
        $t->string('keep_until', 10);
        $t->index(['state', 'eligible_on', 'id'], 'sdrq_page');
        $t->foreign('person_id', 'sdrq_person_fk')->references('sis_persons', 'id');
    }

    /**
     * One row per accepted decision: removal (the disposition record) or keeping documents longer. Counts, dates
     * and the periods in force only; the reason is sealed. Support data, not admissions or academic history.
     */
    public static function decisions(CreateTable $t): void
    {
        $t->string('id', 26)->primary()->notNull();
        $t->string('queue_id', 26)->notNull();
        $t->string('person_id', 26)->notNull();
        $t->string('action', 12)->notNull();
        $t->string('actor_id', 36)->notNull();
        $t->integer('queue_version')->notNull();
        $t->integer('decided_at')->notNull();
        $t->string('basis', 12)->notNull();
        $t->integer('documents')->notNull();
        $t->integer('removed')->notNull();
        $t->string('earliest_upload_on', 10)->notNull();
        $t->string('latest_upload_on', 10)->notNull();
        $t->string('last_enrolled_on', 10);
        $t->string('decided_on', 10);
        $t->integer('keep_years')->notNull();
        $t->integer('applicant_years')->notNull();
        $t->integer('student_years')->notNull();
        $t->text('sealed_reason')->notNull();
        $t->index(['person_id', 'action', 'decided_at'], 'sdrd_person');
    }

    public function down(): void
    {
        throw new LogicException('Keep document retention decisions and the institution\'s retention periods.');
    }
}
