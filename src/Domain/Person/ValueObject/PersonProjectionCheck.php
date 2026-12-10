<?php

declare(strict_types=1);

namespace Domain\Person\ValueObject;

use Domain\Shared\EventSourcing\HistoryChainCheck;
use Domain\Shared\EventSourcing\HistoryFailureKind;
use Domain\Shared\ValueObject\EntityId;
use InvalidArgumentException;

/** Value-free operator result; current comparisons do not certify archive completeness. */
final readonly class PersonProjectionCheck
{
    /** @param list<string> $issues
     * @param list<string> $unrecordedComponents
     * @param array<string,PersonProfileViewIssue> $viewIssues */
    public function __construct(
        public string $status,
        public EntityId $person,
        public int $events,
        public ?int $position = null,
        public array $issues = [],
        public array $unrecordedComponents = [],
        public ?bool $earlierHistoryUnknown = null,
        public ?HistoryFailureKind $failureKind = null,
        public ?HistoryChainCheck $chainCheck = null,
        public ?PersonAccountLinkIssue $accountLinkIssue = null,
        public array $viewIssues = [],
    ) {
        $complete = in_array($status, ['verified', 'history_gaps'], true);
        if (
            !in_array($status, ['verified', 'history_gaps', 'unverified', 'changed', 'limited'], true) ||
            $events < 0 || $events > 2000 || ($position !== null && $position < 0) ||
            !array_is_list($issues) || array_diff($issues, [
                'journal', 'identity', 'account_link', 'contact', 'addresses', 'emergency_contacts',
                'education', 'unavailable',
            ]) !== [] || !array_is_list($unrecordedComponents) ||
            array_diff($unrecordedComponents, ['identity', 'contact']) !== [] ||
            ($status === 'unverified' ? $issues === [] : $issues !== []) ||
            ($complete && ($position === null || $earlierHistoryUnknown === null)) ||
            (!$complete && ($unrecordedComponents !== [] || $earlierHistoryUnknown !== null)) ||
            ($status === 'verified' && ($position === 0 || $unrecordedComponents !== [] || $earlierHistoryUnknown)) ||
            ($failureKind !== null && $issues !== ['journal']) ||
            ($chainCheck !== null && $failureKind === null) ||
            ($accountLinkIssue !== null && !in_array('account_link', $issues, true)) ||
            array_diff(array_keys($viewIssues), $issues) !== [] ||
            array_diff(array_keys($viewIssues), ['contact', 'addresses', 'emergency_contacts', 'education']) !== [] ||
            array_filter(
                $viewIssues,
                static fn(mixed $issue): bool => !$issue instanceof PersonProfileViewIssue,
            ) !== [] ||
            ($status === 'history_gaps' && !$earlierHistoryUnknown && $unrecordedComponents === [])
        ) {
            throw new InvalidArgumentException('Use a bounded, consistent person-verification result.');
        }
    }

    /** @return array<string,mixed> */
    public function describe(): array
    {
        return ['status' => $this->status, 'scope' => 'person_profile', 'person_reference' => $this->person->value,
            'position' => $this->position, 'events_checked' => $this->events, 'issues' => $this->issues,
            'unrecorded_components' => $this->unrecordedComponents,
            'earlier_history_unknown' => $this->earlierHistoryUnknown, 'records_changed' => false,
            ...$this->failureKind === null ? [] : ['failure_kind' => $this->failureKind->value],
            ...$this->chainCheck === null ? [] : ['chain_check' => $this->chainCheck->value],
            ...$this->accountLinkIssue === null ? [] : ['account_link_check' => $this->accountLinkIssue->value],
            ...$this->viewIssues === [] ? [] : [
                'profile_view_checks' => array_map(
                    static fn(PersonProfileViewIssue $issue): string => $issue->value,
                    $this->viewIssues,
                ),
            ],
        ];
    }
}
