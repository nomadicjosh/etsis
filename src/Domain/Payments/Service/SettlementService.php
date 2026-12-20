<?php

declare(strict_types=1);

namespace Domain\Payments\Service;

use Domain\Access\Repository\AccessRepository;
use Domain\Audit\Repository\AuditTrail;
use Domain\Communications\Service\MessageCipher;
use Domain\Finance\Journal;
use Domain\Finance\Repository\JournalRepository;
use Domain\Finance\Service\FinancialCommandPolicy;
use Domain\Finance\Service\LedgerControl;
use Domain\Finance\ValueObject\JournalId;
use Domain\Finance\ValueObject\LedgerSchema;
use Domain\Payments\Event\ProcessorSettlementWasRecorded;
use Domain\Payments\ValueObject\SettlementSchema;
use Domain\Shared\EventSourcing\EventContext;
use Domain\Shared\EventSourcing\HistoricalEventEvidence;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Exception\RecordNotFoundException;
use Domain\Shared\Persistence\UnitOfWork;
use Domain\Shared\Security\StudentAccess;
use Domain\Shared\Service\Clock;
use Domain\Shared\ValueObject\EntityId;
use DomainException;

use function Codefy\Framework\Helpers\trans;

final readonly class SettlementService
{
    public const string MANAGE = "sis:payments:reconcile";

    public function __construct(
        private SettlementLedger $settlements,
        private SettlementPaymentSource $payments,
        private GatewayConfiguration $configuration,
        private SettlementGateway $provider,
        private GatewayPolicy $policy,
        private JournalRepository $journals,
        private LedgerControl $control,
        private FinancialCommandPolicy $commands,
        private StudentAccess $access,
        private AccessRepository $roles,
        private UnitOfWork $transactions,
        private AuditTrail $audit,
        private Clock $clock,
        private MessageCipher $cipher,
        private HistoricalEventEvidence $evidence,
    ) {
    }

    private function actor(?EntityId $expected = null): EntityId
    {
        $actor = $this->access->requirePermission(self::MANAGE);
        foreach (
            [self::MANAGE, "sis:finance:ledger", "sis:finance:read"] as $permission
        ) {
            $this->commands->assertActor($actor, $permission);
            if (!$this->roles->allows($actor->value, $permission)) {
                throw new AccessDeniedException();
            }
        }
        if ($expected !== null && $expected->value !== $actor->value) {
            throw new AccessDeniedException();
        }
        return $actor;
    }

    private function connection(EntityId $id, bool $lock = false): array
    {
        $row =
        $this->configuration->records->connection($id, $lock) ??
        throw new DomainException();
        $c = $this->configuration->connection($row);
        if (
            $c["provider"] !== "stripe" ||
            (!$c["live"] && !$this->policy->allowTest())
        ) {
            throw new AccessDeniedException();
        }
        return $c;
    }

    private function seal(#[\SensitiveParameter] array $p): string
    {
        return $this->cipher->seal(json_encode($p, JSON_THROW_ON_ERROR));
    }

    private function open(
        #[\SensitiveParameter] string $token,
        string $purpose,
        EntityId $actor,
    ): array {
        try {
            if (strlen($token) > 32768) {
                throw new \InvalidArgumentException();
            }
            $p = json_decode(
                $this->cipher->open($token),
                true,
                16,
                JSON_THROW_ON_ERROR,
            );
            if (
                $p["purpose"] !== $purpose ||
                $p["actor"] !== $actor->value ||
                !is_int($p["issued"])
            ) {
                throw new \InvalidArgumentException();
            }
            return $p;
        } catch (\Throwable) {
            throw new AccessDeniedException();
        }
    }

    private function fresh(array $p): void
    {
        $age = $this->clock->now()->getTimestamp() - $p["issued"];
        if ($age < 0 || $age >= 1200) {
            throw new ConcurrentModificationException(
                "Inspect and review this item again.",
            );
        }
    }

    public function connections(?EntityId $after = null): array
    {
        $actor = $this->actor();
        $rows = $this->configuration->records->connections($after);
        $items = [];
        foreach (array_slice($rows, 0, 20) as $row) {
            $c = $this->configuration->connection($row);
            $items[] = array_intersect_key(
                $c,
                array_flip([
                    "id",
                    "name",
                    "currency",
                    "merchant",
                    "live",
                    "asset",
                ]),
            );
        }
        $this->actor($actor);
        return [
            "items" => $items,
            "next_after" => count($rows) > 20 ? $rows[19]["id"] : null,
        ];
    }

    public function accounts(
        string $currency,
        string $kind,
        ?EntityId $after = null,
    ): array {
        $actor = $this->actor();
        if (!in_array($kind, ["asset", "expense"], true)) {
            throw new \InvalidArgumentException();
        }
        new \Domain\Finance\ValueObject\Money(0, $currency);
        $rows = $this->settlements->records->accounts($currency, $kind, $after);
        $this->actor($actor);
        $receivable =
        $this->control->book($currency)["definition"]["receivable"]["id"] ??
        null;
        return [
            "items" => array_values(
                array_filter(
                    array_slice($rows, 0, 20),
                    static fn(array $r): bool => $r["id"] !== $receivable,
                ),
            ),
            "next_after" => count($rows) > 20 ? $rows[19]["id"] : null,
        ];
    }

    public function directory(?EntityId $after = null): array
    {
        $actor = $this->actor();
        $rows = $this->settlements->records->page($after);
        $items = [];
        foreach (array_slice($rows, 0, 20) as $row) {
            $items[] = $this->settlements->load(new EntityId($row["id"]));
        }
        $this->actor($actor);
        return [
            "items" => $items,
            "next_after" => count($rows) > 20 ? $rows[19]["id"] : null,
        ];
    }

    public function show(EntityId $id): array
    {
        $actor = $this->actor();
        $result = $this->settlements->load($id) ?? throw new DomainException();
        $result['statement_close_id'] = $result['definition']['source']['kind'] === 'payout'
        ? \Domain\Payments\ValueObject\StatementCloseRules::id($result['definition']['source'])->value : null;
        $result["history"] = $this->settlements->history($id);
        if (count($result["history"]) !== $result["version"]) {
            throw new ConcurrentModificationException();
        }
        $result["lines"] = $this->lineSummary($result["definition"]);
        if (isset($result['definition']['existing_journal'])) {
            $result['existing_journal_current'] = $this->settlements->links()->current($result['definition']);
            $result['journal_allocations'] = $this->allocationSummary(
                new EntityId($result['definition']['journal_id']),
            );
        }
        $this->actor($actor);
        return $result;
    }

    public function inspect(
        EntityId $connection,
        string $kind,
        string $reference,
    ): array {
        $actor = $this->actor();
        if (!in_array($kind, ["transaction", "payout"], true)) {
            throw new \InvalidArgumentException();
        }
        SettlementSchema::providerId(
            $reference,
            $kind === "payout" ? "po" : "txn",
        );
        $c = $this->connection($connection);
        $s = $this->provider->settlement($c, $kind, $reference);
        SettlementSchema::source($s);
        if (
            ($kind === "transaction"
                ? $s["transaction_id"]
                : $s["payout_id"]) !== $reference
        ) {
            throw new DomainException();
        }
        if (
            $s["merchant"] !== $c["merchant"] ||
            $s["live"] !== $c["live"] ||
            $s["currency"] !== $c["currency"]
        ) {
            throw new DomainException();
        }
        $asset = $this->payments->clearing($s) ?? $c["asset"];
        $id = SettlementSchema::id($s);
        $old = $this->settlements->load($id);
        $this->actor($actor);
        return [
            "id" => $id->value,
            "source" => $s,
            "asset" => $asset,
            "existing" => $old,
            "source_token" => $this->seal([
                "purpose" => "settlement.source",
                "actor" => $actor->value,
                "issued" => $this->clock->now()->getTimestamp(),
                "source" => $s,
                "connection_id" => $connection->value,
                "connection_version" => $c["version"],
            ]),
        ];
    }

    private function account(
        string $id,
        string $kind,
        string $currency,
        string $receivable,
    ): array {
        $a = $this->control->records->account($id);
        if (
            $a["kind"] !== $kind ||
            $a["currency"] !== $currency ||
            $id === $receivable
        ) {
            throw new DomainException(
                "Choose a classified account in this currency, excluding student receivables.",
            );
        }
        return array_intersect_key(
            $a,
            array_flip(["id", "code", "title", "currency", "kind"]),
        );
    }

    public function journalChoices(string $currency, ?EntityId $after = null): array
    {
        $actor = $this->actor();
        new \Domain\Finance\ValueObject\Money(0, $currency);
        $rows = $this->settlements->records->journals($currency, $after);
        $budget = StatementAccountingSources::budget();
        $items = [];
        foreach (array_slice($rows, 0, 20) as $row) {
            $j = $this->settlements->links()->journal(new EntityId($row['id']), $budget);
            $state = $this->settlements->links()->load(new EntityId($row['id']), $budget);
            $summary = null;
            if ($j['eligible']) {
                try {
                    $summary = $this->allocationSummary(new EntityId($row['id']), $budget);
                } catch (\InvalidArgumentException) {
                    // Opposing lines on one account need separate institutional resolution.
                }
            }
            $items[] = array_intersect_key($j, array_flip(['id', 'reference', 'currency', 'posted_on'])) +
            ['available' => $summary !== null && !$summary['complete']
                && $state['version'] + count($state['active']) + 2 <= 64,
                'allocation_summary' => $summary];
        }
        $this->actor($actor);
        return ['items' => $items, 'next_after' => count($rows) > 20 ? $rows[19]['id'] : null];
    }

    private function allocationSummary(
        EntityId $journal,
        ?\Domain\Shared\EventSourcing\HistoryReadBudget $budget = null,
    ): array {
        $summary = $this->settlements->links()->summary($journal, $budget);
        foreach ($summary['remaining'] as &$line) {
            $account = $this->control->records->account($line['account_id']);
            $line['code'] = $account['code'];
            $line['title'] = $account['title'];
        }
        unset($line);
        return $summary;
    }

    public function review(string $sourceToken, array $input, string $reason): array
    {
        return $this->prepare($sourceToken, $input, $reason, null);
    }

    public function reviewAssociation(string $sourceToken, array $input, string $reason, EntityId $journal): array
    {
        return $this->prepare($sourceToken, $input, $reason, $journal);
    }

    private function prepare(
        string $sourceToken,
        array $input,
        string $reason,
        ?EntityId $journal,
    ): array {
        $actor = $this->actor();
        $p = $this->open($sourceToken, "settlement.source", $actor);
        $this->fresh($p);
        $s = $p["source"];
        $c = $this->connection(new EntityId($p["connection_id"]));
        $old = $this->settlements->load(SettlementSchema::id($s));
        if (
            $c["version"] !== $p["connection_version"] ||
            ($old !== null &&
                ($old["definition"]["action"] !== "correct" ||
                    $old["version"] >= 64 ||
                    LedgerSchema::hash($old["definition"]["source"]) !==
                        LedgerSchema::hash($s))) ||
            ($journal === null ? ($input["unrecorded"] ?? false) !== true :
                ($input["existing_confirmed"] ?? false) !== true)
        ) {
            throw new ConcurrentModificationException();
        }
        $book =
        $this->control->book($s["currency"]) ??
        throw new DomainException("Publish accounting controls first.");
        $receivable = $book["definition"]["receivable"]["id"];
        $original = $this->payments->clearing($s);
        $asset = $this->account(
            $original["id"] ?? $input["asset_id"],
            "asset",
            $s["currency"],
            $receivable,
        );
        $expense =
        SettlementSchema::cost($s) === 0
        ? null
        : $this->account(
            $input["expense_id"],
            "expense",
            $s["currency"],
            $receivable,
        );
        $bank =
        $s["kind"] !== "payout"
        ? null
        : $this->account(
            $input["bank_id"],
            "asset",
            $s["currency"],
            $receivable,
        );
        $d = [
            "source" => $s,
            "connection_id" => $p["connection_id"],
            "connection_version" => $p["connection_version"],
            "asset" => $asset,
            "expense" => $expense,
            "bank" => $bank,
            "posted_on" => $input["posted_on"],
            "bank_reference" =>
                $bank === null ? null : trim($input["bank_reference"]),
            "journal_id" =>
                $expense === null && $bank === null
                    ? null
                    : EntityId::generate()->value,
            "action" => "reconcile",
            "reverses" => null,
        ];
        if ($journal !== null) {
            $d['existing_journal'] = $this->settlements->links()->prepare(
                $d,
                $journal,
                ($input['allocate'] ?? false) === true,
            );
            $d['journal_id'] = $journal->value;
        }
        return $this->issue($d, $old["version"] ?? 0, $book, $reason, $actor);
    }

    public function reviewCorrection(
        EntityId $id,
        int $version,
        string $date,
        string $reason,
    ): array {
        $actor = $this->actor();
        $r = $this->settlements->load($id) ?? throw new DomainException();
        if (
            $r["version"] !== $version ||
            $r["definition"]["action"] !== "reconcile" ||
            $version >= 64
        ) {
            throw new ConcurrentModificationException();
        }
        $d = $r["definition"];
        $d["action"] = "correct";
        $d["reverses"] = $r["event_id"];
        if (isset($d['existing_journal']) && $date !== $d['posted_on']) {
            throw new \InvalidArgumentException(trans('Retain the original associated journal date.'));
        }
        $d["journal_id"] = isset($d['existing_journal']) ? $d['journal_id'] :
        ($d["journal_id"] === null ? null : EntityId::generate()->value);
        $d["posted_on"] = $date;
        $book =
        $this->control->book($d["source"]["currency"]) ??
        throw new DomainException();
        return $this->issue($d, $version, $book, $reason, $actor);
    }

    private function issue(
        array $d,
        int $version,
        array $book,
        string $reason,
        EntityId $actor,
    ): array {
        SettlementSchema::definition($d);
        if ($d["posted_on"] > $this->clock->now()->format("Y-m-d")) {
            throw new DomainException(
                "A reconciliation cannot post in the future.",
            );
        }
        if (!isset($d['existing_journal'])) {
            $this->control->accounting($d["source"]["currency"], $d["posted_on"]);
        }
        $reason = $this->commands->reason($reason);
        $p = [
            "purpose" => "settlement.review",
            "actor" => $actor->value,
            "issued" => $this->clock->now()->getTimestamp(),
            "definition" => $d,
            "version" => $version,
            "book_event" => $book["event_id"],
            "reason" => $reason,
            "operation" => EntityId::generate()->value,
            'journal_link_version' => isset($d['existing_journal'])
                ? $this->settlements->links()->load(new EntityId($d['journal_id']))['version'] : null,
        ];
        $this->actor($actor);
        return [
            "definition" => $d,
            "lines" => $this->lineSummary($d),
            "reason" => $reason,
            "review_token" => $this->seal($p),
        ];
    }

    private function lineSummary(array $d): array
    {
        if (isset($d['existing_journal']) && $d['action'] === 'correct') {
            return [];
        }
        return array_map(
            static fn(\Domain\Finance\LedgerLine $line): array => [
                "account_id" => $line->accountId->value,
                "minor" => $line->amount->minor,
            ],
            SettlementSchema::lines($d),
        );
    }

    private function result(array $d): array
    {
        return [
            "id" => SettlementSchema::id($d["source"])->value,
            "journal_id" => $d["journal_id"],
            "action" => $d["action"],
        ];
    }

    private function accepted(array $p, EntityId $actor): ?array
    {
        $operation = new EntityId($p["operation"]);
        $d = $p["definition"];
        $id = SettlementSchema::id($d["source"]);
        $accepted = $this->evidence->operationEvents($operation);
        if ($accepted !== null) {
            if (
                count($accepted) !== 1 ||
                !(
                    $accepted[0]->event instanceof
                    ProcessorSettlementWasRecorded
                ) ||
                $accepted[0]->context->actor?->value !== $actor->value ||
                $accepted[0]->context->reason !== $p["reason"] ||
                LedgerSchema::hash(
                    $accepted[0]->event->payload()["definition"],
                ) !== LedgerSchema::hash($d) ||
                (string) $accepted[0]->event->aggregateId() !== $id->value
            ) {
                throw new ConcurrentModificationException();
            }
            $this->settlements->load($id) ?? throw new DomainException();
            $this->actor($actor);
            return $this->result($d);
        }
        return null;
    }

    /** The result of this administrator's confirmed settlement review; records nothing. */
    public function confirmed(#[\SensitiveParameter] string $token): array
    {
        $actor = $this->actor();
        $p = $this->open($token, "settlement.review", $actor);
        SettlementSchema::definition($p["definition"]);
        return $this->transactions->run(function () use ($actor, $p): array {
            $this->roles->lock();
            $this->control->records->lock();
            $this->actor($actor);
            return $this->accepted($p, $actor)
                ?? throw new RecordNotFoundException(trans('No confirmed settlement matches this review.'));
        });
    }

    public function confirm(#[\SensitiveParameter] string $token): array
    {
        $actor = $this->actor();
        $p = $this->open($token, "settlement.review", $actor);
        $d = $p["definition"];
        SettlementSchema::definition($d);
        $operation = new EntityId($p["operation"]);
        $id = SettlementSchema::id($d["source"]);
        $accepted = $this->accepted($p, $actor);
        if ($accepted !== null) {
            return $accepted;
        }
        $this->fresh($p);
        if ($d["action"] === "reconcile") {
            $c = $this->connection(new EntityId($d["connection_id"]));
            if ($c["version"] !== $d["connection_version"]) {
                throw new ConcurrentModificationException();
            }
            $observed = $this->provider->settlement(
                $c,
                "transaction",
                $d["source"]["transaction_id"],
            );
            if (
                LedgerSchema::hash($observed) !==
                LedgerSchema::hash($d["source"])
            ) {
                throw new ConcurrentModificationException(
                    "The provider item changed. Inspect it again.",
                );
            }
        }
        return $this->transactions->run(function () use (
            $actor,
            $p,
            $d,
            $operation,
            $id,
        ): array {
            $this->roles->lock();
            $this->control->records->lock();
            $this->actor($actor);
            $accepted = $this->accepted($p, $actor);
            if ($accepted !== null) {
                return $accepted;
            }
            $this->fresh($p);
            $old = $this->settlements->load($id);
            if (($old["version"] ?? 0) !== $p["version"]) {
                throw new ConcurrentModificationException();
            }
            if ($d["action"] === "reconcile") {
                if (
                    $old !== null &&
                    ($old["definition"]["action"] !== "correct" ||
                        LedgerSchema::hash($old["definition"]["source"]) !==
                            LedgerSchema::hash($d["source"]))
                ) {
                    throw new ConcurrentModificationException();
                }
                $c = $this->connection(new EntityId($d["connection_id"]), true);
                if ($c["version"] !== $d["connection_version"]) {
                    throw new ConcurrentModificationException();
                }
                $original = $this->payments->clearing($d["source"]);
                if (
                    $original !== null &&
                    $original["id"] !== $d["asset"]["id"]
                ) {
                    throw new ConcurrentModificationException();
                }
            } else {
                $prior = $old["definition"];
                foreach (
                    ["posted_on", "journal_id", "action", "reverses"] as $field
                ) {
                    unset($prior[$field]);
                }
                $copy = $d;
                foreach (
                    ["posted_on", "journal_id", "action", "reverses"] as $field
                ) {
                    unset($copy[$field]);
                }
                if (
                    $old["event_id"] !== $d["reverses"] ||
                    LedgerSchema::hash($copy) !== LedgerSchema::hash($prior)
                ) {
                    throw new ConcurrentModificationException();
                }
            }
            $book =
                $this->control->book($d["source"]["currency"]) ??
                throw new DomainException();
            if ($book["event_id"] !== $p["book_event"]) {
                throw new ConcurrentModificationException();
            }
            foreach (
                ["asset" => "asset", "expense" => "expense", "bank" => "asset"] as $key => $kind
            ) {
                if ($d[$key] !== null) {
                    $now = $this->account(
                        $d[$key]["id"],
                        $kind,
                        $d["source"]["currency"],
                        $book["definition"]["receivable"]["id"],
                    );
                    if (
                        $d["action"] === "reconcile" &&
                        LedgerSchema::hash($now) !==
                            LedgerSchema::hash($d[$key])
                    ) {
                        throw new ConcurrentModificationException();
                    }
                }
            }
            $existing = isset($d['existing_journal']);
            if (
                $existing && ($p['journal_link_version'] ?? null) !==
                $this->settlements->links()->load(new EntityId($d['journal_id']))['version']
            ) {
                throw new ConcurrentModificationException();
            }
            if ($existing && $d['action'] === 'reconcile') {
                $reference = $this->settlements->links()->prepare(
                    $d,
                    new EntityId($d['journal_id']),
                    isset($d['existing_journal']['allocation']),
                );
                if (LedgerSchema::hash($reference) !== LedgerSchema::hash($d['existing_journal'])) {
                    throw new ConcurrentModificationException();
                }
            } elseif ($existing) {
                $this->settlements->links()->verify($d, current: false);
            }
            $accounting = $existing ? null : $this->control->accounting(
                $d['source']['currency'],
                $d['posted_on']
            );
            $context = new EventContext(
                $actor,
                $existing ? $this->clock->now() : new \DateTimeImmutable($d["posted_on"] . "T00:00:00+00:00"),
                $operation,
                reason: $p["reason"],
            );
            if ($existing) {
                $this->settlements->links()->record($d, $context);
            }
            $saved = $this->settlements->record(
                $id,
                $d,
                $p["version"],
                $context,
            );
            if (!$existing && $d["journal_id"] !== null) {
                $accounting["source"] = [
                    "kind" => "processor_settlement",
                    "settlement_id" => $id->value,
                    "event_id" => $saved["event_id"],
                ];
                $journal = Journal::post(
                    new JournalId($d["journal_id"]),
                    "SETTLE-" . $d["journal_id"],
                    new \DateTimeImmutable($d["posted_on"]),
                    SettlementSchema::lines($d),
                    $actor,
                    $accounting,
                );
                $this->journals->save($journal, $context);
            }
            $this->audit->record(
                $actor,
                "payment.settlement_" . $d["action"],
                $id,
            );
            $this->fresh($p);
            $this->actor($actor);
            if ($existing) {
                $this->settlements->links()->verify($d, current: $d['action'] === 'reconcile');
                if (
                    $this->settlements->links()->load(new EntityId($d['journal_id']))['version'] !==
                    $p['journal_link_version'] + 1
                ) {
                    throw new ConcurrentModificationException();
                }
            }
            $final = $this->settlements->load($id);
            if ($final["event_id"] !== $saved["event_id"]) {
                throw new ConcurrentModificationException();
            }
            return $this->result($d);
        });
    }
}
