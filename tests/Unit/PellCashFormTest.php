<?php

declare(strict_types=1);

namespace Tests\Unit;

use Application\Aid\PellCashForm;
use PHPUnit\Framework\TestCase;

final class PellCashFormTest extends TestCase
{
    public function testMalformedNestedCashSourcesRemainAbsentFromExceptionArguments(): void
    {
        $previous = ini_get('zend.exception_ignore_args');
        ini_set('zend.exception_ignore_args', '0');
        try {
            foreach (['credits', 'charges', 'cash_payments', 'lots'] as $group) {
                $input = ['credits' => [], 'charges' => [], 'cash_payments' => [], 'lots' => [],
                    'reference' => 'FICTIONAL.PRIVATE.POSITION.SENTINEL', 'qualifications' => []];
                $input[$group] = [['id' => '00000000000000000000000001',
                    'private_unexpected' => 'FICTIONAL.PRIVATE.NESTED.SENTINEL']];
                try {
                    PellCashForm::cash($input);
                    self::fail('Malformed nested private cash evidence was accepted.');
                } catch (\InvalidArgumentException $error) {
                    $trace = json_encode($error->getTrace(), JSON_THROW_ON_ERROR);
                    self::assertStringNotContainsString('FICTIONAL.PRIVATE.NESTED.SENTINEL', $trace);
                    self::assertStringNotContainsString('FICTIONAL.PRIVATE.POSITION.SENTINEL', $trace);
                }
            }
        } finally {
            ini_set('zend.exception_ignore_args', $previous);
        }
    }
}
