<?php

declare(strict_types=1);

namespace Tests\Integration;

use Domain\Registration\Waitlist\SectionWaitlist;
use Domain\Registration\Waitlist\WaitlistLedger;
use Domain\Registration\Waitlist\WaitlistPolicy;
use Domain\Shared\ValueObject\EntityId;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Support\WorkflowRecoveryFixture;

/**
 * Scheduled seat offers under contention and process loss: competing offer runs, a registration racing a staged
 * offer and an interrupted run. The same fictional scenarios run on SQLite and opted-in native storage.
 */
final class WaitlistOfferContentionTest extends TestCase
{
    private WorkflowRecoveryFixture $fixture;

    protected function setUp(): void
    {
        if (DIRECTORY_SEPARATOR === '\\') {
            self::markTestSkipped('The process-loss checks require POSIX signals.');
        }
        require_once dirname(__DIR__) . '/Support/WorkflowRecoveryFixture.php';
        $this->fixture = new WorkflowRecoveryFixture();
    }

    protected function tearDown(): void
    {
        if (isset($this->fixture)) {
            $this->fixture->close();
        }
    }

    public static function competingOutcomes(): array
    {
        return ['first run commits' => [true], 'first run dies' => [false]];
    }

    private function join(EntityId $student, EntityId $section): string
    {
        $service = $this->fixture->sis->waitlists();
        $r = $service->review($student, $section, 'requested', true, null);
        return $service->confirm(
            $student,
            $section,
            new EntityId($r['operation_id']),
            $r['action'],
            true,
            $r['revision'],
            $r['review_token'],
            $r['reason'],
        )['entry_id'];
    }

    private function drop(EntityId $student, EntityId $section): void
    {
        $drops = $this->fixture->sis->drops;
        $r = $drops->review($student, $section);
        $drops->commit(
            $student,
            $section,
            new EntityId($r['enrollment_id']),
            $r['version'],
            new EntityId($r['operation_id']),
            $r['revision'],
            $r['effective_on'],
        );
    }

    /**
     * A section of $capacity seats with a timed-offer policy and $waiting requests; every seat is then freed.
     *
     * @return array{0:\Domain\Registration\Section,1:list<string>}
     */
    private function openSection(int $capacity, int $waiting): array
    {
        $s = $this->fixture->sis;
        $section = $s->section(capacity: $capacity);
        $fillers = [];
        for ($i = 0; $i < $capacity; $i++) {
            $fillers[] = $filler = $s->student($s->user());
            $s->service->register($filler->id, $section->id, true);
        }
        $waitlists = $s->waitlists();
        $review = $waitlists->reviewPolicy(
            $section->id,
            new WaitlistPolicy(true, 100, WaitlistPolicy::TIMED_OFFER, 24)->describe(),
            $waitlists->policy($section->id)['version'],
            'Fictional contention policy.',
        );
        $waitlists->confirmPolicy(
            $section->id,
            new EntityId($review['operation_id']),
            $review['policy'],
            $review['version'],
            $review['reason'],
            $review['review_token'],
        );
        $entries = [];
        for ($i = 0; $i < $waiting; $i++) {
            $entries[] = $this->join($s->student($s->user())->id, $section->id);
        }
        foreach ($fillers as $filler) {
            $this->drop($filler->id, $section->id);
        }
        return [$section, $entries];
    }

    private function root(EntityId $section): SectionWaitlist
    {
        return $this->fixture->sis->waitlistLedger()->load($section, WaitlistLedger::budget());
    }

    /** Offers went exactly to the first $count waiting requests, each with one private notice. */
    private function offeredOnce(EntityId $section, array $entries, int $count): void
    {
        $root = $this->root($section);
        $offered = array_keys($root->offers());
        sort($offered);
        $expected = array_slice($entries, 0, $count);
        sort($expected);
        self::assertSame($expected, $offered);
        self::assertSame($entries, array_column($root->active(), 'id'));
        foreach ($entries as $index => $entry) {
            $notices = $this->fixture->sis->sql->rows('sis_registration_updates', ['entry_id' => $entry]);
            self::assertSame($index < $count ? ['offered'] : [], array_column($notices, 'status'));
        }
    }

    /** A rerun after the competitors records nothing further. */
    private function rerunRecordsNothing(): void
    {
        $history = \EventStoreFixture::historyDigest($this->fixture->sis->sql);
        $rerun = $this->fixture->sis->waitlistOffers()->sweep(10);
        self::assertSame(0, $rerun['offered'] + $rerun['expired'] + $rerun['drawn'] + $rerun['unavailable']);
        self::assertSame($history, \EventStoreFixture::historyDigest($this->fixture->sis->sql));
    }

    /** A worker's outcome; SQLite may refuse a competing write upgrade, which the parent then retries. */
    private function outcome(int $worker): array
    {
        $result = $this->fixture->result($worker);
        if ($result['state'] === 'retryable_storage_conflict') {
            return ['state' => 'retried', 'result' => $this->fixture->sis->waitlistOffers()->sweep(10)];
        }
        self::assertSame('accepted', $result['state']);
        return $result;
    }

