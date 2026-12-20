<?php

declare(strict_types=1);

namespace Domain\Finance\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Finance\Service\LedgerService;

final readonly class JournalQueryHandler implements QueryHandler
{
    public function __construct(
        private LedgerService $ledger,
    ) {
    }

    public function handle(JournalQuery|Query $query): array
    {
        /** @var JournalQuery $query */
        $journal = $this->ledger->get($query->journal);
        $accounting = $journal->accounting();
        if ($accounting !== null) {
            $accounting = [
                "book_id" => $accounting["book_id"],
                "period_id" => $accounting["period_id"],
                "source" => match ($accounting['source']['kind'] ?? null) {
                    'processor_settlement' => ['kind' => 'processor_settlement',
                        'settlement_id' => $accounting['source']['settlement_id']],
                    'service_fee' => ['kind' => 'service_fee', 'fee_id' => $accounting['source']['fee_id']],
                    default => $accounting['source'] === null ? null : [
                        'account_id' => $accounting['source']['account_id'],
                        'entry_operation' => $accounting['source']['entry_operation'],
                    ],
                },
            ];
        }

        return [
            "id" => (string) $journal->aggregateId(),
            "reference" => $journal->reference(),
            "position" => $journal->playhead(),
            "currency" => $journal->currency(),
            "reversed" => $journal->isReversed(),
            "posted_on" => $journal->postedOn(),
            "accounting" => $accounting,
            "lines" => $this->ledger->describeLines($journal),
        ];
    }
}
