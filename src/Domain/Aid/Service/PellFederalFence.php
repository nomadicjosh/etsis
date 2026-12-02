<?php

declare(strict_types=1);

namespace Domain\Aid\Service;

use Domain\Finance\ValueObject\LedgerSchema;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\HistoryReadBudget;
use Domain\Shared\ValueObject\DerivedIdentity;
use Domain\Shared\ValueObject\EntityId;

use function Codefy\Framework\Helpers\trans;

/** The protected parent keeps every child identity; deleting an index row cannot hide a submission. */
final readonly class PellFederalFence
{
    public function __construct(public FederalExchangeLedger $exchanges)
    {
    }

    public static function operation(EntityId $operation): EntityId
    {
        return DerivedIdentity::from($operation, "sis.pell_exchange_link");
    }

    public static function verify(#[\SensitiveParameter] array $parent, #[\SensitiveParameter] array $child): void
    {
        $r = $child["state"]["request"];
        $original =
        $parent["history"][$r["award"]["version"] - 1] ??
        throw new CorruptHistoryException();
        $link =
        $parent["history"][$r["award"]["version"]] ??
        throw new CorruptHistoryException();
        $first = $child["history"][0];
        if (
            $parent["id"] !== $r["award"]["id"] ||
            $original["event_id"] !== $r["award"]["event_id"] ||
            LedgerSchema::hash($original["definition"]) !==
                $r["award"]["source_hash"] ||
            $original["definition"]["student_id"] !== $r["student_id"] ||
            $original["definition"]["person_id"] !== $r["person_id"] ||
            $original["definition"]["year"] !== $r["year"] ||
            LedgerSchema::hash($original["definition"]["institution"]) !==
                LedgerSchema::hash($r["institution"]) ||
            $original["definition"]["total_minor"] !==
                $r["preview"]["amount_minor"] ||
            !in_array(
                $child["id"],
                $parent["definition"]["exchange_ids"],
                true,
            ) ||
            $link["kind"] !== "link_exchange" ||
            $link["definition"]["exchange_ids"] !== [
                ...$original["definition"]["exchange_ids"],
                $child["id"],
            ] ||
            $link["operation_id"] !==
                self::operation(new EntityId($first["operation_id"]))->value ||
            $link["actor_id"] !== $first["actor_id"] ||
            $link["reason"] !== $first["reason"] ||
            $link["basis_hash"] !== $first["basis_hash"] ||
            $link["input_hash"] !== $first["input_hash"]
        ) {
            throw new CorruptHistoryException();
        }
    }

    public function inspect(#[\SensitiveParameter] array $parent, ?HistoryReadBudget $budget = null): array
    {
        $budget ??= new HistoryReadBudget(
            maximumEvents: 1024,
            maximumBytes: 8388608,
            maximumMilliseconds: 4000,
        );
        $items = [];
        foreach ($parent["definition"]["exchange_ids"] as $id) {
            $child =
            $this->exchanges->load(new EntityId($id), $budget) ??
            throw new CorruptHistoryException();
            self::verify($parent, $child);
            $items[] = $child;
        }
        return $items;
    }

    public function hasExceptions(#[\SensitiveParameter] array $parent): bool
    {
        $peers = $this->inspect($parent);
        foreach ($peers as $file) {
            if (
                in_array($file['state']['status'], ['review_required', 'web_review_required'], true) ||
                !\Domain\Aid\ValueObject\PellWebReconciliationRules::covered($file['state']) ||
                ($file['state']['status'] === 'resolved_rejection' &&
                    !\Domain\Aid\ValueObject\PellOriginationRejectionRules::current($file['state'])) ||
                ($file['state']['status'] === 'corrected_reconciled' &&
                    !\Domain\Aid\ValueObject\PellCorrectionReconciliationRules::current($file['state'])) ||
                ($file['state']['status'] === 'resolved_retry' &&
                    !PellFederalReportChain::resolutionCurrent($file, $peers))
            ) {
                return true;
            }
        }
        return false;
    }

    public function blocked(#[\SensitiveParameter] array $parent, ?EntityId $except = null): bool
    {
        foreach ($this->inspect($parent) as $child) {
            if (
                $child["id"] !== $except?->value &&
                $child["state"]["status"] !== "released" &&
                !\Domain\Aid\ValueObject\PellOriginationRejectionRules::current($child['state'])
            ) {
                return true;
            }
        }
        return false;
    }

    public function requireAvailable(
        #[\SensitiveParameter] array $parent,
        ?EntityId $except = null,
    ): void {
        if ($this->blocked($parent, $except)) {
            throw new \InvalidArgumentException(
                trans(
                    "Reconcile the retained federal submission before changing this Pell authorization.",
                ),
            );
        }
    }
}
