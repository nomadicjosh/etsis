<?php

declare(strict_types=1);

use Qubus\Expressive\Migration\Migration;
use Qubus\Expressive\Schema\AlterTable;
use Qubus\Expressive\Schema\CreateTable;

/**
 * Remembered sign-in browsers for new-browser security notices, and the institution's switches for the newer notice
 * kinds. A remembered browser is only a keyed hash of a random browser token and the account, with first and last
 * sign-in times: no IP address, user agent or session identifier is stored.
 */
final class AddSisSignInBrowsers extends Migration
{
    public function up(): void
    {
        $schema = $this->schema();
        if (!$schema->hasTable('sis_institution_profile', clear: true)) {
            throw new LogicException('Create the institution profile first.');
        }
        if (!$schema->hasTable('sis_sign_in_browsers', clear: true)) {
            $schema->create('sis_sign_in_browsers', self::browsers(...));
        }
        if (!$schema->hasTable('sis_sign_in_browser_accounts', clear: true)) {
            $schema->create('sis_sign_in_browser_accounts', self::accounts(...));
        }
        if (!in_array('notify_new_browser', $schema->getColumns('sis_institution_profile', clear: true), true)) {
            $schema->alter('sis_institution_profile', self::switches(...));
        }
    }

    public static function browsers(CreateTable $t): void
    {
        $t->string('id', 26)->primary()->notNull();
        $t->string('user_id', 36)->notNull();
        $t->string('browser_hash', 64)->notNull();
        $t->integer('first_seen_at')->notNull();
        $t->integer('last_seen_at')->notNull();
        $t->unique(['user_id', 'browser_hash'], 'sib_browser_unique');
        $t->index(['user_id', 'last_seen_at', 'id'], 'sib_account_age');
        $t->index(['last_seen_at', 'id'], 'sib_age');
    }

    /** Marks an account whose browsers are remembered, so its first remembered sign-in sends no notice. */
    public static function accounts(CreateTable $t): void
    {
        $t->string('user_id', 36)->primary()->notNull();
        $t->integer('remembered_since')->notNull();
    }

    public static function switches(AlterTable $t): void
    {
        $t->integer('notify_new_browser')->notNull()->defaultValue(1);
        $t->integer('notify_sign_in_access')->notNull()->defaultValue(1);
    }

    public function down(): void
    {
        throw new LogicException('Keep remembered sign-in browsers and the notice settings.');
    }
}
