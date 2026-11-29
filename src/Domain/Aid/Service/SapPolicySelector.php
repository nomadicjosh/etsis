<?php

declare(strict_types=1);

namespace Domain\Aid\Service;

use Domain\Aid\ValueObject\SapApplicabilityRules;
use Domain\Aid\ValueObject\SapPolicyRules;
use Domain\Finance\ValueObject\LedgerSchema;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\HistoryReadBudget;
use Domain\Shared\ValueObject\EntityId;
use Domain\Student\StudentProgram;

use function Codefy\Framework\Helpers\trans;

/** Internal immutable schedule reader; the assessment coordinator authorizes and holds the transaction. */
final readonly class SapPolicySelector
{
    public function __construct(private SapAssessmentLedger $ledger, public SapApplicability $applicability)
    {
    }

    public function verifySchedule(array $d, HistoryReadBudget $budget): void
    {
        SapPolicyRules::schedule($d);
        $loaded = [];
        foreach ($d['entries'] as $entry) {
            $ref = $entry['policy'];
            $policy = $loaded[$ref['id']] ??= $this->ledger->load(new EntityId($ref['id']), $budget);
            $pub = $policy['history'][$ref['version'] - 1] ?? throw new CorruptHistoryException();
            if (
                $pub['event_id'] !== $ref['event_id'] || $pub['definition']['kind'] !== 'policy' ||
                $pub['definition']['program']['id'] !== $d['program']['id'] ||
                $pub['definition']['name'] !== $entry['policy_name']
            ) {
                throw new CorruptHistoryException();
            }
        }
    }

    public function match(StudentProgram $pursuit, array $term, ?EntityId $load = null): array
    {
        $program = $pursuit->programId;
        $budget = SapCourseworkService::budget();
        $r = $this->ledger->load(SapPolicyRules::scheduleId($program), $budget);
        if ($r !== null && $r['definition']['kind'] !== 'schedule') {
            throw new CorruptHistoryException();
        }
        if ($r === null || !$r['definition']['active']) {
            throw new \InvalidArgumentException(trans(
                'Publish an active SAP program schedule before matching a policy.'
            ));
        }
        $this->verifySchedule($r['definition'], $budget);
        $categories = $this->applicability->collect($r['definition'], $pursuit, $term, $load, $budget);
        $entry = SapPolicyRules::entry($r['definition'], $term['ends_on'], SapApplicabilityRules::context($categories));
        if ($entry === null) {
            throw new \InvalidArgumentException(trans(
                'No SAP schedule period covers this review date and category. Review the schedule or ' .
                'select a policy manually.'
            ));
        }
        $p = $this->ledger->load(new EntityId($entry['policy']['id']), $budget) ?? throw new CorruptHistoryException();
        $pub = $p['history'][$entry['policy']['version'] - 1];
        if (!$p['definition']['active'] || !$pub['definition']['active']) {
            throw new \InvalidArgumentException(trans(
                'The scheduled SAP policy is retired. Review the program schedule.'
            ));
        }
        $last = $r['history'][count($r['history']) - 1];
        $snapshot = ['id' => $r['id'], 'version' => $r['version'], 'event_id' => $last['event_id'],
            'definition' => $r['definition']];
        return ['policy' => ['id' => $p['id'], 'version' => $pub['version'], 'definition' => $pub['definition']],
            'schedule' => $snapshot, 'window' => ['from' => $entry['from'], 'through' => $entry['through']],
            ...($categories === null ? [] : ['applicability' => $categories]),
            'selection_hash' => LedgerSchema::hash([$snapshot, $term, $entry['policy'], $p['version'],
                ...($categories === null ? [] : [$categories])])];
    }

    public function publication(EntityId $program, ?array $old, array $input): array
    {
        if (!array_is_list($input) || count($input) < 1 || count($input) > 20) {
            throw new \InvalidArgumentException();
        }
        $budget = SapCourseworkService::budget();
        $loaded = [];
        $entries = $basis = [];
        foreach ($input as $entry) {
            LedgerSchema::keys($entry, ['from', 'through', 'policy_id', 'policy_version',
                ...(array_key_exists('categories', $entry) ? ['categories'] : [])]);
            $p = $loaded[$entry['policy_id']] ??= $this->ledger->load(new EntityId($entry['policy_id']), $budget);
            $pub = $p['history'][$entry['policy_version'] - 1] ?? throw new \InvalidArgumentException();
            $ref = ['id' => $p['id'], 'version' => $pub['version'], 'event_id' => $pub['event_id']];
            $retained = array_any($old['entries'] ?? [], static fn(array $e): bool =>
                LedgerSchema::hash($e['policy']) === LedgerSchema::hash($ref));
            if (
                $pub['definition']['kind'] !== 'policy' || $pub['definition']['program']['id'] !== $program->value ||
                (!$retained && (!$p['definition']['active'] || !$pub['definition']['active'] ||
                    $p['version'] !== $entry['policy_version']))
            ) {
                throw new \InvalidArgumentException(trans(
                    'Choose a current policy for this program or retain an original scheduled ' .
                    'publication.'
                ));
            }
            $categories = [];
            if (array_key_exists('categories', $entry)) {
                $categories = ['categories' => $this->applicability->categories($entry['categories'])];
                foreach ($old['entries'] ?? [] as $earlier) {
                    $c = $earlier['categories'] ?? null;
                    if (
                        $c !== null && ($c['cohort']['id'] ?? null) === $entry['categories']['cohort_year_id'] &&
                        $c['load_code'] === $entry['categories']['load_code']
                    ) {
                        $categories = ['categories' => $c];
                        break;
                    }
                }
            }
            $entries[] = $categories + ['from' => $entry['from'], 'through' => $entry['through'], 'policy' => $ref,
                'policy_name' => $pub['definition']['name']];
            $basis[] = [$ref, $p['version'], ...($categories === [] ? [] : [$categories])];
        }
        return [$entries, $basis];
    }
}