    #[DataProvider('competingOutcomes')]
    public function testCompetingScheduledRunsOfferEachOpenSeatOnce(bool $committed): void
    {
        $r = $this->fixture;
        [$section, $entries] = $this->openSection(2, 5);
        $before = $r->facts();
        $first = $r->start('waitlist_sweep', ['limit' => 10], 'waitlist.sweep_staged');
        $r->send($first, 'go');
        $r->await($first, 'staged');
        // Staged offers stay invisible to every other connection until the section commits.
        self::assertSame($before, $r->facts());
        $second = $r->start('waitlist_sweep', ['limit' => 10]);
        $r->send($second, 'go');
        $r->await($second, 'running');
        $r->awaitLock($second);
        if ($committed) {
            $r->send($first, 'continue');
            self::assertSame(2, $this->outcome($first)['result']['offered']);
        } else {
            $r->kill($first);
        }
        $two = $this->outcome($second);
        if ($two['state'] === 'accepted') {
            self::assertSame($committed ? 0 : 2, $two['result']['offered']);
        }
        $this->offeredOnce($section->id, $entries, 2);
        $this->rerunRecordsNothing();
    }

    #[DataProvider('competingOutcomes')]
    public function testARegistrationRacingAStagedOfferCannotTakeTheHeldSeat(bool $committed): void
    {
        $r = $this->fixture;
        $s = $r->sis;
        [$section, $entries] = $this->openSection(1, 3);
        $outsider = $s->student($s->user());
        $first = $r->start('waitlist_sweep', ['limit' => 10], 'waitlist.sweep_staged');
        $r->send($first, 'go');
        $r->await($first, 'staged');
        $second = $r->start('register', ['student' => $outsider->id->value, 'section' => $section->id->value]);
        $r->send($second, 'go');
        $r->await($second, 'running');
        $r->awaitLock($second);
        if ($committed) {
            $r->send($first, 'continue');
            self::assertSame(1, $this->outcome($first)['result']['offered']);
        } else {
            $r->kill($first);
        }
        // Whether the offer committed or died, the waiting requests come first: the outsider never registers.
        self::assertContains($r->result($second)['state'], ['rejected', 'retryable_storage_conflict']);
        self::assertNull($s->registration->enrollment($outsider->id, $section->id));
        self::assertSame(0, $s->registration->sectionCount($section->id));
        if (!$committed) {
            self::assertSame([], $this->root($section->id)->offers());
            self::assertSame(1, $s->waitlistOffers()->sweep(10)['offered']);
        }
        $this->offeredOnce($section->id, $entries, 1);
        $this->rerunRecordsNothing();
    }

    public function testAnInterruptedRunKeepsCommittedSectionsAndTheNextRunFinishesTheRest(): void
    {
        $r = $this->fixture;
        $sections = [];
        for ($i = 0; $i < 3; $i++) {
            $sections[] = $this->openSection(1, 2);
        }
        usort($sections, static fn(array $a, array $b): int => strcmp($a[0]->id->value, $b[0]->id->value));
        // The run commits the first section in identity order, then dies inside the second.
        $worker = $r->start('waitlist_sweep', ['limit' => 1, 'pause_section' => 2], 'waitlist.sweep_staged');
        $r->send($worker, 'go');
        $r->await($worker, 'staged');
        $r->kill($worker);
        $this->offeredOnce($sections[0][0]->id, $sections[0][1], 1);
        foreach ([1, 2] as $later) {
            $this->offeredOnce($sections[$later][0]->id, $sections[$later][1], 0);
        }
        $next = $r->sis->waitlistOffers()->sweep(1);
        self::assertSame(2, $next['offered']);
        // The committed first section's offer holds its only seat, so only the other two had work due.
        self::assertSame(2, $next['sections']);
        foreach ($sections as [$section, $entries]) {
            $this->offeredOnce($section->id, $entries, 1);
        }
        $this->rerunRecordsNothing();
    }

    public function testTwoFullRunsAtOnceAcrossManySectionsOfferEachSectionOnce(): void
    {
        $r = $this->fixture;
        $sections = [];
        for ($i = 0; $i < 12; $i++) {
            $sections[] = $this->openSection(1, 2);
        }
        $first = $r->start('waitlist_sweep', ['limit' => 5]);
        $second = $r->start('waitlist_sweep', ['limit' => 5]);
        $r->send($first, 'go');
        $r->send($second, 'go');
        $one = $this->outcome($first);
        $two = $this->outcome($second);
        $offered = $one['result']['offered'] + $two['result']['offered'];
        self::assertSame(12, $offered);
        self::assertSame(0, $one['result']['unavailable'] + $two['result']['unavailable']);
        foreach ($sections as [$section, $entries]) {
            $this->offeredOnce($section->id, $entries, 1);
        }
        $this->rerunRecordsNothing();
    }
}
