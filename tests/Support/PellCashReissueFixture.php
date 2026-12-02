<?php

declare(strict_types=1);

namespace Tests\Support;

use Domain\Aid\ValueObject\PellCashReissueRules;
use Domain\Shared\ValueObject\EntityId;

final class PellCashReissueFixture
{
    public PellCashRestorationFixture $bank;

    public function __construct(string $method = 'eft', int $restored = 5000)
    {
        require_once __DIR__ . '/PellCashRestorationFixture.php';
        require_once __DIR__ . '/PellCashPaymentFixture.php';
        $cash = new PellCashPaymentFixture();
        $input = $cash->input();
        $input['method'] = $method;
        $saved = $cash->confirm($cash->review($input), $input);
        $this->bank = new PellCashRestorationFixture($cash, new EntityId($saved['id']));
        if ($restored > 0) {
            $input = $this->bank->input($restored);
            $this->bank->confirm($this->bank->review($input), $input);
        }
    }

    public function input(
        int $minor = 5000,
        string $reference = 'FICTIONAL.ACTUAL.REISSUE.01',
        ?EntityId $previous = null
    ): array {
        $cash = $this->bank->f;
        $id = $previous ?? $this->bank->payment;
        $input = $cash->input($minor, $reference);
        $input['reissue'] = ['payment_id' => $id->value, 'version' => $cash->ledger->load($id)['version'],
            'qualifications' => array_fill_keys(PellCashReissueRules::QUALIFICATIONS, true)];
        return $input;
    }

    public function confirm(array $review, array $input): array
    {
        $a = $review['proposal']['action'];
        return $this->bank->f->confirm($review, $input, version: $a['award_version'], position: $a['account_position']);
    }
}
