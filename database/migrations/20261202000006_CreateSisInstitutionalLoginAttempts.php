<?php

declare(strict_types=1);

use Qubus\Expressive\Migration\Migration;
use Qubus\Expressive\Schema\CreateTable;

final class CreateSisInstitutionalLoginAttempts extends Migration
{
    public function up(): void
    {
        if (!$this->schema()->hasTable('sis_sso_attempts', true)) {
            $this->schema()->create('sis_sso_attempts', self::attempts(...));
        }
    }

    public static function attempts(CreateTable $t): void
    {
        $t->string('id', 26)->primary()->notNull();
        $t->string('settings_id', 26)->notNull();
        $t->string('provider', 16)->notNull();
        $t->string('state_hash', 64)->notNull()->unique('sso_attempt_state_uq');
        $t->string('browser_hash', 64)->notNull()->unique('sso_attempt_browser_uq');
        $t->string('issued_at', 32)->notNull();
        $t->string('expires_at', 32)->notNull();
        $t->integer('consumed')->notNull()->defaultValue(0);
        $t->text('protected_data')->notNull();
        $t->foreign('settings_id', 'sso_attempt_settings_fk')->references('sis_sso_settings', 'id');
        $t->index(['expires_at', 'id'], 'sso_attempt_expiry_idx');
    }

    public function down(): void
    {
        throw new LogicException('Explicitly cancel pending institutional attempts before retiring their storage.');
    }
}
