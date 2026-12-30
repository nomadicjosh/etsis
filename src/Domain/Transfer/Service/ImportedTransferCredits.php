<?php

declare(strict_types=1);

namespace Domain\Transfer\Service;

use Domain\Shared\EventSourcing\EventContext;
use Domain\Shared\EventSourcing\HistoricalEventStore;
use Domain\Shared\EventSourcing\StreamReference;
use Domain\Shared\Service\Clock;
use Domain\Shared\ValueObject\EntityId;
use Domain\Transfer\Event\TransferCreditWasEstablished;
use Domain\Transfer\Repository\TransferCreditRepository;
use Domain\Transfer\TransferCredit;
use Domain\Transfer\ValueObject\ImportedTransferSource;
use Domain\Transfer\ValueObject\TransferCreditId;

/**
 * Accepts transfer credit recorded in an earlier system when staff verify its import. The credit names the sending
 * institution and course as the earlier system recorded them and claims no equivalency rule. The caller authorizes,
 * holds the student lock and owns the transaction. Later changes use the ordinary transfer credit correction.
 */
final readonly class ImportedTransferCredits
{
    public function __construct(
        private HistoricalEventStore $history,
        private TransferCreditRepository $records,
        private Clock $clock,
    ) {
    }

    /**
     * @param array<string,mixed> $credit transfer credit facts
     * @param array<string,mixed> $grade retained grade snapshot
     * @param array<string,mixed> $source transfer source without the "imported" lineage
     * @param array<string,mixed> $lineage the import lineage
     * @return array<string,mixed> the accepted credit facts
     */
    public function establish(
        array $credit,
        array $grade,
        array $source,
        array $lineage,
        EntityId $operation,
        EntityId $actor,
        #[\SensitiveParameter] string $reason,
    ): array {
        ImportedTransferSource::validate($lineage);
        $award = new EntityId($source['award_id']);
        $source['imported'] = $lineage;
        $event = TransferCreditWasEstablished::occur(
            new TransferCreditId($award->value),
            ['decision_id' => $operation->value, 'provenance' => 'imported', 'source' => $source,
                'credit' => $credit, 'grade' => $grade],
            ['__aggregate_type' => 'transfer_credit'],
        )->withPlayhead(1);
        $root = TransferCredit::root(new TransferCreditId($award->value));
        $root->acceptHistorical($event);
        $this->history->append(
            new StreamReference(new TransferCreditId($award->value), 'transfer_credit'),
            $operation,
            0,
            new EventContext($actor, $this->clock->now(), $operation, reason: $reason),
            [$event],
        );
        $this->records->create($source, $credit);
        return $credit;
    }
}
