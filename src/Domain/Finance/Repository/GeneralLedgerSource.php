<?php

declare(strict_types=1);

namespace Domain\Finance\Repository;

use Domain\Finance\Journal;

/** Internal, bounded source verification. Authorize through GeneralLedgerReportService. */
interface GeneralLedgerSource
{
    /**
     * Verify discovery before filtering: damaged routing must not hide journal activity.
     * @return array{
     *     fingerprint: string,
     *     journals: list<array{journal: Journal, recorded_at: list<string>}>,
     *     accounts: array<string, array{id: string, code: string, title: string, currency: string}>
     * }
     */
    public function capture(): array;
}
