<?php

declare(strict_types=1);

use Qubus\Expressive\Migration\Migration;
use Qubus\Expressive\Schema\AlterTable;

/**
 * Plain scheduling facts beside each section's sealed waitlist state, written with the state on every waitlist
 * change: the earliest pending lottery draw or offer deadline, whether the policy offers seats and how many
 * recorded offers hold seats. The scheduled offer run uses them to skip sections with nothing due. Existing rows
 * keep NULL, which the run treats as due until it next verifies that section and records the facts. They are
 * support columns, not history.
 */
final class AddSisWaitlistOfferSchedule extends Migration
{
    public function up(): void
    {
        $schema = $this->schema();
        if (!$schema->hasTable('sis_waitlist_state', clear: true)) {
            throw new LogicException('Create the waitlist state table first.');
        }
        if (!in_array('next_due_at', $schema->getColumns('sis_waitlist_state', clear: true), true)) {
            $schema->alter('sis_waitlist_state', static function (AlterTable $t): void {
                $t->string('next_due_at', 20);
                $t->integer('timed_offers');
                $t->integer('held_offers');
            });
        }
    }

    public function down(): void
    {
        throw new LogicException('Keep the waitlist offer schedule columns; existing runs depend on them.');
    }
}
