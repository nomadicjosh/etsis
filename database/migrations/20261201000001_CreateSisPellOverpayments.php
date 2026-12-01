<?php

declare(strict_types=1);

use Qubus\Expressive\Migration\Migration;
use Qubus\Expressive\Schema\CreateTable;

use function Codefy\Framework\Helpers\trans;

final class CreateSisPellOverpayments extends Migration
{
    public static function assessments(CreateTable $table): void
    {
        $table->string('id', 26)->primary()->notNull();
        $table->string('student_id', 26)->notNull();
        $table->integer('year')->notNull();
        $table->integer('version')->notNull();
        $table->string('event_id', 26)->notNull();
        $table->string('source_hash', 64)->notNull();
        $table->string('status', 24)->notNull();
        $table->unique(['student_id', 'year'], 'pell_overpayment_year');
        $table->index(['student_id', 'id'], 'pell_overpayment_student');
    }

    public function up(): void
    {
        if (!$this->schema()->hasTable('sis_pell_overpayments', clear: true)) {
            $this->schema()->create('sis_pell_overpayments', self::assessments(...));
        }
    }

    public function down(): void
    {
        throw new LogicException(trans('Preserve Pell overpayment assessments and their original evidence.'));
    }
}
