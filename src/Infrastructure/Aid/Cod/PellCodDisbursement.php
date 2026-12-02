<?php

declare(strict_types=1);

namespace Infrastructure\Aid\Cod;

use Domain\Aid\Service\FederalExchangeLedger;
use Domain\Aid\Service\PellAwardService;
use Domain\Aid\Service\PellDisbursementSources;
use Domain\Aid\Service\PellFederalFence;
use Domain\Aid\Service\PellInstitutionPolicy;
use Domain\Aid\ValueObject\FederalSubmission;
use Domain\Aid\ValueObject\PellCashRules;
use Domain\Aid\ValueObject\PellDisbursementReportRules;
use Domain\Audit\Repository\AuditTrail;
use Domain\Access\Repository\AccessRepository;
use Domain\Finance\ValueObject\LedgerSchema;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Persistence\UnitOfWork;
use Domain\Shared\Security\StudentAccess;
use Domain\Shared\Service\Clock;
use Domain\Shared\ValueObject\EntityId;
use InvalidArgumentException;

use function Codefy\Framework\Helpers\trans;

/** School-originated actual reports retain their accepted federal identity and genuine local money sources. */
final readonly class PellCodDisbursement
{
    public function __construct(
        private PellAwardService $awards,
        private FederalExchangeLedger $exchanges,
        private PellDisbursementSources $sources,
        private PellInstitutionPolicy $institution,
        private AccessRepository $roles,
        private StudentAccess $access,
        private UnitOfWork $transactions,
        private AuditTrail $audit,
        private Clock $clock
    ) {
    }

    private function authority(EntityId $student): array
    {
        $scope = $this->awards->exchangeAuthority($student);
        foreach (['sis:aid:exchange:read', 'sis:aid:exchange:submit', 'sis:person:ssn:read'] as $duty) {
            if (
                $this->access->requirePermission($duty)->value !== $scope['actor_id'] ||
                !$this->roles->allows($scope['actor_id'], $duty)
            ) {
                throw new AccessDeniedException();
            }
        }
        return $scope;
    }

    public function build(
        EntityId $file,
        string $document,
        #[\SensitiveParameter] array $award,
        #[\SensitiveParameter] array $facts,
        bool $retained
    ): FederalSubmission {
        return $this->transactions->run(function () use ($file, $document, $award, $facts): FederalSubmission {
            $this->roles->lock();
            $student = new EntityId($award['student_id']);
            $scope = $this->authority($student);
            $result = $this->capture($file, $document, $award, $facts);
            $this->audit->record(new EntityId($scope['actor_id']), 'federal_exchange.financial_source_read', $file);
            $after = $this->capture($file, $document, $award, $facts);
            if (
                $scope !== $this->authority($student) || LedgerSchema::hash([$result->basis, $result->preview,
                $result->file->metadata()]) !== LedgerSchema::hash([$after->basis, $after->preview,
                    $after->file->metadata()])
            ) {
                throw new ConcurrentModificationException();
            }
            return $result;
        });
    }

    private static function position(#[\SensitiveParameter] array $r): array
    {
        $last = $r['history'][count($r['history']) - 1];
        return ['id' => $r['id'], 'version' => $r['version'], 'event_id' => $last['event_id'],
            'source_hash' => LedgerSchema::hash($r['state'])];
    }

    private function capture(
        EntityId $file,
        string $document,
        #[\SensitiveParameter] array $award,
        #[\SensitiveParameter] array $facts
    ): FederalSubmission {
        PellDisbursementReportRules::facts($facts, $award['year'], $this->clock->now()->format('Y-m-d'));
        $r = $this->awards->financialExchangeBasis(
            new EntityId($award['student_id']),
            $award['year'],
            $award['version']
        );
        $d = $r['definition'];
        $last = $r['history'][count($r['history']) - 1];
        if (
            $r['id'] !== $award['id'] || $last['event_id'] !== $award['event_id'] ||
            LedgerSchema::hash($d) !== $award['source_hash'] || LedgerSchema::hash($d['institution']) !==
                LedgerSchema::hash($this->institution->forYear($award['year']))
        ) {
            throw new ConcurrentModificationException();
        }
        $doc = new CodDocumentId($document);
        if (
            $doc->source() !== $d['institution']['source_routing_id'] ||
            new \DateTimeImmutable($doc->created()) > $this->clock->now()
        ) {
            throw new InvalidArgumentException();
        }
        $peers = array_column((new PellFederalFence($this->exchanges))->inspect($r), null, 'id');
        $origin = $peers[$facts['origin_id']] ?? throw new InvalidArgumentException();
        if (
            $origin['state']['request']['facts']['purpose'] !== 'origination' ||
            \Domain\Aid\Service\PellFederalReportChain::outcome($origin) !== 'A'
        ) {
            throw new InvalidArgumentException(trans('Select the genuinely accepted original Pell origination.'));
        }
        $inventory = $this->sources->capture($r);
        $credits = array_column($inventory['items'], null, 'credit_id');
        $selected = [];
        foreach ($facts['credit_ids'] as $id) {
            $selected[] = $credits[$id] ?? throw new InvalidArgumentException();
        }
        $first = $selected[0];
        foreach ($selected as $credit) {
            foreach (['source_id', 'disbursed_on', 'timezone', 'period_starts_on', 'period_ends_on'] as $key) {
                if ($credit[$key] !== $first[$key]) {
                    throw new InvalidArgumentException(
                        trans('Group only genuine credits for the same original date and period.')
                    );
                }
            }
        }
        $nodes = array_values(array_filter(
            \Domain\Aid\Service\PellFederalReportChain::nodes($peers),
            static fn(array $n): bool => $n['number'] === $facts['number']
        ));
        $predecessors = array_column($nodes, 'previous_id');
        $heads = array_values(array_filter($nodes, static fn(array $n): bool =>
            !in_array($n['id'], $predecessors, true)));
        if (count($heads) > 1) {
            throw new InvalidArgumentException(trans('Reconcile the competing federal processing links.'));
        }
        if (($heads[0]['id'] ?? null) !== $facts['previous_id']) {
            throw new ConcurrentModificationException(trans('Review the latest actual federal reporting checkpoint.'));
        }
        $chain = \Domain\Aid\Service\PellFederalReportChain::group($peers, $facts, $first['disbursed_on']);
        $previous = $chain['previous'];
        if (($previous['id'] ?? null) !== $facts['previous_id']) {
            throw new ConcurrentModificationException(trans('Review the latest actual federal reporting checkpoint.'));
        }
        $accepted = $chain['accepted'];
        $lastAccepted = $chain['last_accepted'];
        $nextSequence = $chain['next_sequence'];
        $inventoryPositions = array_map(self::position(...), array_values($peers));
        $sequence = $nextSequence;
        $amount = array_sum(array_column($selected, 'net_minor'));
        if ($sequence > 65 || (!$accepted && $amount === 0)) {
            throw new InvalidArgumentException(trans('An initial actual disbursement must be positive; reconcile ' .
                'exhausted sequences separately.'));
        }
        $today = $this->clock->now()->setTimezone(new \DateTimeZone($first['timezone']))->format('Y-m-d');
        $preparedOn = (new \DateTimeImmutable($doc->created()))
            ->setTimezone(new \DateTimeZone($first['timezone']))->format('Y-m-d');
        if (
            $facts['awareness_on'] > $today || $facts['awareness_on'] < $first['disbursed_on'] ||
            $first['disbursed_on'] > $today
        ) {
            throw new InvalidArgumentException();
        }
        $due = $accepted ? PellCashRules::codReportingDueOn(
            $facts['awareness_on'],
            PellCashRules::catalog($award['year'])
        )
        : min(array_column($selected, 'reporting_due_on'));
        $a = ['number' => $facts['number'], 'sequence' => $sequence, 'previous_sequence' => $lastAccepted,
            'previous_id' => $facts['previous_id'],
            'credit_ids' => $facts['credit_ids'], 'disbursed_on' => $first['disbursed_on'],
            'period_starts_on' => $first['period_starts_on'], 'period_ends_on' => $first['period_ends_on'],
            'amount_minor' => $amount, 'gross_minor' => array_sum(array_column($selected, 'gross_minor')),
            'reduced_minor' => array_sum(array_column($selected, 'reduced_minor')),
            'awareness_on' => $facts['awareness_on'], 'reporting_due_on' => $due,
            'timeliness' => $preparedOn > $due ? 'late' : 'within_window',
            'reviewed_on' => $preparedOn, 'timezone' => $first['timezone']];
        $program = $facts['program'];
        $lengthTag = ['years' => 'PublishedPgmLengthYears', 'months' => 'PublishedPgmLengthMonths',
            'weeks' => 'PublishedPgmLengthWeeks'][$program['length_unit']];
        $wire = ['Number' => $a['number'], 'DisbursementAmount' => self::money($amount),
            'DisbursementDate' => $a['disbursed_on'], 'DisbursementReleaseIndicator' => true,
            'DisbursementSequenceNumber' => $sequence, 'EnrollmentSchoolCode' => $facts['enrollment_school_code'],
            'PaymentPeriodStartDate' => $a['period_starts_on'], 'PaymentPeriodEndDate' => $a['period_ends_on'],
            'EnrollmentStatus' => $facts['enrollment_status'],
                'EnrollmentIntensity' => $facts['enrollment_intensity'], 'CIP' => [['Number' => 1,
                'ProgramCIPCode' => $program['cip_code'], $lengthTag => $program['length'],
                'WeeksProgramsAcademicYear' => $program['academic_weeks'], 'SpecialPrograms' => $program['special'],
                'ProgramCredentialLevel' => $program['credential']]], 'ProgramCIPCodeYear' => $program['cip_year']];
        $request = $origin['state']['request'];
        $originalFile = new \Domain\Aid\ValueObject\FederalFile(
            new EntityId($origin['id']),
            $request['file']['protocol'],
            'outbound',
            $request['file']['message_class'],
            $request['file']['mailbox'],
            $request['file']['external_id'],
            $request['wire']
        );
        $packet = (new CodPellCommonRecord())->disbursementPacket(
            $originalFile,
            $file,
            $doc,
            $wire,
            $d['institution']['source_kind']
        );
        $reductionEvents = [];
        foreach ($selected as $credit) {
            foreach ($credit['reductions'] as $reduction) {
                $reductionEvents[] = ['credit_id' => $credit['credit_id'], 'event_id' => $reduction['event_id'],
                    'amount_minor' => $reduction['amount_minor']];
            }
        }
        return new FederalSubmission(
            $packet,
            ['origin' => self::position($origin),
            'previous' => $previous['anchor'] ?? null,
            'previous_source' => $previous['source_kind'] ?? null,
            'financial_hash' => $inventory['basis_hash'], 'institution_hash' => LedgerSchema::hash($d['institution']),
            'inventory_hash' => LedgerSchema::hash($inventoryPositions),
            'reduction_events' => $reductionEvents,
            'software' => ['provider' => CodPellCommonRecord::SOFTWARE_PROVIDER,
                'version' => CodPellCommonRecord::SOFTWARE_VERSION]],
            array_replace($request['preview'], ['no_disbursements' => false, 'disbursement' => $a])
        );
    }

    private static function money(int $minor): string
    {
        if ($minor < 0 || $minor > 99999999) {
            throw new InvalidArgumentException();
        }
        return intdiv($minor, 100) . '.' . str_pad((string) ($minor % 100), 2, '0', STR_PAD_LEFT);
    }
}
