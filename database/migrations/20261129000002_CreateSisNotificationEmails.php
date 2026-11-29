<?php

declare(strict_types=1);

use Qubus\Expressive\Migration\Migration;
use Qubus\Expressive\Schema\CreateTable;

final class CreateSisNotificationEmails extends Migration
{
    public function up(): void
    {
        if (!$this->schema()->hasTable('sis_notification_email_preferences', clear: true)) {
            $this->schema()->create('sis_notification_email_preferences', self::preferences(...));
        }
        if (!$this->schema()->hasTable('sis_notification_emails', clear: true)) {
            $this->schema()->create('sis_notification_emails', self::jobs(...));
        }
    }

    public static function preferences(CreateTable $t): void
    {
        $t->string('id', 26)->primary()->notNull();
        $t->string('owner_user_id', 26)->notNull();
        $t->integer('version')->notNull();
        $t->integer('enabled')->notNull();
        $t->text('sealed_binding');
    }

    public static function jobs(CreateTable $t): void
    {
        $t->string('id', 26)->primary()->notNull();
        $t->string('person_id', 26)->notNull();
        $t->string('owner_user_id', 26)->notNull();
        $t->string('source_kind', 16)->notNull();
        $t->string('notice_id', 26)->notNull();
        $t->integer('notice_revision')->notNull();
        $t->integer('consent_version')->notNull();
        $t->integer('version')->notNull();
        $t->string('state', 16)->notNull();
        $t->string('attempt_id', 26)->notNull();
        $t->integer('due_at')->notNull();
        $t->integer('lease_until')->notNull();
        $t->unique(['source_kind', 'notice_id'], 'sne_notice_unique');
        $t->index(['state', 'due_at', 'id'], 'email_due');
        $t->index(['person_id', 'owner_user_id', 'id'], 'email_owner');
    }

    public function down(): void
    {
        throw new LogicException('Explicitly dispose of notification email consent and pending delivery first.');
    }
}
