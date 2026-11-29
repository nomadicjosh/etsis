<?php

declare(strict_types=1);

use Qubus\Expressive\Migration\Migration;
use Qubus\Expressive\Schema\AlterTable;

final class AddSisBankPaymentIntent extends Migration
{
    public function up(): void
    {
        if (!in_array('provider_intent', $this->schema()->getColumns('sis_portal_payments', clear: true), true)) {
            $this->schema()->alter('sis_portal_payments', [self::class, 'intent']);
        }
    }

    public static function intent(AlterTable $t): void
    {
        $t->string('provider_intent', 191);
        $t->index(['provider_intent'], 'portal_payment_provider_intent');
    }

    public function down(): void
    {
        throw new LogicException('Preserve retained bank-payment routing and history.');
    }
}
