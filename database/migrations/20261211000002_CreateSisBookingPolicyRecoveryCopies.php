<?php

declare(strict_types=1);

use Qubus\Expressive\Migration\Migration;
use Qubus\Expressive\Schema\CreateTable;

final class CreateSisBookingPolicyRecoveryCopies extends Migration
{
    public function up(): void
    {
        $this->schema()->create('sis_booking_policy_recovery_copies', static function (CreateTable $table): void {
            $table->string('id', 26)->primary()->notNull();
            $table->integer('revision')->notNull()->unique('sbpr_revision');
            $table->text('sealed_data')->size('medium')->notNull();
        });
    }

    public function down(): void
    {
        throw new LogicException('Preserve retained booking policy recovery copies.');
    }
}
