<?php

declare(strict_types=1);

namespace Domain\Aid\Service;

use Domain\Aid\Event\PellCashPaymentWasRecorded;
use Domain\Aid\PellCashPayment;
use Domain\Aid\ValueObject\PellCashPaymentId;
use Domain\Aid\ValueObject\PellCashPaymentRules;
use Domain\Aid\ValueObject\PellCashReissueRules;
use Domain\Finance\ValueObject\LedgerSchema;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\EventContext;
use Domain\Shared\EventSourcing\HistoricalEventStore;
use Domain\Shared\EventSourcing\HistoryReadBudget;
use Domain\Shared\EventSourcing\StreamReference;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\ValueObject\EntityId;

/** Genuine globally unique institution allocation; protected history, without a second journal/index. */
final readonly class PellCashPaymentLedger
{
    public function __construct(private HistoricalEventStore $history)
    {
    }

    private function stream(EntityId $id): StreamReference
    {
        return new StreamReference(new PellCashPaymentId($id->value), 'pell_cash_payment');
    }

    public static function linkOperation(EntityId $operation): EntityId
    {
        return \Domain\Shared\ValueObject\DerivedIdentity::from($operation, 'sis.pell.cash_link');
    }

    public static function reissueOperation(EntityId $operation): EntityId
    {
        return \Domain\Shared\ValueObject\DerivedIdentity::from($operation, 'sis.pell.cash_reissue_link');
    }

    public static function verifyLink(#[\SensitiveParameter] array $parent, #[\SensitiveParameter] array $cash): void
    {
        $p = $cash['state']['payment'];
        $old = $parent['history'][$p['award_version'] - 1] ?? null;
        $link = $parent['history'][$p['award_version']] ?? null;
        $first = $cash['history'][0];
        if (
            $old === null ||
            $link === null ||
            $parent['id'] !== $p['award_id'] ||
            $old['event_id'] !== $p['award_event_id'] ||
            LedgerSchema::hash($old['definition']) !== $p['award_hash'] ||
            $old['definition']['student_id'] !== $p['student_id'] ||
            $old['definition']['person_id'] !== $p['person_id'] ||
            $old['definition']['year'] !== $p['year'] ||
            !in_array(
                $cash['id'],
                $parent['definition']['cash_ids'],
                true
            ) ||
            $link['kind'] !== 'link_cash' ||
            end($link['definition']['cash_ids']) !== $cash['id'] ||
            $link['causation_id'] !== $first['event_id'] ||
            $link['actor_id'] !== $first['actor_id'] ||
            $link['reason'] !== $first['reason'] ||
            $link['effective_at'] !== $first['effective_at'] ||
            $link['basis_hash'] !== $first['basis_hash'] ||
            $link['input_hash'] !== $first['input_hash'] ||
            $link['operation_id'] !== self::linkOperation(new EntityId($first['operation_id']))->value
        ) {
            throw new CorruptHistoryException();
        }
    }

    public function forAward(#[\SensitiveParameter] array $parent): array
    {
        $budget = new HistoryReadBudget(maximumEvents: 2000, maximumBytes: 8388608, maximumMilliseconds: 2000);
        $items = [];
        foreach ($parent['definition']['cash_ids'] as $id) {
            $cash = $this->load(new EntityId($id), $budget) ?? throw new CorruptHistoryException();
            self::verifyLink($parent, $cash);
            $items[] = $cash;
        }
        $map = array_column($items, null, 'id');
        foreach ($items as $cash) {
            self::verifyReissue($cash, $map);
            self::ancestors($items, new EntityId($cash['id']));
        }
        self::verifyProgramReturns($parent, $items);
        return $items;
    }

    private static function verifyProgramReturns(
        #[\SensitiveParameter] array $parent,
        #[\SensitiveParameter] array $items
    ): void {
        $credits = array_column($parent['definition']['financial_actions'], null, 'id');
        $remaining = array_column($parent['definition']['financial_actions'], 'amount_minor', 'id');
        $movements = [];
        foreach ($items as $cash) {
            foreach ($cash['state']['program_returns'] as $a) {
                if (isset($movements[$a['movement_id']])) {
                    throw new CorruptHistoryException();
                }
                $movements[$a['movement_id']] = true;
                foreach ($a['credit_allocations'] as $r) {
                    $credit = $credits[$r['id']] ?? throw new CorruptHistoryException();
                    if (
                        $credit['source_id'] !== $cash['state']['payment']['source_id'] ||
                        $credit['account_id'] !== $a['account_id'] ||
                        $credit['account_position'] >= $a['account_position'] ||
                        $credit['amount_minor'] !== $r['original_minor'] ||
                        LedgerSchema::hash($credit['counterpart']) !== LedgerSchema::hash($r['counterpart']) ||
                        $remaining[$r['id']] < $r['amount_minor']
                    ) {
                        throw new CorruptHistoryException();
                    }
                    $remaining[$r['id']] -= $r['amount_minor'];
                }
            }
        }
    }

    /** Bounded ancestry permits a failed child's resolution without deadlocking its pending predecessor. */
    public static function ancestors(#[\SensitiveParameter] array $items, EntityId $id): array
    {
        $map = array_column($items, null, 'id');
        $seen = [];
        $next = $id->value;
        while ($next !== null) {
            if (isset($seen[$next]) || !isset($map[$next]) || count($seen) >= 32) {
                throw new CorruptHistoryException();
            }
            $seen[$next] = true;
            $next = $map[$next]['state']['payment']['reissue']['payment_id'] ?? null;
        }
        return array_keys($seen);
    }

    private static function verifyReissue(#[\SensitiveParameter] array $cash, #[\SensitiveParameter] array $map): void
    {
        foreach ($cash['history'] as $h) {
            if ($h['action']['kind'] !== 'link_reissue') {
                continue;
            }
            $child = $map[$h['action']['payment_id']] ?? throw new CorruptHistoryException();
            $r = $child['state']['payment']['reissue'];
            if ($r === null || $r['payment_id'] !== $cash['id'] || $r['version'] !== $h['version'] - 1) {
                throw new CorruptHistoryException();
            }
        }
        $p = $cash['state']['payment'];
        $r = $p['reissue'];
        if ($r === null) {
            return;
        }
        $prior = $map[$r['payment_id']] ?? throw new CorruptHistoryException();
        $previous = $prior['history'][$r['version'] - 1] ?? throw new CorruptHistoryException();
        $link = $prior['history'][$r['version']] ?? throw new CorruptHistoryException();
        $first = $cash['history'][0];
        $state = null;
        foreach (array_slice($prior['history'], 0, $r['version']) as $h) {
            $state = PellCashPaymentRules::apply($state, $h['action']);
        }
        try {
            PellCashReissueRules::qualify($state, $p);
        } catch (\InvalidArgumentException) {
            throw new CorruptHistoryException();
        }
        $date = (new \DateTimeImmutable($first['effective_at']))
            ->setTimezone(new \DateTimeZone(PellCashPaymentRules::issueTimezone($state['payment'])))->format('Y-m-d');
        $expected = ['kind' => 'link_reissue', 'payment_id' => $cash['id'], 'event_id' => $first['event_id'],
            'on' => $r['on'], 'reference' => $p['reference'], 'amount_minor' => $p['amount_minor'],
            'allocations' => $p['allocations']];
        if (
            $previous['event_id'] !== $r['event_id'] || $r['on'] !== $date ||
            LedgerSchema::hash($link['action']) !== LedgerSchema::hash($expected) ||
            $link['causation_id'] !== $first['event_id'] || $link['actor_id'] !== $first['actor_id'] ||
            $link['reason'] !== $first['reason'] || $link['effective_at'] !== $first['effective_at'] ||
            $link['basis_hash'] !== $first['basis_hash'] || $link['input_hash'] !== $first['input_hash'] ||
            $link['operation_id'] !== self::reissueOperation(new EntityId($first['operation_id']))->value
        ) {
            throw new CorruptHistoryException();
        }
    }

    public function position(#[\SensitiveParameter] array $parent, string $account): ?array
    {
        $last = null;
        foreach ($parent['definition']['financial_actions'] as $credit) {
            if (
                $credit['account_id'] === $account && ($last === null
                || $credit['account_position'] > $last['position'])
            ) {
                $last = ['position' => $credit['account_position'], 'cash_after' => $credit['cash_after']];
            }
        }
        foreach ($this->forAward($parent) as $cash) {
            foreach ($cash['history'] as $item) {
                $p = $item['action'];
                if (
                    in_array($p['kind'], ['pay', 'restore', 'void_check', 'return_program'], true) &&
                    $p['account_id'] === $account &&
                    ($last === null || $p['account_position'] > $last['position'])
                ) {
                    $last = ['position' => $p['account_position'], 'cash_after' => $p['cash_after']];
                }
            }
        }
        return $last;
    }

    public function load(EntityId $id, ?HistoryReadBudget $budget = null): ?array
    {
        $budget ??= new HistoryReadBudget(maximumEvents: 32, maximumBytes: 524288, maximumMilliseconds: 2000);
        $cursor = null;
        $items = [];
        $state = null;
        $bytes = 0;
        do {
            $page = $budget->page($this->history, $this->stream($id), $cursor);
            foreach ($page->events as $stored) {
                $e = $stored->event;
                $p = $e->payload();
                $c = $stored->context;
                PellCashPayment::validate($p);
                if (
                    !$e instanceof PellCashPaymentWasRecorded || (string) $e->aggregateId() !== $id->value ||
                    $e->playhead() !== count($items) + 1 || count($items) >= 32 || $c->actor === null ||
                    $c->reason === null || $c->origin !== 'command' || $c->correlation?->value !== $p['operation_id'] ||
                    $p['intent'] !== LedgerSchema::hash([$p['action'], $p['basis_hash'], $p['input_hash'], $c->reason])
                ) {
                    throw new CorruptHistoryException();
                }
                self::codReferences($id, $items, $p['action']);
                $state = PellCashPaymentRules::apply($state, $p['action']);
                $payment = $state['payment'];
                if ($payment['payment_id'] !== $id->value || !self::dated($payment, $p['action'], $c)) {
                    throw new CorruptHistoryException();
                }
                $bytes += strlen(json_encode([$p, $e->metadata()], JSON_THROW_ON_ERROR));
                $items[] = ['version' => $e->playhead(), 'event_id' => (string) $e->eventId(),
                    'operation_id' => $p['operation_id'], 'action' => $p['action'], 'basis_hash' => $p['basis_hash'],
                    'input_hash' => $p['input_hash'], 'actor_id' => $c->actor->value, 'reason' => $c->reason,
                    'effective_at' => $c->effectiveAt->format('Y-m-d\TH:i:s.uP'),
                    'causation_id' => $c->causation?->value];
            }
            $cursor = $page->nextCursor;
        } while ($cursor !== null);
        if (count($items) !== $page->throughVersion) {
            throw new CorruptHistoryException();
        }
        return $state === null ? null : ['id' => $id->value, 'version' => count($items), 'state' => $state,
            'history' => $items, 'stream_bytes' => $bytes];
    }

    public function record(
        EntityId $id,
        int $version,
        #[\SensitiveParameter] array $action,
        string $basis,
        string $input,
        EventContext $context
    ): array {
        $before = $this->load($id);
        if (($before['version'] ?? 0) !== $version || $version < 0 || $version >= 32) {
            throw new ConcurrentModificationException();
        }
        $after = PellCashPaymentRules::apply($before['state'] ?? null, $action);
        self::codReferences($id, $before['history'] ?? [], $action);
        if (
            $after['payment']['payment_id'] !== $id->value || $context->actor === null ||
            $context->reason === null || $context->correlation === null || $context->origin !== 'command' ||
            !self::dated($after['payment'], $action, $context)
        ) {
            throw new \InvalidArgumentException();
        }
        $p = ['action' => $action, 'operation_id' => $context->correlation->value, 'basis_hash' => $basis,
            'input_hash' => $input, 'intent' => LedgerSchema::hash([$action, $basis, $input, $context->reason])];
        PellCashPayment::validate($p);
        $e = PellCashPaymentWasRecorded::occur(
            $this->stream($id)->aggregateId,
            $p,
            ['__aggregate_type' => 'pell_cash_payment']
        )->withPlayhead($version + 1);
        if (
            ($before['stream_bytes'] ?? 0) + strlen(json_encode(
                [$p, $e->metadata()],
                JSON_THROW_ON_ERROR
            )) + 4096 > 524288
        ) {
            throw new \Domain\Shared\EventSourcing\HistoryReadLimitException();
        }
        $this->history->append($this->stream($id), $context->correlation, $version, $context, [$e]);
        return ['id' => $id->value, 'version' => $version + 1, 'event_id' => (string) $e->eventId()];
    }

    private static function codReferences(
        EntityId $id,
        #[\SensitiveParameter] array $history,
        #[\SensitiveParameter] array $action
    ): void {
        if ($action['kind'] !== 'reconcile_cod') {
            return;
        }
        $source = $history[$action['return_source']['version'] - 1] ?? null;
        $last = $history === [] ? null : $history[count($history) - 1];
        if (
            $last === null || $source === null || $action['payment_id'] !== $id->value ||
            $action['basis']['payment']['version'] !== count($history) ||
            $action['basis']['payment']['event_id'] !== $last['event_id'] ||
            $source['event_id'] !== $action['return_source']['event_id'] ||
            $source['action']['kind'] !== 'return_program' ||
                $source['action']['movement_id'] !== $action['return_id'] ||
            LedgerSchema::hash($source['action']) !== $action['return_source']['source_hash']
        ) {
            throw new CorruptHistoryException();
        }
    }

    private static function dated(
        #[\SensitiveParameter] array $payment,
        #[\SensitiveParameter] array $action,
        EventContext $context
    ): bool {
        $zone = $action['kind'] === 'pay' ? $payment['accounting']['timezone']
        : PellCashPaymentRules::issueTimezone($payment);
        $today = $context->effectiveAt->setTimezone(new \DateTimeZone($zone))
            ->format('Y-m-d');
        if (
            in_array($action['kind'], ['restore', 'void_check', 'return_program',
            'return_bank_recovered', 'return_bank_retry'], true)
        ) {
            return $action['on'] <= $today && (($action['settled_on'] ?? null) === null ||
                $action['settled_on'] <= $today) && $action['posted_on'] === $context->effectiveAt
                ->setTimezone(new \DateTimeZone($action['accounting']['timezone']))->format('Y-m-d');
        }
        if (in_array($action['kind'], ['link_reissue', 'reconcile_cod'], true)) {
            return $action['on'] === $today;
        }
        return $action['kind'] === 'pay' ? $payment['posted_on'] === $today : $action['on'] <= $today;
    }
}
