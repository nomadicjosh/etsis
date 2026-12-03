<?php

declare(strict_types=1);

// Included only by the existing isolated settlement HTTP fixture with fictional provider data.
$grossJournal = \Domain\Shared\ValueObject\EntityId::generate();
$grossLines = [];
foreach ([700, -200] as $grossAmount) {
    $grossLines[] = new \Domain\Finance\LedgerLine(
        $settlementFixture->expense,
        new \Domain\Finance\ValueObject\Money($grossAmount, 'USD')
    );
    $grossLines[] = new \Domain\Finance\LedgerLine(
        $settlementFixture->g->bank,
        new \Domain\Finance\ValueObject\Money(-$grossAmount, 'USD')
    );
}
$settlementFixture->g->ledger->post(
    $grossJournal,
    'FICTIONAL.HTTP.GROSS',
    new DateTimeImmutable('2026-08-10'),
    $grossLines,
    'Fictional earlier gross cost and credit.'
);
$grossTables = ['sis_journals', 'sis_account_entries', 'sis_account_balances'];
$grossMoney = array_map($sis->sql->rows(...), $grossTables);
foreach (['cost' => 700, 'credit' => -200] as $grossSuffix => $grossAmount) {
    $grossReference = 'txn_http_gross_' . $grossSuffix;
    $settlementFixture->provider->items[] = array_replace($settlementFixture->source, [
        'kind' => 'provider_fee', 'transaction_id' => $grossReference, 'source_id' => null,
        'gross_minor' => -$grossAmount, 'fee_minor' => 0, 'net_minor' => -$grossAmount,
        'payment_id' => null, 'intent' => null,
    ]);
    $grossInspect = $decode($teachingPost('/sis/settlements/inspect/', [
        'connection_id' => $settlementFixture->g->connection->value,
        'kind' => 'transaction', 'reference' => $grossReference,
    ]));
    $grossReview = $decode($teachingPost('/sis/settlements/review/', array_replace(
        $settlementFixture->input(),
        [
            'source_token' => $grossInspect['source_token'], 'reason' => 'Fictional exact gross HTTP allocation.',
            'existing_journal_id' => $grossJournal->value, 'existing_confirmed' => true,
            'allocate' => true, 'unrecorded' => false,
        ]
    )));
    $grossConfirmation = ['review_token' => $grossReview['review_token']];
    $grossWithoutCsrf = $get->withUri(new \Laminas\Diactoros\Uri(
        'https://campus.example.invalid/sis/settlements/confirm/'
    ))->withMethod('POST')->withParsedBody($grossConfirmation);
    if ($app->router->match($grossWithoutCsrf)->getStatusCode() !== 403) {
        throw new RuntimeException('Gross journal allocation lost confirmation CSRF protection.');
    }
    $grossAccepted = $decode($teachingPost('/sis/settlements/confirm/', $grossConfirmation));
    $grossAfter = $sis->sql->rows('sis_history_events');
    if (
        $grossAccepted !== $decode($teachingPost('/sis/settlements/confirm/', $grossConfirmation))
        || $grossAfter !== $sis->sql->rows('sis_history_events')
    ) {
        throw new RuntimeException('The gross allocation retry changed accepted history.');
    }
    $grossRecord = $decode($read('/sis/settlements/' . $grossAccepted['id'] . '/'));
    if ($grossRecord['journal_allocations']['complete'] !== ($grossSuffix === 'credit')) {
        throw new RuntimeException('A gross manual journal was certified before both sides were allocated.');
    }
}
$grossRemove = $decode($teachingPost('/sis/settlements/' . $grossAccepted['id'] . '/correct/', [
    'version' => $grossRecord['version'], 'posted_on' => '2026-08-10',
    'reason' => 'Fictional release of the HTTP credit allocation only.',
]));
$decode($teachingPost('/sis/settlements/confirm/', ['review_token' => $grossRemove['review_token']]));
$grossRecord = $decode($read('/sis/settlements/' . $grossAccepted['id'] . '/'));
if (
    $grossRecord['journal_allocations']['complete']
    || $grossMoney !== array_map($sis->sql->rows(...), $grossTables)
) {
    throw new RuntimeException('Gross allocation release changed original money or concealed remaining capacity.');
}
