<?php

declare(strict_types=1);

use Domain\Finance\Enum\EntryType;
use Domain\Finance\Service\LedgerService;
use Domain\Finance\Service\StudentAccountService;
use Domain\Finance\ValueObject\Money;
use Domain\Shared\ValueObject\EntityId;
use Laminas\Diactoros\Uri;
use Psr\Http\Message\ResponseInterface;

$decodeOpening = static function (ResponseInterface $response): array {
    if (
        $response->getStatusCode() !== 200 || !str_contains($response->getHeaderLine('Cache-Control'), 'no-store')
        || $response->hasHeader('phpdebugbar-id')
    ) {
        throw new RuntimeException('The private opening-position route failed: ' . $response->getStatusCode());
    }
    return json_decode((string) $response->getBody(), true, flags: JSON_THROW_ON_ERROR);
};
$ledger = $app->make(LedgerService::class);
$revenue = $ledger->addAccount('HTTP.REV', 'Fictional conversion income', 'USD', 'income');
$bank = $ledger->addAccount('HTTP.BANK', 'Fictional conversion bank', 'USD', 'asset');
$equity = $ledger->addAccount('HTTP.OPEN', 'Fictional conversion clearing', 'USD', 'equity');
$finance = $app->make(StudentAccountService::class);
$account = $finance->open($sis->student()->id, $sis->term, 'USD');
$finance->post(
    $account->aggregateId(),
    EntityId::generate(),
    EntryType::Charge,
    new Money(12345, 'USD'),
    $account->playhead(),
    'Fictional existing account position.'
);
$openingGet = static fn(string $path): ResponseInterface => $app->router->match($get->withUri(
    new Uri('https://campus.example.invalid' . $path)
)->withQueryParams(['currency' => 'USD']));
$overview = $decodeOpening($openingGet('/sis/accounting/opening/'));
if (!$overview['requires_conversion'] || $overview['account_count'] !== 1) {
    throw new RuntimeException('The actual providers did not discover the existing account.');
}
$input = ['currency' => 'USD', 'timezone' => 'America/Los_Angeles', 'receivable_code' => 'HTTP.AR',
    'receivable_title' => 'Fictional receivable', 'charge' => $revenue->value, 'payment' => $bank->value,
    'refund' => $bank->value, 'counterpart' => $equity->value, 'posted_on' => '2026-08-10',
    'period_label' => 'Fictional opening month', 'starts_on' => '2026-08-01', 'ends_on' => '2026-08-31',
    'reference' => 'FICTIONAL.REVIEWED', 'expected_accounts' => 1, 'expected_debits' => '12345',
        'expected_credits' => '0',
    'source_reviewed' => true, 'reason' => 'Begin independently reviewed fictional conversion.'];
$missingCsrf = $app->router->match($post->withUri(new Uri(
    'https://campus.example.invalid/sis/accounting/opening/start/review/'
))
    ->withParsedBody($input));
if ($missingCsrf->getStatusCode() !== 403) {
    throw new RuntimeException('Opening-position setup omitted CSRF protection.');
}
$confirmOpening = static fn(array $review): array => $decodeOpening($teachingPost(
    '/sis/accounting/opening/confirm/',
    ['review_token' => $review['review_token']]
));
$start = $decodeOpening($teachingPost('/sis/accounting/opening/start/review/', $input));
$started = $confirmOpening($start);
if ($confirmOpening($start) !== $started) {
    throw new RuntimeException('An original opening instruction did not keep its receipt.');
}
$page = $decodeOpening($teachingPost(
    '/sis/accounting/opening/page/review/',
    ['currency' => 'USD', 'size' => 20, 'reason' => 'Review the fictional account page.']
));
if (count($page['rows']) !== 1 || isset($page['rows'][0]['entries'])) {
    throw new RuntimeException('The opening page lost its curated source boundary.');
}
$confirmOpening($page);
$positions = $decodeOpening($openingGet('/sis/accounting/opening/positions/'));
if (
    count($positions['items']) !== 1 || $positions['items'][0]['balance_minor'] !== 12345
    || isset($positions['items'][0]['source_event_id'])
) {
    throw new RuntimeException('The retained opening list exposed or lost source evidence.');
}
$period = $start['definition']['conversion']['period_id'];
$scan = $decodeOpening($teachingPost('/sis/accounting/periods/' . $period . '/reconcile/', []));
$active = $decodeOpening($teachingPost('/sis/accounting/opening/activate/review/', ['currency' => 'USD',
    'reconciliation' => $scan['continuation'], 'reason' => 'Activate complete fictional accounting.']));
$confirmOpening($active);
$sis->access->staff = false;
$sis->access->grants = ['sis:finance:ledger', 'sis:finance:read'];
if (
    $openingGet('/sis/accounting/opening/positions/')->getStatusCode() !== 403
    || $teachingPost(
        '/sis/accounting/opening/confirm/',
        ['review_token' => $page['review_token']]
    )->getStatusCode() !== 403
) {
    throw new RuntimeException('Opening-position access ignored the independent current closing duty.');
}
