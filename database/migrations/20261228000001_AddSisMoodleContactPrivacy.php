<?php

declare(strict_types=1);

use Qubus\Expressive\Migration\Migration;
use Qubus\Expressive\Schema\AlterTable;
use Qubus\Expressive\Schema\CreateTable;

/**
 * The institution's switch for hiding directory-restricted people's contact details in Moodle (on by default), and
 * one row per linked person recording whether their details should be hidden and whether Moodle has applied it.
 * No contact detail, restriction reason or office is stored.
 */
final class AddSisMoodleContactPrivacy extends Migration
{
    public function up(): void
    {
        $schema = $this->schema();
        if (!$schema->hasTable('sis_institution_profile', clear: true)) {
            throw new LogicException('Create the institution profile first.');
        }
        if (!$schema->hasTable('sis_moodle_contact_privacy', clear: true)) {
            $schema->create('sis_moodle_contact_privacy', self::privacy(...));
        }
        $columns = $schema->getColumns('sis_institution_profile', clear: true);
        if (!in_array('moodle_hide_restricted_contact', $columns, true)) {
            $schema->alter('sis_institution_profile', self::setting(...));
        }
    }

    public static function privacy(CreateTable $t): void
    {
        $t->string('id', 26)->primary()->notNull();
        $t->string('binding_id', 26)->notNull();
        $t->string('person_id', 26)->notNull();
        $t->string('moodle_user_id', 20)->notNull();
        $t->integer('hidden')->notNull()->defaultValue(0);
        $t->integer('version')->notNull()->defaultValue(1);
        $t->integer('applied_version')->notNull()->defaultValue(0);
        $t->integer('checked_at')->notNull();
        $t->integer('lease_until')->notNull()->defaultValue(0);
        $t->integer('attempts')->notNull()->defaultValue(0);
        $t->string('issue', 40);
        $t->unique(['binding_id', 'person_id'], 'smcp_person_unique');
        $t->index(['binding_id', 'checked_at'], 'smcp_checked');
        $t->index(['binding_id', 'lease_until'], 'smcp_pending');
    }

    public static function setting(AlterTable $t): void
    {
        $t->integer('moodle_hide_restricted_contact')->notNull()->defaultValue(1);
    }

    public function down(): void
    {
        throw new LogicException('Keep the Moodle contact privacy setting and its applied decisions.');
    }
}
