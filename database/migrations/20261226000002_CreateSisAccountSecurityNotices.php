<?php

declare(strict_types=1);

use Qubus\Expressive\Migration\Migration;
use Qubus\Expressive\Schema\CreateTable;

final class CreateSisAccountSecurityNotices extends Migration
{
    public function up(): void
    {
        if (!$this->schema()->hasTable('sis_account_security_notices', clear: true)) {
            $this->schema()->create('sis_account_security_notices', self::notices(...));
        }
    }

    public static function notices(CreateTable $t): void
    {
        $t->string('id', 26)->primary()->notNull();
        $t->string('user_id', 36)->notNull();
        $t->string('kind', 24)->notNull();
        $t->string('change_ref', 64)->notNull();
        $t->integer('version')->notNull();
        $t->string('state', 16)->notNull();
        $t->string('attempt_id', 26)->notNull();
        $t->integer('due_at')->notNull();
        $t->integer('lease_until')->notNull();
        $t->integer('created_at')->notNull();
        $t->text('sealed_notice')->notNull();
        $t->unique(['user_id', 'kind', 'change_ref'], 'asn_change_unique');
        $t->index(['state', 'due_at', 'id'], 'asn_due');
        $t->index(['created_at', 'id'], 'asn_age');
    }

    public function down(): void
    {
        throw new LogicException('Explicitly dispose of pending account security notices first.');
    }
}
