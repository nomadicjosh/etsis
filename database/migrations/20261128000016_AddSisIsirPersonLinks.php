<?php

declare(strict_types=1);

use Qubus\Expressive\Migration\Migration;
use Qubus\Expressive\Schema\AlterTable;
use Qubus\Expressive\Schema\CreateTable;

final class AddSisIsirPersonLinks extends Migration
{
    public function up(): void
    {
        if (!$this->schema()->hasTable('sis_isir_person_links', clear: true)) {
            $this->schema()->create('sis_isir_person_links', self::links(...));
        }
        if (!in_array('people_indexed', $this->schema()->getColumns('sis_isir_applications', clear: true), true)) {
            $this->schema()->alter('sis_isir_applications', self::marker(...));
        }
    }

    public static function links(CreateTable $t): void
    {
        $t->string('id', 26)->primary()->notNull();
        $t->string('application_id', 26)->notNull()->index();
        $t->string('person_id', 26)->notNull()->index();
        $t->unique(['application_id', 'person_id'], 'isir_application_person');
    }

    public static function marker(AlterTable $t): void
    {
        $t->integer('people_indexed')->notNull()->defaultValue(0);
        $t->index(['people_indexed', 'id'], 'isir_people_index_ready');
    }

    public function down(): void
    {
        throw new LogicException('Preserve retained ISIR person lineage and rebuildable coordination indexes.');
    }
}
