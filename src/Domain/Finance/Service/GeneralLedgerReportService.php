<?php

declare(strict_types=1);

namespace Domain\Finance\Service;

use Brick\Math\BigInteger;
use Domain\Audit\Repository\AuditTrail;
use Domain\Communications\Service\MessageCipher;
use Domain\Finance\Repository\GeneralLedgerSource;
use Domain\Finance\Repository\LedgerControlRepository;
use Domain\Finance\ValueObject\LedgerBookId;
use Domain\Finance\ValueObject\Money;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Exception\RecordNotFoundException;
use Domain\Shared\Persistence\UnitOfWork;
use Domain\Shared\Security\StudentAccess;
use Domain\Shared\Service\Clock;
use Domain\Shared\ValueObject\EntityId;
use InvalidArgumentException;
use Throwable;

use function Codefy\Framework\Helpers\trans;

/** Current retained movements by original posting date, never an invented historical cutoff. */
final readonly class GeneralLedgerReportService
{
    public function __construct(
        private GeneralLedgerSource $source,
        private LedgerControlRepository $gate,
        private StudentAccess $access,
        private UnitOfWork $transactions,
        private AuditTrail $audit,
        private MessageCipher $cipher,
        private Clock $clock,
    ) {
    }

    public function summary(
        string $currency,
        string $startsOn,
        string $endsOn,
        #[\SensitiveParameter] ?string $token = null,
        int $offset = 0,
    ): array {
        $actor = $this->actor();
        $filters = $this->filters($currency, $startsOn, $endsOn);
        $claim = $token === null ? null : $this->open($token, $actor);
        if (($claim !== null && $claim['filters'] !== $filters) || ($token === null && $offset !== 0)) {
            $this->stale();
        }
        return $this->read($actor, $filters, $claim, $offset, null);
    }

    public function detail(
        #[\SensitiveParameter] string $token,
        EntityId $account,
        int $offset = 0,
    ): array {
        $actor = $this->actor();
        $claim = $this->open($token, $actor);
        return $this->read($actor, $claim['filters'], $claim, $offset, $account);
    }

    private function actor(): EntityId
    {
        $actor = $this->access->requirePermission('sis:finance:ledger');
        if ($this->access->requirePermission('sis:finance:read')->value !== $actor->value) {
            throw new AccessDeniedException(trans('The financial actor changed.'));
        }
        return $actor;
    }

    private function fresh(EntityId $actor): void
    {
        if ($this->actor()->value !== $actor->value) {
            throw new AccessDeniedException(trans('The financial actor changed.'));
        }
    }

    private function filters(string $currency, string $start, string $end): array
    {
        new Money(0, $currency);
        foreach ([$start, $end] as $date) {
            $parsed = \DateTimeImmutable::createFromFormat('!Y-m-d', $date);
            if ($parsed === false || $parsed->format('Y-m-d') !== $date) {
                throw new InvalidArgumentException(trans('Enter valid report dates.'));
            }
        }
        if ($end < $start) {
            throw new InvalidArgumentException(trans('The report end must follow its start.'));
        }
        return ['currency' => $currency, 'starts_on' => $start, 'ends_on' => $end];
    }

    private function read(EntityId $actor, array $filters, ?array $claim, int $offset, ?EntityId $account): array
    {
        if ($offset < 0 || $offset > 10000 || $offset % 20 !== 0) {
            throw new InvalidArgumentException(trans('Choose a valid report page.'));
        }
        return $this->transactions->run(function () use ($actor, $filters, $claim, $offset, $account): array {
            $this->gate->lock();
            $this->fresh($actor);
            $snapshot = $this->source->capture();
            if ($claim !== null && !hash_equals($claim['fingerprint'], $snapshot['fingerprint'])) {
                $this->stale();
            }
            $report = $this->assemble($snapshot, $filters, $account);
            if ($offset !== 0 && $offset >= count($report['items'])) {
                throw new InvalidArgumentException(trans('Choose a valid report page.'));
            }
            $count = count($report['items']);
            $report['items'] = array_slice($report['items'], $offset, 20);
            $report['total_items'] = $count;
            $report['next_offset'] = $offset + 20 < $count ? $offset + 20 : null;
            $this->audit->record(
                $actor,
                $account === null ? 'ledger.report_summary_read' : 'ledger.report_detail_read',
                $account ?? new EntityId((string) LedgerBookId::forCurrency($filters['currency'])),
            );
            $this->fresh($actor);
            if (!hash_equals($snapshot['fingerprint'], $this->source->capture()['fingerprint'])) {
                $this->stale();
            }
            $this->fresh($actor);
            $issued = $claim['issued'] ?? $this->clock->now()->getTimestamp();
            $this->age($issued);
            $report['report_token'] = $this->cipher->seal(json_encode([
                'kind' => 'general_ledger_report', 'actor' => $actor->value,
                'filters' => $filters, 'fingerprint' => $snapshot['fingerprint'], 'issued' => $issued,
            ], JSON_THROW_ON_ERROR));
            return $filters + $report;
        });
    }

    private function assemble(array $snapshot, array $filters, ?EntityId $selected): array
    {
        $accounts = [];
        $details = [];
        foreach ($snapshot['journals'] as $source) {
            $journal = $source['journal'];
            if (
                $journal->currency() !== $filters['currency'] || $journal->postedOn() < $filters['starts_on'] ||
                $journal->postedOn() > $filters['ends_on']
            ) {
                continue;
            }
            foreach ($journal->lines() as $number => $line) {
                $id = $line->accountId->value;
                $accounts[$id] ??= $snapshot['accounts'][$id] + ['debits' => '0', 'credits' => '0'];
                foreach ($source['recorded_at'] as $position => $recordedAt) {
                    $minor = $line->amount->minor * ($position === 0 ? 1 : -1);
                    $debit = (string) max(0, $minor);
                    $credit = (string) max(0, -$minor);
                    $accounts[$id]['debits'] = (string) BigInteger::of($accounts[$id]['debits'])->plus($debit);
                    $accounts[$id]['credits'] = (string) BigInteger::of($accounts[$id]['credits'])->plus($credit);
                    if ($selected?->value === $id) {
                        $details[] = [
                            'journal_id' => (string) $journal->aggregateId(), 'reference' => $journal->reference(),
                            'posted_on' => $journal->postedOn(), 'recorded_at' => $recordedAt,
                            'movement' => $position === 0 ? 'posting' : 'reversal', 'position' => $position + 1,
                            'line_number' => $number + 1,
                            'debits' => $this->amount($debit, $filters['currency']),
                            'credits' => $this->amount($credit, $filters['currency']),
                        ];
                    }
                }
            }
        }
        ksort($accounts);
        $totalDebit = $totalCredit = BigInteger::zero();
        foreach ($accounts as &$account) {
            $debit = $account['debits'];
            $credit = $account['credits'];
            $totalDebit = $totalDebit->plus($debit);
            $totalCredit = $totalCredit->plus($credit);
            $account['debits'] = $this->amount($debit, $filters['currency']);
            $account['credits'] = $this->amount($credit, $filters['currency']);
            $account['net'] = $this->amount((string) BigInteger::of($debit)->minus($credit), $filters['currency']);
        }
        unset($account);
        if ($selected !== null) {
            if (!isset($accounts[$selected->value])) {
                throw new RecordNotFoundException(trans('No account activity exists in this report.'));
            }
            usort($details, static fn(array $a, array $b): int =>
                [$a['posted_on'], $a['journal_id'], $a['position'], $a['line_number']] <=>
                [$b['posted_on'], $b['journal_id'], $b['position'], $b['line_number']]);
        }
        return [
            'items' => $selected === null ? array_values($accounts) : $details,
            'account' => $selected === null ? null : $accounts[$selected->value],
            'debits' => $this->amount((string) $totalDebit, $filters['currency']),
            'credits' => $this->amount((string) $totalCredit, $filters['currency']),
        ];
    }

    /** @return array{minor: string, decimal: ?string} */
    private function amount(string $minor, string $currency): array
    {
        $currencies = new \Money\Currencies\ISOCurrencies();
        $code = new \Money\Currency($currency);
        return ['minor' => $minor, 'decimal' => $currencies->contains($code)
            ? new \Money\Formatter\DecimalMoneyFormatter($currencies)->format(new \Money\Money($minor, $code)) : null];
    }

    private function open(#[\SensitiveParameter] string $token, EntityId $actor): array
    {
        try {
            if (strlen($token) > 8192) {
                $this->stale();
            }
            $claim = json_decode($this->cipher->open($token), true, 8, JSON_THROW_ON_ERROR);
            if (
                ($claim['kind'] ?? null) !== 'general_ledger_report' || ($claim['actor'] ?? null) !== $actor->value ||
                !is_int($claim['issued'] ?? null) || !is_string($claim['fingerprint'] ?? null) ||
                !is_array($claim['filters'] ?? null)
            ) {
                $this->stale();
            }
            $filters = $claim['filters'];
            $this->filters($filters['currency'], $filters['starts_on'], $filters['ends_on']);
            $this->age($claim['issued']);
            return $claim;
        } catch (Throwable) {
            $this->stale();
        }
    }

    private function age(int $issued): void
    {
        $age = $this->clock->now()->getTimestamp() - $issued;
        if ($age < 0 || $age > 900) {
            $this->stale();
        }
    }

    private function stale(): never
    {
        throw new ConcurrentModificationException(trans('This ledger report changed or expired. Run it again.'));
    }
}
