<?php

declare(strict_types=1);

namespace Tests\Integration;

use DateTimeImmutable;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Exception\ValidationException;
use Domain\Shared\ValueObject\DateRange;
use Domain\Shared\ValueObject\EntityId;
use Domain\Student\Restriction;
use Domain\Transcript\Service\TranscriptDocumentRenderer;
use Domain\Transcript\Service\TranscriptFulfillmentService;
use Domain\Transcript\Service\TranscriptReleasePolicyService;
use Domain\Transcript\ValueObject\TranscriptHoldRelease;
use Domain\Transcript\ValueObject\TranscriptHoldRules;
use Domain\Transcript\ValueObject\TranscriptStandingPresentation;
use Infrastructure\Persistence\Repository\SqlAccessRepository;
use Infrastructure\Persistence\Repository\SqlTranscriptReleasePolicyRepository;
use PHPUnit\Framework\TestCase;
use TranscriptFixture;

/** Institution-selected hold rules for official transcripts, with fictional students, holds and balances. */
final class TranscriptReleaseHoldTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        require_once dirname(__DIR__) . '/Support/TranscriptFixture.php';
    }

    private function renderer(): TranscriptDocumentRenderer
    {
        $renderer = $this->createStub(TranscriptDocumentRenderer::class);
        $renderer->method('html')->willReturn('<p>Fictional protected transcript</p>');
        $renderer->method('pdf')->willReturn('%PDF-1.4 Fictional protected transcript');
        return $renderer;
    }

    private function policies(TranscriptFixture $t): TranscriptReleasePolicyService
    {
        return new TranscriptReleasePolicyService(
            new SqlTranscriptReleasePolicyRepository($t->sis->sql, $t->campus->cipher),
            $t->sis->access,
            new SqlAccessRepository($t->sis->sql),
            $t->sis->transactions,
            $t->sis->audit,
            new \Infrastructure\Persistence\Repository\SqlStudentStandingRepository($t->sis->sql),
        );
    }

    /** @param list<string> $codes */
    private function rules(TranscriptFixture $t, array $codes = [], ?array $limit = null): void
    {
        $current = $this->policies($t)->current();
        $this->policies($t)->save(
            $current['revision'],
            [],
            false,
            null,
            new TranscriptStandingPresentation(),
            new TranscriptHoldRules($codes, $limit),
        );
    }

    private function hold(TranscriptFixture $t, EntityId $request, string $code): EntityId
    {
        $student = new EntityId($t->repository->request($request)['student_id']);
        $id = EntityId::generate();
        $t->sis->restrictions()->create(new Restriction(
            $id,
            $t->sis->admissions->student($student)->personId,
            $code,
            10,
            new DateRange(new DateTimeImmutable($t->sis->clock->now()->modify('-2 days')->format('Y-m-d'))),
        ), 'Fictional private library note.', $t->sis->office);
        return $id;
    }

    /** A genuine fictional charge on the request's student account. */
    private function charge(TranscriptFixture $t, EntityId $request, int $minor, string $currency = 'USD'): void
    {
        $student = new EntityId($t->repository->request($request)['student_id']);
        // One account per student and term, so each charge gets its own fictional term.
        $term = $t->sis->sql->one('sis_terms', ['id' => $t->sis->term->value]);
        $term['id'] = EntityId::generate()->value;
        $term['code'] = 'FICT' . strtoupper(bin2hex(random_bytes(3)));
        $t->sis->sql->insert('sis_terms', $term);
        $account = $t->sis->finance()->open($student, new EntityId($term['id']), $currency)->aggregateId();
        $t->sis->finance()->post(
            $account,
            EntityId::generate(),
            \Domain\Finance\Enum\EntryType::Charge,
            new \Domain\Finance\ValueObject\Money($minor, $currency),
            $t->sis->accounts->get($account)->playhead(),
            'Fictional library fine.',
        );
    }

    /** @return array{0:array<string,mixed>,1:EntityId} */
    private function review(TranscriptFulfillmentService $service, EntityId $request): array
    {
        $review = $service->review($request);
        return [$review, new EntityId($review['operation_id'])];
    }

    public function testABlockingHoldStopsPreparationUntilStaffReleaseItWithAReason(): void
    {
        $t = new TranscriptFixture();
        $request = $t->request();
        $this->rules($t, ['lib']);
        $hold = $this->hold($t, $request, 'LIB');
        $service = $t->service($this->renderer());
        [$review, $document] = $this->review($service, $request);

        self::assertSame(
            [['rule' => 'hold', 'hold_id' => $hold->value, 'code' => 'LIB', 'office' => 'Fictional Registrar']],
            $review['release_holds'],
        );
        try {
            $service->prepare($request, $document, $review['revision'], true, $review['review_token']);
            self::fail('A held official transcript was prepared.');
        } catch (ValidationException $error) {
            self::assertSame('release_holds', $error->errors[0]['field']);
        }
        self::assertSame([], $t->sis->sql->rows('sis_transcript_documents'));

        $release = new TranscriptHoldRelease('Fictional approval from the library director.');
        $saved = $service->prepare(
            $request,
            $document,
            $review['revision'],
            true,
            $review['review_token'],
            holdRelease: $release,
        );
        // A retry with the same reason returns the same document; another reason is a different request.
        self::assertSame($saved, $service->prepare(
            $request,
            $document,
            $review['revision'],
            true,
            $review['review_token'],
            holdRelease: $release,
        ));
        $this->expectException(ConcurrentModificationException::class);
        try {
            $service->prepare($request, $document, $review['revision'], true, $review['review_token']);
        } finally {
            $view = $service->view($request, $document);
            self::assertSame(
                'Fictional approval from the library director.',
                $view['preparation_holds']['release_reason'],
            );
            self::assertSame('LIB', $view['preparation_holds']['holds'][0]['code']);
            self::assertContains('transcript.release_hold_overridden', array_column(
                $t->sis->sql->rows('sis_audit'),
                'action',
            ));
        }
    }

    public function testANonBlockingHoldAndUnconfiguredRulesHoldNothing(): void
    {
        $t = new TranscriptFixture();
        $request = $t->request();
        $this->hold($t, $request, 'LIB');
        $service = $t->service($this->renderer());
        [$review] = $this->review($service, $request);
        self::assertSame([], $review['release_holds']);

        $this->rules($t, ['BUS']);
        [$review, $document] = $this->review($service, $request);
        self::assertSame([], $review['release_holds']);
        try {
            $service->prepare(
                $request,
                $document,
                $review['revision'],
                true,
                $review['review_token'],
                holdRelease: new TranscriptHoldRelease('Nothing needs releasing.'),
            );
            self::fail('A release reason was recorded when nothing held the transcript.');
        } catch (ValidationException $error) {
            self::assertSame('hold_release_reason', $error->errors[0]['field']);
            self::assertSame([], $t->sis->sql->rows('sis_transcript_documents'));
        }
        $service->prepare($request, $document, $review['revision'], true, $review['review_token']);
        self::assertSame('ready', $t->repository->request($request)['status']);
    }

    public function testAHoldPlacedBetweenPreparationAndDeliveryStopsDelivery(): void
    {
        $t = new TranscriptFixture();
        $request = $t->request();
        $this->rules($t, ['LIB']);
        $service = $t->service($this->renderer());
        [$review, $document] = $this->review($service, $request);
        $saved = $service->prepare($request, $document, $review['revision'], true, $review['review_token']);
        $at = $t->sis->clock->now();
        $delivery = $service->reviewDelivery($request, $document, $saved['prepared_version'], $at, 'Fictional pickup.');
        self::assertSame([], $delivery['release_holds']);

        $this->hold($t, $request, 'LIB');
        try {
            $service->deliver(
                $request,
                $document,
                new EntityId($delivery['operation_id']),
                $saved['prepared_version'],
                $at,
                'Fictional pickup.',
                $delivery['review_token'],
            );
            self::fail('Delivery ignored a hold placed after its review.');
        } catch (ConcurrentModificationException | ValidationException) {
            self::assertSame([], $t->sis->sql->rows('sis_transcript_deliveries'));
        }
        $held = $service->reviewDelivery($request, $document, $saved['prepared_version'], $at, 'Fictional pickup.');
        self::assertSame('hold', $held['release_holds'][0]['rule']);
        try {
            $service->deliver(
                $request,
                $document,
                new EntityId($held['operation_id']),
                $saved['prepared_version'],
                $at,
                'Fictional pickup.',
                $held['review_token'],
            );
            self::fail('A held transcript was delivered without a release.');
        } catch (ValidationException $error) {
            self::assertSame('release_holds', $error->errors[0]['field']);
        }
        $release = new TranscriptHoldRelease('Fictional registrar approval for pickup.');
        $released = $service->reviewDelivery(
            $request,
            $document,
            $saved['prepared_version'],
            $at,
            'Fictional pickup.',
            holdRelease: $release,
        );
        $operation = new EntityId($released['operation_id']);
        $result = $service->deliver(
            $request,
            $document,
            $operation,
            $saved['prepared_version'],
            $at,
            'Fictional pickup.',
            $released['review_token'],
            holdRelease: $release,
        );
        self::assertSame('fulfilled', $result['status']);
        self::assertSame($result, $service->delivered(
            $request,
            $document,
            $operation,
            $saved['prepared_version'],
            $at,
            'Fictional pickup.',
            holdRelease: $release,
        ));
        self::assertSame(
            'Fictional registrar approval for pickup.',
            $service->view($request, $document)['delivery_holds']['release_reason'],
        );
    }

    public function testRemovingTheHoldLetsTheRequestContinueWithoutAutomaticDelivery(): void
    {
        $t = new TranscriptFixture();
        $request = $t->request();
        $this->rules($t, ['LIB']);
        $hold = $this->hold($t, $request, 'LIB');
        $service = $t->service($this->renderer());
        self::assertNotSame([], $this->review($service, $request)[0]['release_holds']);

        $view = $t->sis->restrictions()->view($hold);
        $t->sis->restrictions()->end(
            $hold,
            $t->sis->clock->now()->modify('-1 day'),
            $view['revision'],
            EntityId::generate(),
            'Fictional library return.',
        );
        self::assertSame('pending', $t->repository->request($request)['status']);
        [$review, $document] = $this->review($service, $request);
        self::assertSame([], $review['release_holds']);
        $service->prepare($request, $document, $review['revision'], true, $review['review_token']);
        self::assertSame('ready', $t->repository->request($request)['status']);
    }

    public function testTheBalanceRuleHoldsOnlyAboveTheLimitInItsCurrency(): void
    {
        $t = new TranscriptFixture();
        $request = $t->request();
        $this->charge($t, $request, 10000);
        $this->charge($t, $request, 700, 'CAD');
        $service = $t->service($this->renderer());
        foreach (
            [
                [['amount_minor' => 10000, 'currency' => 'USD'], []],
                [['amount_minor' => 9999, 'currency' => 'USD'], ['balance']],
                [['amount_minor' => 700, 'currency' => 'CAD'], []],
                [['amount_minor' => 699, 'currency' => 'CAD'], ['balance']],
                [['amount_minor' => 0, 'currency' => 'EUR'], []],
                [null, []],
            ] as [$limit, $expected]
        ) {
            $this->rules($t, [], $limit);
            $holds = $this->review($service, $request)[0]['release_holds'];
            self::assertSame($expected, array_column($holds, 'rule'), json_encode($limit));
        }
        $this->rules($t, [], ['amount_minor' => 5000, 'currency' => 'USD']);
        self::assertSame(
            [['rule' => 'balance', 'due_minor' => 10000, 'limit_minor' => 5000, 'currency' => 'USD']],
            $this->review($service, $request)[0]['release_holds'],
        );
    }

    public function testTheOwnerSeesWhomToContactButNoCodeNoteOrAmount(): void
    {
        $t = new TranscriptFixture();
        $request = $t->request();
        $this->rules($t, ['LIB'], ['amount_minor' => 0, 'currency' => 'USD']);
        $this->hold($t, $request, 'LIB');
        $this->charge($t, $request, 10000);
        $student = new EntityId($t->repository->request($request)['student_id']);
        $staff = $t->sis->access->actor;
        $t->sis->access->actor = $t->sis->admissions->person($t->sis->admissions->student($student)->personId)
            ->ownerUserId;
        $t->sis->access->staff = false;
        try {
            $row = $t->campus->service->transcriptRequest($request);
            $page = $t->campus->service->ownerTranscripts();
        } finally {
            $t->sis->access->actor = $staff;
            $t->sis->access->staff = true;
        }
        $expected = [['rule' => 'hold', 'office' => 'Fictional Registrar'], ['rule' => 'balance', 'office' => null]];
        self::assertSame($expected, $row['on_hold']);
        self::assertSame($expected, $page['items'][0]['on_hold']);
        $text = json_encode([$row, $page], JSON_THROW_ON_ERROR);
        foreach (['LIB', 'Fictional private library note.', '10000', 'hold_id'] as $private) {
            self::assertStringNotContainsString($private, $text);
        }
    }

    public function testUnofficialRecordsAndFinishedRequestsAreNeverHeld(): void
    {
        $t = new TranscriptFixture();
        $request = $t->request();
        $student = new EntityId($t->repository->request($request)['student_id']);
        $this->rules($t, ['LIB'], ['amount_minor' => 0, 'currency' => 'USD']);
        $this->hold($t, $request, 'LIB');
        $service = $t->service($this->renderer());
        $this->charge($t, $request, 10000);
        self::assertNotSame('', $service->unofficial($student, true, false));
        $t->sis->sql->update('sis_transcript_requests', ['status' => 'cancelled'], ['id' => $request->value]);
        self::assertSame([], $t->campus->service->transcriptRequest($request)['on_hold']);
    }

    public function testEarlierDecisionsKeepTheRulesTheyWereMadeUnder(): void
    {
        $t = new TranscriptFixture();
        $request = $t->request();
        $this->rules($t, ['LIB']);
        $this->hold($t, $request, 'LIB');
        $service = $t->service($this->renderer());
        [$review, $document] = $this->review($service, $request);
        $service->prepare(
            $request,
            $document,
            $review['revision'],
            true,
            $review['review_token'],
            holdRelease: new TranscriptHoldRelease('Fictional approval.'),
        );
        $before = $service->view($request, $document)['preparation_holds'];
        // Today's rules no longer list the code; the retained decision still names what held it.
        $this->rules($t);
        self::assertSame($before, $service->view($request, $document)['preparation_holds']);
        self::assertSame('LIB', $before['holds'][0]['code']);
    }

    public function testHoldRulesNeedThePolicyDutyAndRejectInvalidValues(): void
    {
        $t = new TranscriptFixture();
        foreach (
            [
                fn() => new TranscriptHoldRules(array_map(static fn(int $i): string => 'C' . $i, range(1, 31))),
                fn() => new TranscriptHoldRules(['LIB', ' lib ']),
                fn() => new TranscriptHoldRules([str_repeat('X', 23)]),
                fn() => new TranscriptHoldRules([], ['amount_minor' => -1, 'currency' => 'USD']),
                fn() => new TranscriptHoldRules([], ['amount_minor' => 1, 'currency' => 'usd']),
                fn() => new TranscriptHoldRelease(''),
                fn() => new TranscriptHoldRelease(str_repeat('x', 501)),
            ] as $invalid
        ) {
            try {
                $invalid();
                self::fail('An invalid hold rule was accepted.');
            } catch (ValidationException) {
                self::addToAssertionCount(1);
            }
        }
        $t->sis->access->staff = false;
        $t->sis->access->grants = ['sis:transcript:manage', 'sis:student:read'];
        $this->expectException(\Domain\Shared\Exception\AccessDeniedException::class);
        $this->rules($t, ['LIB']);
    }

    public function testSavingWithoutHoldRulesKeepsThemAndChangesAreAudited(): void
    {
        $t = new TranscriptFixture();
        $this->rules($t, ['LIB'], ['amount_minor' => 2500, 'currency' => 'USD']);
        $current = $this->policies($t)->current();
        self::assertSame(
            ['hold_codes' => ['LIB'], 'balance_limit' => ['amount_minor' => 2500, 'currency' => 'USD']],
            $current['hold_rules'],
        );
        $this->policies($t)->save($current['revision'], [], true, null, new TranscriptStandingPresentation());
        self::assertSame($current['hold_rules'], $this->policies($t)->current()['hold_rules']);
        self::assertCount(1, array_filter(
            $t->sis->sql->rows('sis_audit'),
            static fn(array $row): bool => $row['action'] === 'transcript.hold_rules_changed',
        ));
    }

    public function testTheWorklistShowsAndFiltersHeldOpenRequests(): void
    {
        require_once dirname(__DIR__) . '/Support/TranscriptWorklistFixture.php';
        $w = new \Tests\Support\TranscriptWorklistFixture();
        $t = $w->transcripts;
        $held = $w->request;
        $other = $t->request();
        $this->rules($t, ['LIB'], ['amount_minor' => 0, 'currency' => 'USD']);
        $this->hold($t, $held, 'LIB');
        $this->charge($t, $held, 2500);

        $page = $w->service()->page();
        $flags = array_column($page['items'], 'on_hold', 'id');
        self::assertSame(['hold', 'balance'], $flags[$held->value]);
        self::assertSame([], $flags[$other->value]);
        self::assertTrue($page['hold_rules']);

        $filtered = $w->service()->page(held: 'held');
        self::assertSame([$held->value], array_column($filtered['items'], 'id'));
        self::assertSame('held', $filtered['held']);

        // A finished request is never listed as held.
        $t->sis->sql->update('sis_transcript_requests', ['status' => 'cancelled'], ['id' => $held->value]);
        self::assertSame([], $w->service()->page(status: 'all', held: 'held')['items']);
        $this->expectException(ValidationException::class);
        $w->service()->page(held: 'maybe');
    }
}
