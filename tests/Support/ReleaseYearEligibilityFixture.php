<?php

declare(strict_types=1);

namespace Tests\Support;

use Domain\Aid\ValueObject\PellReview;
use Domain\Shared\ValueObject\EntityId;

/** Recorded SAP/notice, matched actual-year ISIR and genuine eligibility actions; no money or agency acceptance. */
final class ReleaseYearEligibilityFixture
{
    public EligibilityFixture $f;

    public function __construct()
    {
        require_once __DIR__ . '/EligibilityFixture.php';
        require_once __DIR__ . '/SapAssessmentFixture.php';
        require_once __DIR__ . '/SapOutcomeFixture.php';
        $assessment = new SapAssessmentFixture(new \DateTimeImmutable('2027-08-01T12:00:00+00:00'));
        $sap = new SapOutcomeFixture($assessment, array_replace($assessment->assessment(), [
            'evaluated_on' => '2027-08-01',
        ]), nextPeriod: [
            'code' => 'FICT.2728.FALL', 'starts_on' => '2027-08-15',
            'ends_on' => '2027-12-20', 'add_drop_ends_on' => '2027-09-01',
        ]);
        $decision = array_replace($sap->decision(), ['occurred_on' => '2027-08-01']);
        $saved = $sap->save(null, 0, $decision);
        $notice = $sap->service->show(new EntityId($saved['id']))['summary']['notice_id'];
        $sap->save(new EntityId($saved['id']), 1, [
            'kind' => 'delivery', 'notice_id' => $notice, 'channel' => 'email', 'matches_notice' => true,
            'reference' => 'FICTIONAL.2728.ACTUAL.NOTICE.DELIVERY', 'occurred_on' => '2027-08-01',
        ]);
        $this->f = new EligibilityFixture($sap, self::flags(), 2027);
    }

    public static function flags(): array
    {
        return ['eligible' => 'Y', 'maximum' => '1', 'minimum' => '', 'iasg' => '', 'cfh' => '', 'version' => '1.0'];
    }

    public function input(bool $pell = true): array
    {
        $input = $this->f->input();
        foreach ($input['findings'] as &$finding) {
            $finding['reviewed_on'] = '2027-08-01';
        }
        unset($finding);
        if ($pell) {
            $input['pell_review'] = ['findings' => array_fill_keys(PellReview::CHECKS, [
                'status' => 'satisfied', 'reviewed_on' => '2027-08-01', 'reference' => 'FICTIONAL.PRIVATE.2728.PELL',
            ]), 'leu_milli' => 100000, 'outcome' => 'clear', 'qualified' => true,
                'cost_review' => null, 'scheduled_review' => null, 'term_review' => null, 'payment_review' => null];
        }
        return $input;
    }

    public function laterSource(): void
    {
        $s = IsirFixture::source(2);
        $s['year'] = 2027;
        $s['processed_on'] = '2027-07-31';
        $s['pell'] = self::flags();
        $this->f->isir->receive($s);
        $this->f->decide('reviewed', 'reviewed');
    }
}
