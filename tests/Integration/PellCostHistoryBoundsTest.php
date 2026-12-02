<?php

declare(strict_types=1);

namespace Tests\Integration;

use Domain\Shared\ValueObject\EntityId;
use PHPUnit\Framework\TestCase;
use Tests\Support\LessThanHalfCostFixture;

final class PellCostHistoryBoundsTest extends TestCase
{
    public function testFortyRealPeerCasesArePagedAndVerifiedAndOverflowCannotAuthorizeAnotherInclusion(): void
    {
        require_once dirname(__DIR__) . '/Support/LessThanHalfCostFixture.php';
        $f = new LessThanHalfCostFixture();
        $a = $f->release->f;
        for ($i = 0; $i < 40; ++$i) {
            $term = $f->term('FICT.BOUND.' . $i, '2027-08-15', '2027-12-20');
            $input = $f->input(false);
            $input['period_id'] = $term->value;
            $input['outcome'] = $input['pell_review']['outcome'] = 'follow_up';
            $a->save(input: $input);
        }
        $id = new EntityId($a->save(input: $f->input())['id']);
        $r = $a->service->show($id);
        self::assertCount(40, $r['definition']['pell_review']['cost_review']['less_half']['history']['institution']);
        self::assertTrue($r['sources_current']);
        $overflow = $f->term('FICT.OVERFLOW', '2028-01-05', '2028-05-20');
        $input = $f->input(false);
        $input['period_id'] = $overflow->value;
        $input['outcome'] = $input['pell_review']['outcome'] = 'follow_up';
        $a->save(input: $input);
        self::assertFalse($a->service->show($id)['sources_current']);
        $before = $a->sap->sap->aid->g->sis->sql->rows('sis_history_events');
        try {
            $a->save($id, 1, $f->input());
            self::fail('An incomplete bounded institutional inventory was accepted.');
        } catch (\InvalidArgumentException) {
            self::assertSame($before, $a->sap->sap->aid->g->sis->sql->rows('sis_history_events'));
        }
    }
}
