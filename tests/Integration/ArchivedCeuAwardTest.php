<?php

declare(strict_types=1);

namespace Tests\Integration;

use Domain\AcademicRecord\ArchivedCeuAward;
use Domain\AcademicRecord\Event\ArchivedCeuAwardWasCorrected;
use Domain\AcademicRecord\Service\ArchivedCeuCorrectionService;
use Domain\AcademicRecord\ValueObject\ArchivedCeuAwardId;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\HistoryReadBudget;
use Domain\Shared\Service\ReviewProof;
use Domain\Shared\ValueObject\EntityId;
use EventStoreFixture;
use PHPUnit\Framework\TestCase;
use Tests\Support\EarnedCeuFixture;

final class ArchivedCeuAwardTest extends TestCase
{
    public function testCorrectedHistoryPreservesVerifiedRevocationAndRemoval(): void
    {
        require_once dirname(__DIR__) . '/Support/EarnedCeuFixture.php';
        $f = new EarnedCeuFixture(complete: false);
        $sis = $f->sis;
        $original = new EntityId($f->confirm($f->review(0))['operation_id']);
        $revocation = $f->confirm($f->review(null));
        $section = $f->offering->section->id;
        $sis->service->drop($f->student, $section);
        $basis = $sis->transactions->run(fn (): array => $f->service->removedAwardEvidence(
            $f->student,
            $section,
            $f->enrollment,
            $original,
            new HistoryReadBudget(),
        ));
        self::assertSame($revocation['operation_id'], $basis['source']['revocation_decision_id']);
        self::assertSame(0, $basis['source']['award']['earned_milli']);

        $id = new ArchivedCeuAwardId($original->value);
        $history = EventStoreFixture::history($sis->connection->queryBuilder());
        $service = new ArchivedCeuCorrectionService(
            $f->service,
            $history,
            $sis->transactions,
            $sis->audit,
            new ReviewProof($sis->dropCipher, $sis->clock),
        );
        $record = [$f->student, $section, $f->enrollment, $original];
        $before = $service->view(...$record);
        self::assertSame(0, $before['expected_version']);
        $reason = 'Fictional correction.';
        $completed = $basis['source']['award']['completed_on'];
        $review = $service->review(...[...$record, 0, 750, $completed, $reason]);
        $operation = new EntityId($review['operation_id']);
        $confirmation = [...$record, $operation, 0, 750, $completed, $reason, $review['review_token']];
        $receipt = $service->confirm(...$confirmation);
        self::assertSame($receipt, $service->confirm(...$confirmation));
        self::assertSame($receipt, $service->receipt(...[...$record, $operation]));
        $payload = [
            'decision_id' => $operation->value,
            'previous_decision_id' => null,
            'source' => $basis['source'],
            'before' => $receipt['before'],
            'after' => $receipt['after'],
        ];
        $framework = EventStoreFixture::framework($sis->connection->queryBuilder());
        $archive = ArchivedCeuAward::reconstituteFromEventStream($framework->getAggregateHistoryFor($id));
        self::assertSame(750, $archive->award()['earned_milli']);
        self::assertSame(0, $archive->source()['award']['earned_milli']);
        self::assertSame(1, $history->verifyOperation($operation));
        self::assertNull($f->service->view($f->student, $section, $f->enrollment, true)['earned_ceus']['earned_milli']);
        self::assertSame([], $f->records()->record($f->student));

        $this->expectException(CorruptHistoryException::class);
        $archive->acceptHistorical(ArchivedCeuAwardWasCorrected::occur(
            $id,
            array_replace($payload, [
                'decision_id' => EntityId::generate()->value,
                'previous_decision_id' => $operation->value,
            ]),
            ['__aggregate_type' => ArchivedCeuAward::STREAM],
        )->withPlayhead(2));
    }
}
