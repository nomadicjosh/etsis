<?php

declare(strict_types=1);

namespace Tests\Integration;

use DateTimeImmutable;
use Domain\Portal\Service\AidNextSteps;
use Domain\Portal\ValueObject\NextStepContext;
use Domain\Portal\ValueObject\NextSteps;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Persistence\Repository\SqlAidRepository;
use Infrastructure\Persistence\Repository\SqlSapOutcomeRepository;
use PHPUnit\Framework\TestCase;
use Tests\Support\AidFixture;

/** Aid offers and SAP notices in the portal's next steps, from fictional offers and notices only. */
final class AidNextStepsTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        require_once dirname(__DIR__) . '/Support/AidFixture.php';
    }

    public function testAnOfferedAidPackageIsADatedStepUntilTheStudentDecides(): void
    {
        $f = new AidFixture();
        $offer = $f->offer();
        $f->asOwner();
        $items = $this->steps($f)->collect($this->context($f));
        self::assertSame([[
            'area' => 'aid',
            'code' => 'aid_offer',
            'priority' => NextSteps::DEADLINE,
            'due' => ['on' => '2026-09-01'],
            'link' => '/portal/student/accounts/',
            'params' => ['title' => 'Fictional fall institutional aid', 'term' => $items[0]['params']['term']],
        ]], $items);
        self::assertNotSame('', $items[0]['params']['term']);

        $f->accept(new EntityId($offer['id']));
        $f->asOwner();
        self::assertSame([], $this->steps($f)->collect($this->context($f)));
    }

    public function testAnOfferPastItsResponseDateAsksTheStudentToContactTheOffice(): void
    {
        $f = new AidFixture();
        $f->offer();
        $f->g->sis->clock->time = new DateTimeImmutable('2026-09-02T09:00:00-07:00');
        $f->asOwner();
        $items = $this->steps($f)->collect($this->context($f));
        self::assertCount(1, $items);
        self::assertSame('aid_offer_expired', $items[0]['code']);
        self::assertSame(NextSteps::ACTION, $items[0]['priority']);
        self::assertNull($items[0]['due']);
    }

    public function testSapNoticesAreCountedWhileNeitherDeliveredNorAcknowledgedAndVoidedOnesAreLeftOut(): void
    {
        $f = new AidFixture();
        $f->asOwner();
        $other = EntityId::generate();
        $this->notice($f, $f->student, 'not_met', 1);
        $this->notice($f, $f->student, 'warning', 0);
        $this->notice($f, $f->student, 'voided', 1);
        $this->notice($f, $other, 'not_met', 1);
        $items = $this->steps($f)->collect($this->context($f));
        self::assertSame([[
            'area' => 'aid',
            'code' => 'sap_notice',
            'priority' => NextSteps::ACTION,
            'due' => null,
            'link' => '/portal/student/progress/',
            'params' => [],
        ]], $items);

        $this->notice($f, $f->student, 'probation', 1);
        $items = $this->steps($f)->collect($this->context($f));
        self::assertSame('sap_notices', $items[0]['code']);
        self::assertSame(['count' => 2], $items[0]['params']);
    }

    public function testAnotherPersonsOfferIsRefusedRatherThanShown(): void
    {
        $f = new AidFixture();
        $f->offer();
        $f->asOwner();
        $f->g->sis->access->actor = EntityId::generate();
        $this->expectException(AccessDeniedException::class);
        $this->steps($f)->collect($this->context($f));
    }

    private function steps(AidFixture $f): AidNextSteps
    {
        return new AidNextSteps(
            new SqlAidRepository($f->g->sis->sql),
            $f->service,
            new SqlSapOutcomeRepository($f->g->sis->sql),
        );
    }

    private function context(AidFixture $f): NextStepContext
    {
        $s = $f->g->sis;
        $person = $s->admissions->student($f->student)->personId;
        return new NextStepContext($s->access->actor, $person, [$f->student], $s->clock->now());
    }

    private function notice(AidFixture $f, EntityId $student, string $status, int $pending): void
    {
        $f->g->sis->sql->insert('sis_sap_outcomes', [
            'id' => EntityId::generate()->value,
            'version' => 1,
            'event_id' => EntityId::generate()->value,
            'source_hash' => str_repeat('a', 64),
            'student_id' => $student->value,
            'pursuit_id' => EntityId::generate()->value,
            'status' => $status,
            'notice_pending' => $pending,
        ]);
    }
}
