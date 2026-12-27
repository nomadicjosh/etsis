<?php

declare(strict_types=1);

namespace Domain\ServiceFee\Service;

use Domain\Admissions\Repository\AdmissionsRepository;
use Domain\Admissions\Repository\ApplicationFormRepository;
use Domain\Audit\Repository\AuditTrail;
use Domain\Catalog\Repository\CatalogYearRepository;
use Domain\Gradebook\ValueObject\PublishedGradeId;
use Domain\Portal\Repository\PaymentRepository;
use Domain\ServiceFee\ServiceFee;
use Domain\ServiceFee\Event\ServiceFeeDecisionWasRecorded;
use Domain\ServiceFee\Repository\ServiceFeeRepository;
use Domain\ServiceFee\ValueObject\FeePolicy;
use Domain\ServiceFee\ValueObject\FeeSchema;
use Domain\Shared\EventSourcing\EventContext;
use Domain\Shared\EventSourcing\HistoricalEventEvidence;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Exception\RecordNotFoundException;
use Domain\Shared\Exception\ValidationException;
use Domain\Shared\Persistence\UnitOfWork;
use Domain\Shared\Security\StudentAccess;
use Domain\Shared\Service\Clock;
use Domain\Shared\Service\ReviewProof;
use Domain\Shared\ValueObject\EntityId;
use Domain\Student\Repository\StudentRecordRepository;

use function Codefy\Framework\Helpers\trans;

final readonly class ServiceFeeService
{
    public const string MANAGE = "sis:fees:manage";
    public const string CONFIGURE = "sis:fees:configure";
    /** Moving fee money to a student account also changes that account. */
    public const string CREDIT = 'sis:finance:post';
    private const array DECISIONS = [
        'payment', 'waive', 'void_waiver', 'refund', 'credit', 'reassess', 'void_payment', 'void_refund', 'void_credit',
    ];
    /** Corrections of a staff payment, completed refund or account credit recorded in error. */
    private const array CORRECTIONS = ['void_payment', 'void_refund', 'void_credit'];
    public function __construct(
        private ServiceFeeRepository $records,
        private ServiceFeeLedger $ledger,
        private HistoricalEventEvidence $evidence,
        private AdmissionsRepository $admissions,
        private StudentRecordRepository $students,
        private CatalogYearRepository $catalogs,
        private ApplicationFormRepository $forms,
        private StudentAccess $access,
        private UnitOfWork $transactions,
        private AuditTrail $audit,
        private Clock $clock,
        private ReviewProof $proofs,
        private \Domain\User\Service\OwnerEmailVerification $verification,
        private PaymentRepository $payments,
        private \Domain\Finance\Repository\AccountRepository $accounts,
    ) {
    }
    public function policies(): array
    {
        $actor = $this->access->requirePermission(self::CONFIGURE);
        $policies = [
            "application" => ['purpose' => 'application'] + $this->records->policy("application")->values(),
            "transcript" => ['purpose' => 'transcript'] + $this->records->policy("transcript")->values(),
        ];
        if ($this->access->requirePermission(self::CONFIGURE)->value !== $actor->value) {
            throw new AccessDeniedException();
        }
        return $policies;
    }
    public function savePolicy(
        string $purpose,
        int $version,
        int $minor,
        string $currency,
        bool $waivers,
    ): array {
        FeeSchema::purpose($purpose);
        $actor = $this->access->requirePermission(self::CONFIGURE);
        if ($version < 0 || $version >= 2000000000) {
            throw new \InvalidArgumentException("Invalid fee policy version.");
        }
        $policy = new FeePolicy($version + 1, $minor, $currency, $waivers);
        return $this->transactions->run(function () use (
            $purpose,
            $version,
            $policy,
            $actor,
        ): array {
            if ($this->records->policy($purpose)->revision !== $version) {
                throw new ConcurrentModificationException(
                    "This fee policy changed. Reload it.",
                );
            }
            $this->records->savePolicy($purpose, $policy, $version);
            $this->audit->record(
                $actor,
                "service_fee.policy_changed",
                PublishedGradeId::forVersion(
                    new EntityId("00000000000000000000000001"),
                    "fee.policy." . $purpose,
                ),
            );
            $this->access->requirePermission(self::CONFIGURE);
            if ($actor->value !== $this->access->authenticatedUserId()->value) {
                throw new AccessDeniedException();
            }
            if (
                $this->records->policy($purpose)->values() !== $policy->values()
            ) {
                throw new ConcurrentModificationException(
                    "The fee policy changed during its audit. Reload it.",
                );
            }
            return $policy->values();
        });
    }
    public function prepare(
        EntityId $person,
        string $purpose,
        array $target,
        string $channel,
    ): array {
        $actor = $this->authorize($person, $channel);
        FeeSchema::purpose($purpose);
        FeeSchema::target($purpose, $target);
        return $this->transactions->run(function () use (
            $person,
            $purpose,
            $target,
            $channel,
            $actor,
        ): array {
            [$owner, $labels, $existing] = $this->assessmentTarget(
                $person,
                $purpose,
                $target,
                $channel,
                $actor,
            );
            if ($existing !== null) {
                return $this->show(new EntityId($existing["id"]), $channel);
            }
            $policy = $this->records->policy($purpose);
            if ($policy->minor === 0) {
                return [
                    "required" => false,
                    "fee_id" => null,
                    "cleared" => true,
                ];
            }
            $id = EntityId::generate();
            $operation = PublishedGradeId::forVersion(
                $id,
                "service.fee.assess",
            );
            $details = [
                "person_id" => $person->value,
                "owner_id" => $owner->value,
                "purpose" => $purpose,
                "target" => $target,
                "labels" => $labels,
                "policy" => $policy->values(),
            ];
            $reason =
                "Service fee assessed for the selected application intake or official transcript request.";
            $this->audit->record($actor, "service_fee.assessed", $id);
            $this->authorize($person, $channel, $actor);
            if (
                $policy->values() !==
                    $this->records->policy($purpose)->values() ||
                $owner->value !==
                    $this->admissions->person($person)->ownerUserId?->value ||
                $labels !==
                    $this->target($person, $purpose, $target, $channel, $owner)
            ) {
                throw new ConcurrentModificationException(
                    "The fee target or policy changed. Review it again.",
                );
            }
            $this->ledger->record(
                $id,
                $operation,
                "assess",
                $details,
                0,
                new EventContext(
                    $actor,
                    $this->clock->now(),
                    $operation,
                    reason: $reason,
                ),
            );
            return $this->show($id, $channel);
        });
    }

    /**
     * Reads back what prepare left for this person and target without recording anything.
     *
     * It takes the same permission, person lock and target checks as prepare, then returns
     * the active assessment, or the cleared answer when the published fee is zero.
     */
    public function prepared(
        EntityId $person,
        string $purpose,
        array $target,
        string $channel,
    ): array {
        $actor = $this->authorize($person, $channel);
        FeeSchema::purpose($purpose);
        FeeSchema::target($purpose, $target);
        return $this->transactions->run(function () use (
            $person,
            $purpose,
            $target,
            $channel,
            $actor,
        ): array {
            [, , $existing] = $this->assessmentTarget(
                $person,
                $purpose,
                $target,
                $channel,
                $actor,
            );
            if ($existing !== null) {
                return $this->show(new EntityId($existing["id"]), $channel);
            }
            if ($this->records->policy($purpose)->minor === 0) {
                return [
                    "required" => false,
                    "fee_id" => null,
                    "cleared" => true,
                ];
            }
            throw new RecordNotFoundException(
                trans("No fee was prepared for this request."),
            );
        });
    }

    /**
     * Locks the person and resolves the fee owner, target labels and any active assessment.
     *
     * @return array{0: EntityId, 1: array, 2: ?array}
     */
    private function assessmentTarget(
        EntityId $person,
        string $purpose,
        array $target,
        string $channel,
        EntityId $actor,
    ): array {
        $this->admissions->lockPerson($person);
        $this->authorize($person, $channel, $actor);
        $p = $this->admissions->person($person);
        $owner = $p->ownerUserId ?? throw new AccessDeniedException();
        $labels = $this->target(
            $person,
            $purpose,
            $target,
            $channel,
            $owner,
        );
        $existing = $this->records->active(
            $person,
            $owner,
            $purpose,
            $target,
        );
        return [$owner, $labels, $existing];
    }

    /**
     * Reads back a saved fee policy at the revision its save produced, without recording anything.
     */
    public function savedPolicy(string $purpose, int $revision): array
    {
        FeeSchema::purpose($purpose);
        $actor = $this->access->requirePermission(self::CONFIGURE);
        $policy = $this->records->policy($purpose);
        if ($policy->revision !== $revision) {
            throw new ConcurrentModificationException(
                trans("This fee policy changed. Reload it."),
            );
        }
        if ($this->access->requirePermission(self::CONFIGURE)->value !== $actor->value) {
            throw new AccessDeniedException();
        }
        return $policy->values();
    }

    /** Read only the original application fee clearance for the open staff intake. */
    public function applicationClearance(
        EntityId $person,
        EntityId $fee,
        EntityId $program,
        EntityId $term,
    ): array {
        $actor = $this->authorize($person, 'staff');
        if ($this->access->requirePermission('sis:admissions:manage')->value !== $actor->value) {
            throw new AccessDeniedException();
        }
        return $this->transactions->run(function () use ($person, $fee, $program, $term, $actor): array {
            $this->admissions->lockPerson($person);
            $owner = $this->admissions->person($person)->ownerUserId ?? throw new AccessDeniedException();
            $target = ['program_id' => $program->value, 'term_id' => $term->value];
            $active = $this->records->active($person, $owner, 'application', $target);
            if (($active['id'] ?? null) !== $fee->value) {
                throw new AccessDeniedException();
            }
            $root = $this->ledger->load($fee);
            $state = $root->state();
            $assessment = $state['assessment'];
            if (
                $assessment['person_id'] !== $person->value
                || $assessment['owner_id'] !== $owner->value
                || $assessment['purpose'] !== 'application'
                || FeeSchema::hash($assessment['target']) !== FeeSchema::hash($target)
                || $state['applied_to'] !== null
                || $this->access->requirePermission('sis:admissions:manage')->value !== $actor->value
            ) {
                throw new AccessDeniedException();
            }
            $this->authorize($person, 'staff', $actor);
            return [
                'person_id' => $person->value,
                'fee_id' => $fee->value,
                'target' => $target,
                'cleared' => $root->cleared(),
            ];
        });
    }

    public function show(EntityId $fee, string $channel): array
    {
        $row =
        $this->records->find($fee) ??
        throw new RecordNotFoundException("Fee not found.");
        $person = new EntityId($row["person_id"]);
        $actor = $this->authorize($person, $channel);
        return $this->transactions->run(function () use (
            $fee,
            $person,
            $channel,
            $actor,
        ): array {
            $this->admissions->lockPerson($person);
            $root = $this->ledger->load($fee);
            $s = $root->state();
            $a = $s["assessment"];
            if (
                $a["person_id"] !== $person->value ||
                ($channel === "owner" && $a["owner_id"] !== $actor->value)
            ) {
                throw new AccessDeniedException();
            }
            $context = [];
            if ($channel === 'staff') {
                $context['person_id'] = $person->value;
                if ($a['purpose'] === 'application') {
                    $student = $this->linkedStudent($person, $actor);
                    if ($student !== null) {
                        $context['linked_student_id'] = $student->value;
                    }
                }
            }
            if ($channel === 'staff') {
                $context += $this->creditOptions($root, $person, $actor);
                $context += $this->correctionOptions($root, $actor);
                $ended = $s['applied_to'] === null
                    ? null : $this->records->serviceEnded($a['purpose'], new EntityId($s['applied_to']));
                if ($ended !== null) {
                    $context['service_ended'] = $ended;
                }
            }
            $currentPolicy = $this->records->policy($a['purpose']);
            $policyChanged = $currentPolicy->revision !== $a['policy']['revision'];
            if ($channel === 'staff' && $policyChanged) {
                $context['published_policy'] = $currentPolicy->values();
                $block = $this->reassessmentBlock($root, $fee, $person, $currentPolicy);
                $context += $block === null ? ['can_reassess' => true] : ['reassessment_block' => $block];
            }
            $this->authorize($person, $channel, $actor);
            return [
                ...$context,
                "required" => true,
                "fee_id" => $fee->value,
                "purpose" => $a["purpose"],
                "target" => $a["target"],
                "labels" => $a["labels"],
                "policy" => $a["policy"],
                'policy_changed' => $policyChanged,
                ...($root->reassessed() ? ['reassessed' => true] : []),
                "cleared" => $s["cleared"],
                "waived" => $s["waived"],
                ...($channel === 'staff' && $root->correctableWaiver() !== null
                    ? ['correctable_waiver_id' => $root->correctableWaiver()] : []),
                "net_minor" => $s["net_minor"],
                'bank_returns' => array_map(static fn (array $r): array => [
                    'payment_id' => $r['payment_id'], 'minor' => $r['minor'],
                ], array_values($s['bank_returns'] ?? [])),
                "applied_to" => $s["applied_to"],
                "version" => $root->playhead(),
                'accounting' => $channel === 'staff'
                    ? (($a['accounting'] ?? null) === null ? 'unmapped' : 'retained') : null,
                "payments" => array_map(
                    static fn(array $r): array => array_intersect_key(
                        $r,
                        array_flip(
                            $channel === "staff"
                                ? [
                                    "payment_id",
                                    "minor",
                                    "currency",
                                    "channel",
                                    "method",
                                    "reference",
                                ]
                                : [
                                    "payment_id",
                                    "minor",
                                    "currency",
                                    "channel",
                                ],
                        ),
                    ),
                    array_values(array_diff_key($s["payments"], $s['corrected']['payment'] ?? [])),
                ),
                "refunds" => array_values(
                    array_map(
                        static fn(array $r): array => array_intersect_key(
                            $r,
                            array_flip(
                                $channel === "staff"
                                    ? ["payment_id", "minor", "reference"]
                                    : ["payment_id", "minor"],
                            ),
                        ),
                        array_diff_key($s["refunds"], $s['corrected']['refund'] ?? []),
                    ),
                ),
                'credits' => array_values(array_map(
                    static fn(array $r): array => array_intersect_key($r, array_flip(
                        $channel === 'staff' ? ['payment_id', 'minor', 'account_id'] : ['payment_id', 'minor']
                    )),
                    array_diff_key($s['credits'] ?? [], $s['corrected']['credit'] ?? []),
                )),
                ...($this->correctedEntries($s, $channel) === []
                    ? [] : ['corrected' => $this->correctedEntries($s, $channel)]),
            ];
        });
    }

    /**
     * Payments, completed refunds and account credits corrected as recorded in error. They stay in history but
     * no longer count toward the fee; owners see the amount and kind without staff reasons or references.
     *
     * @return list<array<string, mixed>>
     */
    private function correctedEntries(array $s, string $channel): array
    {
        $items = [];
        foreach (['payment' => 'payments', 'refund' => 'refunds', 'credit' => 'credits'] as $kind => $key) {
            foreach (array_keys($s['corrected'][$kind] ?? []) as $id) {
                $entry = $s[$key][$id];
                $items[] = ['action' => $kind, 'payment_id' => $entry['payment_id'], 'minor' => $entry['minor']]
                + ($channel !== 'staff' ? [] : ['id' => $id] + array_intersect_key(
                    $entry,
                    array_flip(['reference', 'account_id']),
                ));
            }
        }
        return $items;
    }

    /**
     * Entries staff may correct as recorded in error now. Correcting account credit also changes the student
     * account, so those entries appear only for staff who may post to accounts and read the student.
     *
     * @return array<string, mixed>
     */
    private function correctionOptions(ServiceFee $root, EntityId $actor): array
    {
        try {
            $this->creditDuty($actor);
            $accounts = true;
        } catch (AccessDeniedException) {
            $accounts = false;
        }
        $s = $root->state();
        $items = [];
        foreach ($root->correctable() as $item) {
            if ($item['action'] === 'void_credit' && !$accounts) {
                continue;
            }
            $entry = match ($item['action']) {
                'void_payment' => $s['payments'][$item['id']],
                'void_refund' => $s['refunds'][$item['id']],
                default => $s['credits'][$item['id']],
            };
            $items[] = $item + array_intersect_key($entry, array_flip(['reference', 'account_id']));
        }
        return $items === [] ? [] : ['correctable' => $items];
    }

    /**
     * Staff choices for moving paid money to the student account: the accounts in the fee currency, or why
     * none can receive it. Only for staff who may also read the student and post to accounts.
     *
     * @return array<string, mixed>
     */
    private function creditOptions(ServiceFee $root, EntityId $person, EntityId $actor): array
    {
        try {
            $this->creditDuty($actor);
        } catch (AccessDeniedException) {
            return [];
        }
        $state = $root->state();
        if ($state['payments'] === []) {
            return [];
        }
        $block = $this->creditBlock($root, $person);
        if ($block !== null) {
            return ['credit_block' => $block];
        }
        $student = $this->admissions->studentForPerson($person) ?? throw new AccessDeniedException();
        $accounts = $this->records->creditAccounts($student, $state['assessment']['policy']['currency']);
        $this->creditDuty($actor);
        return $accounts === [] ? ['credit_block' => 'no_account'] : ['credit_accounts' => $accounts];
    }
    public function page(
        EntityId $person,
        string $channel,
        ?EntityId $after = null,
        ?string $purpose = null,
        ?EntityId $fee = null,
    ): array {
        $actor = $this->authorize($person, $channel);
        $owner = $channel === 'owner' ? $actor : null;
        if ($purpose !== null) {
            FeeSchema::purpose($purpose);
        }
        if ($after !== null && $fee !== null) {
            throw new \InvalidArgumentException('Choose a fee or a page boundary.');
        }
        $rows = [];
        $reference = $fee ?? $after;
        if ($reference !== null) {
            $record = $this->records->find($reference);
            $matches = (
                $record !== null && $record['person_id'] === $person->value
                && ($owner === null || $record['owner_user_id'] === $owner->value)
                && ($purpose === null || $record['purpose'] === $purpose)
            );
            if (!$matches && $after !== null) {
                throw new AccessDeniedException();
            }
            if ($after !== null) {
                $this->verifyPageAssessment($after, $person, $owner, $purpose);
            }
            if ($fee !== null && $matches) {
                $rows[] = $record;
            }
        }
        if ($fee === null) {
            $rows = $this->records->page($person, $owner, $after, $purpose);
        }
        $items = [];
        foreach ($rows as $index => $row) {
            if (
                $row['person_id'] !== $person->value || ($owner !== null && $row['owner_user_id'] !== $owner->value)
                || ($purpose !== null && $row['purpose'] !== $purpose)
            ) {
                throw new AccessDeniedException();
            }
            $id = new EntityId($row['id']);
            if ($index === 10) {
                $this->verifyPageAssessment($id, $person, $owner, $purpose);
                break;
            }
            $data = $this->show($id, $channel);
            if (
                ($channel === 'staff' && $data['person_id'] !== $person->value)
                || $data['purpose'] !== $row['purpose']
            ) {
                throw new AccessDeniedException();
            }
            $items[] = $data;
        }
        $this->authorize($person, $channel, $actor);
        return [
            'items' => $items,
            'next_after' => count($rows) > 10 ? $rows[9]['id'] : null,
            'person_id' => $person->value,
            'after' => $after?->value,
            ...($purpose === null ? [] : ['purpose' => $purpose]),
            ...($fee === null ? [] : ['fee_id' => $fee->value]),
        ];
    }

    private function verifyPageAssessment(
        EntityId $fee,
        EntityId $person,
        ?EntityId $owner,
        ?string $purpose,
    ): void {
        $assessment = $this->ledger->load($fee)->state()['assessment'];
        if (
            ($assessment['person_id'] ?? null) !== $person->value
            || ($owner !== null && $assessment['owner_id'] !== $owner->value)
            || ($purpose !== null && $assessment['purpose'] !== $purpose)
        ) {
            throw new AccessDeniedException();
        }
    }

    public function timeline(
        EntityId $fee,
        string $channel,
        int $before = 201,
        ?int $paymentVersion = null,
        ?int $adjustmentVersion = null,
    ): array {
        $invalidPayment = $paymentVersion !== null && (
            $before !== 201 || $paymentVersion < 2 || $paymentVersion >= $before
        );
        $invalidAdjustment = $adjustmentVersion !== null && (
            $paymentVersion === null || $adjustmentVersion <= $paymentVersion || $adjustmentVersion >= $before
        );
        if ($before < 1 || $before > 201 || $invalidPayment || $invalidAdjustment) {
            throw new \InvalidArgumentException("Invalid fee history page.");
        }
        $row = $this->records->find($fee) ?? throw new RecordNotFoundException();
        $person = new EntityId($row['person_id']);
        $actor = $this->authorize($person, $channel);
        return $this->transactions->run(function () use (
            $fee,
            $channel,
            $before,
            $person,
            $actor,
            $paymentVersion,
            $adjustmentVersion,
        ): array {
            $this->admissions->lockPerson($person);
            $this->authorize($person, $channel, $actor);
            if ($channel === 'staff') {
                $this->audit->record($actor, 'service_fee.history_read', $fee);
            }
            if (($this->records->find($fee)['person_id'] ?? null) !== $person->value) {
                throw new RecordNotFoundException();
            }
            $this->authorize($person, $channel, $actor);
            [$root, $events] = $this->ledger->decisions($fee, $before, $channel === 'staff', $paymentVersion);
            $assessment = $root->state()['assessment'];
            if (
                ($assessment['person_id'] ?? null) !== $person->value
                || ($channel === 'owner' && $assessment['owner_id'] !== $actor->value)
            ) {
                throw new AccessDeniedException();
            }
            $items = array_slice($events, 0, 20);
            $this->authorize($person, $channel, $actor);
            if ($paymentVersion !== null) {
                $payment = array_pop($events);
                if (($payment['action'] ?? null) !== 'payment' || $payment['version'] !== $paymentVersion) {
                    throw new RecordNotFoundException();
                }
                $refund = $credit = $return = $corrected = 0;
                $selected = [];
                $adjustments = [];
                foreach (array_reverse($events) as $item) {
                    $adjustments[] = [
                        'version' => $item['version'],
                        'action' => $item['action'],
                        'payment_version' => $item['payment_version'],
                        'recorded_at' => $item['recorded_at'],
                        'minor' => $item['minor'],
                        'currency' => $item['currency'],
                        ...(isset($item['corrects_version']) ? ['corrects_version' => $item['corrects_version']] : []),
                    ];
                    // Corrections restore a refund or credit recorded in error, or remove the payment itself.
                    match ($item['action']) {
                        'refund' => $refund += $item['minor'],
                        'void_refund' => $refund -= $item['minor'],
                        'credit' => $credit += $item['minor'],
                        'void_credit' => $credit -= $item['minor'],
                        'void_payment' => $corrected += $item['minor'],
                        default => $return += $item['minor'],
                    };
                    if ($item['version'] === $adjustmentVersion) {
                        $selected = [
                            'adjustment' => $item,
                            'payment_net_after_minor' => $payment['minor'] - $refund - $credit - $return - $corrected,
                        ];
                    }
                }
                if ($adjustmentVersion !== null && $selected === []) {
                    throw new RecordNotFoundException();
                }
                return [
                    'fee_id' => $fee->value,
                    'payment' => $payment,
                    'adjustments' => $adjustments,
                    'refund_minor' => $refund,
                    ...($credit === 0 ? [] : ['credit_minor' => $credit]),
                    'bank_return_minor' => $return,
                    ...($corrected === 0 ? [] : ['corrected_minor' => $corrected]),
                    ...$selected,
                ];
            }
            return [
                'fee_id' => $fee->value,
                'before' => $before,
                'items' => $items,
                'next_before' => count($events) > 20 ? $items[19]['version'] : null,
            ];
        });
    }

    public function review(
        EntityId $fee,
        string $action,
        array $details,
        string $reason,
    ): array {
        $this->reason($reason);
        if (!in_array($action, self::DECISIONS, true)) {
            throw new AccessDeniedException();
        }
        $data = $this->show($fee, "staff");
        $actor = $this->access->requirePermission(self::MANAGE);
        return $this->transactions->run(function () use (
            $fee,
            $action,
            $details,
            $reason,
            $actor,
            $data,
        ): array {
            $row = $this->records->find($fee);
            $person = new EntityId($row["person_id"]);
            $this->admissions->lockPerson($person);
            $this->authorize($person, "staff", $actor);
            $data = $this->show($fee, "staff");
            $root = $this->ledger->load($fee);
            $operation = EntityId::generate();
            if ($action === 'reassess' && $details !== []) {
                throw new ValidationException([['field' => 'fee',
                    'message' => trans('Review the current published fee policy.')]]);
            }
            $details = match ($action) {
                'reassess' => $this->reassessment($root, $fee, $person),
                'credit' => $this->creditDetails($root, $details, $person, $actor),
                'void_payment', 'void_refund', 'void_credit' => $this->correctionDetails(
                    $root,
                    $action,
                    $details,
                    $person,
                    $actor,
                ),
                default => $this->details(
                    $action,
                    $details,
                    $operation,
                    $root->state()["assessment"]["policy"]["currency"],
                ),
            };
            $this->probe($root, $operation, $action, $details, $reason, $actor);
            if ($action === 'reassess') {
                $details = $this->publicReassessment($details);
            }
            $revision = FeeSchema::hash($root->state());
            $intent = FeeSchema::hash([
                $fee->value,
                $action,
                $details,
                trim($reason),
            ]);
            return [
                "fee_id" => $fee->value,
                "operation_id" => $operation->value,
                "action" => $action,
                "details" => $details,
                "reason" => trim($reason),
                "revision" => $revision,
                "summary" => $data,
                "review_token" => $this->proofs->issue(
                    "service-fee",
                    $action,
                    $fee,
                    $actor,
                    $operation,
                    FeeSchema::hash([$intent, $revision]),
                ),
            ];
        });
    }
    public function confirm(
        EntityId $fee,
        EntityId $operation,
        string $action,
        array $details,
        string $reason,
        string $revision,
        string $token,
    ): array {
        return $this->decision($fee, $operation, $action, $details, $reason, $revision, $token, false);
    }

    public function findReceipt(EntityId $fee, EntityId $operation): array
    {
        $actor = $this->access->requirePermission(self::MANAGE);
        $row = $this->records->find($fee) ?? throw new RecordNotFoundException();
        $person = new EntityId($row['person_id']);
        return $this->readReceipt($person, $operation, $actor, $fee);
    }

    public function findPersonReceipt(EntityId $person, EntityId $operation): array
    {
        $actor = $this->authorize($person, 'staff');
        return $this->readReceipt($person, $operation, $actor);
    }

    private function readReceipt(
        EntityId $person,
        EntityId $operation,
        EntityId $actor,
        ?EntityId $fee = null,
    ): array {
        $this->authorize($person, 'staff', $actor);
        return $this->transactions->run(function () use ($fee, $operation, $person, $actor): array {
            $this->admissions->lockPerson($person);
            $this->authorize($person, 'staff', $actor);
            $byPerson = $fee === null;
            if ($byPerson) {
                $events = $this->evidence->operationEvents($operation);
                $this->authorize($person, 'staff', $actor);
                if (
                    $events === null || count($events) !== 1
                    || !$events[0]->event instanceof ServiceFeeDecisionWasRecorded
                    || $events[0]->context->actor?->value !== $actor->value
                    || $events[0]->operation?->value !== $operation->value
                ) {
                    throw new RecordNotFoundException();
                }
                $fee = new EntityId((string) $events[0]->event->aggregateId());
                if (($this->records->find($fee)['person_id'] ?? null) !== $person->value) {
                    throw new RecordNotFoundException();
                }
            }
            $result = $this->ledger->staffReceipt($fee, $person, $operation, $actor);
            $this->audit->record($actor, 'service_fee.receipt_read', $fee);
            if (($this->records->find($fee)['person_id'] ?? null) !== $person->value) {
                throw new RecordNotFoundException();
            }
            $this->ledger->verifyReceipt($operation);
            if ($byPerson) {
                $result['person_id'] = $person->value;
                $student = $this->linkedStudent($person, $actor);
                if ($student !== null) {
                    $result['linked_student_id'] = $student->value;
                }
            }
            $this->authorize($person, 'staff', $actor);
            return $result;
        });
    }

    public function receipt(
        EntityId $fee,
        EntityId $operation,
        string $action,
        array $details,
        string $reason,
        string $revision,
        string $token,
    ): array {
        return $this->decision($fee, $operation, $action, $details, $reason, $revision, $token, true);
    }

    private function decision(
        EntityId $fee,
        EntityId $operation,
        string $action,
        array $details,
        string $reason,
        string $revision,
        string $token,
        bool $readOnly,
    ): array {
        $this->reason($reason);
        if (
            !in_array($action, self::DECISIONS, true) ||
            ($action === "payment" &&
                (($details["channel"] ?? null) !== "staff" ||
                    ($details["payment_id"] ?? null) !== $operation->value))
        ) {
            throw new AccessDeniedException();
        }
        $row =
        $this->records->find($fee) ??
        throw new RecordNotFoundException("Fee not found.");
        $person = new EntityId($row["person_id"]);
        $actor = $this->authorize($person, "staff");
        return $this->transactions->run(function () use (
            $fee,
            $operation,
            $action,
            $details,
            $reason,
            $revision,
            $token,
            $readOnly,
            $person,
            $actor,
        ): array {
            $this->admissions->lockPerson($person);
            $this->authorize($person, "staff", $actor);
            if (in_array($action, ['credit', 'void_credit'], true)) {
                $this->creditDuty($actor);
            }
            $root = $this->ledger->load($fee);
            if ($root->state()['assessment']['person_id'] !== $person->value) {
                throw new AccessDeniedException();
            }
            $intent = FeeSchema::hash([
                $fee->value,
                $action,
                $details,
                trim($reason),
            ]);
            $accepted = $root->receipt($operation->value) !== null;
            $this->proofs->validate(
                $token,
                "service-fee",
                $action,
                $fee,
                $actor,
                $operation,
                FeeSchema::hash([$intent, $revision]),
                $accepted,
            );
            $result = [
                'fee_id' => $fee->value,
                'operation_id' => $operation->value,
                'action' => $action,
                'status' => 'recorded',
            ];
            if ($action === 'reassess' && $accepted) {
                $events = $this->evidence->operationEvents($operation);
                $event = $events[0]->event ?? null;
                if (
                    count($events ?? []) !== 1
                    || !$event instanceof ServiceFeeDecisionWasRecorded
                    || (string) $event->aggregateId() !== $fee->value
                    || $event->payload()['action'] !== $action
                ) {
                    throw new RecordNotFoundException();
                }
                $recorded = $event->payload()['details'];
                $this->same(FeeSchema::hash($details), FeeSchema::hash($this->publicReassessment($recorded)));
                $details = $recorded;
            }
            if ($readOnly) {
                $receipt = $root->receipt($operation->value);
                if ($receipt === null) {
                    throw new RecordNotFoundException();
                }
                $posted = $this->ledger->details($root, $action, $details);
                $recorded = FeeSchema::hash([$fee->value, $action, $posted, trim($reason)]);
                if ($receipt['actor'] !== $actor->value || $receipt['intent'] !== $recorded) {
                    throw new AccessDeniedException();
                }
                $this->audit->record($actor, 'service_fee.receipt_read', $fee);
                $this->authorize($person, 'staff', $actor);
                if (($this->records->find($fee)['person_id'] ?? null) !== $person->value) {
                    throw new RecordNotFoundException();
                }
                $this->ledger->verifyReceipt($operation);
                return $result;
            }
            if (!$accepted) {
                if ($action === 'reassess') {
                    $this->records->lockPolicy($root->state()['assessment']['purpose']);
                }
                $this->same($revision, FeeSchema::hash($root->state()));
                $posted = match ($action) {
                    'reassess' => $this->reassessment($root, $fee, $person),
                    'credit' => $this->creditDetails($root, array_intersect_key(
                        $details,
                        array_flip(['payment_id', 'minor', 'account_id'])
                    ), $person, $actor),
                    'void_payment', 'void_refund', 'void_credit' => $this->correctionDetails(
                        $root,
                        $action,
                        array_intersect_key($details, array_flip([substr($action, 5) . '_id'])),
                        $person,
                        $actor,
                    ),
                    default => $details,
                };
                if ($action === 'credit' || in_array($action, self::CORRECTIONS, true)) {
                    $this->same(FeeSchema::hash($details), FeeSchema::hash($posted));
                }
                if ($action === 'reassess') {
                    $this->same(FeeSchema::hash($details), FeeSchema::hash($this->publicReassessment($posted)));
                }
                $this->probe(
                    $root,
                    $operation,
                    $action,
                    $posted,
                    $reason,
                    $actor,
                );
                $this->audit->record($actor, "service_fee." . $action, $fee);
                $this->authorize($person, "staff", $actor);
                $this->proofs->validate(
                    $token,
                    "service-fee",
                    $action,
                    $fee,
                    $actor,
                    $operation,
                    FeeSchema::hash([$intent, $revision]),
                );
                $this->same(
                    $revision,
                    FeeSchema::hash($this->ledger->load($fee)->state()),
                );
            }
            if (!$accepted && $action === 'reassess') {
                $posted = $this->reassessment($root, $fee, $person);
                $this->same(FeeSchema::hash($details), FeeSchema::hash($this->publicReassessment($posted)));
                $details = $posted;
            }
            $s = $root->state();
            $context = new EventContext(
                $actor,
                $this->clock->now(),
                $operation,
                new EntityId($s["decision_id"]),
                trim($reason),
            );
            $this->ledger->record(
                $fee,
                $operation,
                $action,
                $details,
                $root->playhead(),
                $context,
            );
            if ($action === 'credit' && !$accepted) {
                $this->postCredit($fee, $operation, $details, $context);
            }
            if ($action === 'void_credit' && !$accepted) {
                $this->reverseCredit($fee, $operation, $details, $context);
            }
            $this->authorize($person, "staff", $actor);
            if (in_array($action, ['credit', 'void_credit'], true)) {
                $this->creditDuty($actor);
            }
            return $result;
        });
    }
    private function target(
        EntityId $person,
        string $purpose,
        array $target,
        string $channel,
        EntityId $owner,
    ): array {
        if ($purpose === "transcript") {
            $s = $this->admissions->student(
                new EntityId($target["student_id"]),
            );
            if ($s->personId->value !== $person->value) {
                throw new AccessDeniedException();
            }
            return [
                "title" => $this->students->program($s->programId)["title"],
                "term" => "",
            ];
        }
        $program = new EntityId($target["program_id"]);
        $term = new EntityId($target["term_id"]);
        $this->catalogs->lockTerm($term);
        $this->catalogs->lockProgram($program);
        $this->forms->active($program);
        if ($channel === "owner") {
            $this->verification->requireForApplication($owner, $person);
        }
        return [
            "title" => $this->students->program($program)["title"],
            "term" => $this->students->term($term)["code"],
        ];
    }
    private function linkedStudent(EntityId $person, EntityId $actor): ?EntityId
    {
        try {
            $reader = $this->access->requirePermission('sis:student:read');
        } catch (AccessDeniedException) {
            return null;
        }
        if ($reader->value !== $actor->value) {
            throw new AccessDeniedException();
        }
        $student = $this->admissions->studentForPerson($person);
        if ($this->access->requirePermission('sis:student:read')->value !== $actor->value) {
            throw new AccessDeniedException();
        }
        return $student;
    }

    private function authorize(
        EntityId $person,
        string $channel,
        ?EntityId $expected = null,
    ): EntityId {
        $actor = $this->access->authenticatedUserId();
        if ($channel === "owner") {
            if (
                $this->admissions->person($person)->ownerUserId?->value !==
                $actor->value
            ) {
                throw new AccessDeniedException();
            }
        } elseif ($channel === "staff") {
            if (
                $this->access->requirePermission(self::MANAGE)->value !== $actor->value ||
                $this->access->requirePermission('sis:person:manage')->value !== $actor->value
            ) {
                throw new AccessDeniedException();
            }
        } else {
            throw new AccessDeniedException();
        }
        if (
            ($expected !== null && $expected->value !== $actor->value) ||
            $this->access->authenticatedUserId()->value !== $actor->value
        ) {
            throw new AccessDeniedException();
        }
        return $actor;
    }
    private function reassessmentBlock(
        ServiceFee $root,
        EntityId $fee,
        EntityId $person,
        FeePolicy $policy,
    ): ?string {
        $state = $root->state();
        $assessment = $state['assessment'];
        if ($state['applied_to'] !== null) {
            return 'applied';
        }
        if ($state['payments'] !== [] && $assessment['policy']['currency'] !== $policy->currency) {
            return 'currency';
        }
        if ($state['waived']) {
            return 'waiver';
        }
        if (!$root->canReassess($policy->currency)) {
            return $root->canReassess($assessment['policy']['currency']) ? 'waiver_currency' : 'activity';
        }
        if ($this->admissions->person($person)->ownerUserId?->value !== $assessment['owner_id']) {
            return 'owner';
        }
        return $this->payments->hasFeeAttempt($fee) ? 'activity' : null;
    }

    private function reassessment(ServiceFee $root, EntityId $fee, EntityId $person): array
    {
        $assessment = $root->state()['assessment'];
        $policy = $this->records->policy($assessment['purpose']);
        if (
            $this->reassessmentBlock($root, $fee, $person, $policy) !== null
            || $policy->revision <= $assessment['policy']['revision']
        ) {
            throw new ValidationException([[
                'field' => 'fee',
                'message' => trans(
                    'Reassessment requires an unapplied fee and a newer policy. A checkout or active waiver prevents it. '
                    . 'Existing receipts and corrected waivers must keep their currency.'
                ),
            ]]);
        }
        return $this->ledger->details($root, 'reassess', [
            'previous_policy' => $assessment['policy'],
            'policy' => $policy->values(),
        ]);
    }

    private function publicReassessment(array $details): array
    {
        return [
            'previous_policy' => $details['previous_policy'],
            'policy' => $details['policy'],
            'accounting_hash' => FeeSchema::hash($details['accounting']),
        ];
    }

    private function details(
        string $action,
        array $details,
        EntityId $operation,
        string $currency,
    ): array {
        if ($action === "payment") {
            if (
                count($details) !== 3 ||
                array_diff(array_keys($details), [
                    "minor",
                    "method",
                    "reference",
                ]) !== []
            ) {
                throw new \InvalidArgumentException(
                    "Enter the payment amount, method and explicit receipt reference.",
                );
            }
            return [
                "payment_id" => $operation->value,
                "minor" => $details["minor"],
                "currency" => $currency,
                "channel" => "staff",
                "method" => $details["method"],
                "reference" => $details["reference"],
                "session" => null,
            ];
        }
        return $details;
    }
    private function probe(
        \Domain\ServiceFee\ServiceFee $root,
        EntityId $operation,
        string $action,
        array $details,
        string $reason,
        EntityId $actor,
    ): void {
        if (
            $action === 'refund'
            && array_any(
                $root->state()['refunds'],
                static fn(array $recorded): bool => $recorded['payment_id'] === ($details['payment_id'] ?? null)
                    && $recorded['reference'] === ($details['reference'] ?? null),
            )
        ) {
            throw new ValidationException([
                [
                    'field' => 'reference',
                    'message' => trans('This completed refund reference is already recorded for the selected payment.'),
                ],
            ]);
        }

        $copy = clone $root;
        $p = [
            "operation_id" => $operation->value,
            "previous_id" => $root->state()["decision_id"],
            "action" => $action,
            "details" => $details,
            "intent" => FeeSchema::hash([
                (string) $root->aggregateId(),
                $action,
                $details,
                trim($reason),
            ]),
        ];
        $p['details'] = $this->ledger->details($root, $action, $details);
        $p['intent'] = FeeSchema::hash([
            (string) $root->aggregateId(), $action, $p['details'], trim($reason),
        ]);
        $event = \Domain\ServiceFee\Event\ServiceFeeDecisionWasRecorded::occur(
            $root->aggregateId(),
            $p,
            ["__aggregate_type" => "service_fee"],
        )->withPlayhead($root->playhead() + 1);
        try {
            $copy->accept(
                new \Domain\Shared\EventSourcing\StoredEvent(
                    EntityId::generate(),
                    $event,
                    new EventContext(
                        $actor,
                        $this->clock->now(),
                        $operation,
                        new EntityId($root->state()["decision_id"]),
                        trim($reason),
                    ),
                    $this->clock->now(),
                    "",
                ),
            );
        } catch (\Domain\Payments\Exception\CapturePendingException $pending) {
            throw $pending;
        } catch (\Throwable) {
            throw new ValidationException([
                [
                    "field" => "fee",
                    "message" =>
                        trans("This fee decision is not available for the recorded balance and policy."),
                ],
            ]);
        }
    }
    /** Same-actor student read and account posting duties, in addition to fee and person management. */
    private function creditDuty(EntityId $actor): void
    {
        if (
            $this->access->requirePermission(self::CREDIT)->value !== $actor->value
            || $this->access->requirePermission('sis:student:read')->value !== $actor->value
        ) {
            throw new AccessDeniedException();
        }
    }

    /** Why paid money on this fee cannot move to a student account now, or null when it can. */
    private function creditBlock(ServiceFee $root, EntityId $person): ?string
    {
        if ($this->admissions->studentForPerson($person) === null) {
            return 'no_student';
        }
        return $this->ledger->creditReady($root) ? null : 'accounting';
    }

    /** @return array{payment_id:string,minor:int,currency:string,account_id:string,student_id:string} */
    private function creditDetails(ServiceFee $root, array $input, EntityId $person, EntityId $actor): array
    {
        $this->creditDuty($actor);
        if (
            count($input) !== 3 || array_diff(array_keys($input), ['payment_id', 'minor', 'account_id']) !== []
            || !is_string($input['payment_id']) || !is_string($input['account_id']) || !is_int($input['minor'])
        ) {
            throw new ValidationException([['field' => 'account_id',
                'message' => trans('Choose the receipt, amount and student account for this credit.')]]);
        }
        $student = $this->admissions->studentForPerson($person);
        $block = $this->creditBlock($root, $person);
        $currency = $root->state()['assessment']['policy']['currency'];
        try {
            $account = $this->accounts->get(new \Domain\Finance\ValueObject\AccountId($input['account_id']));
        } catch (RecordNotFoundException | \InvalidArgumentException) {
            $account = null;
        }
        if (
            $block !== null || $student === null || $account === null
            || $account->studentId()->value !== $student->value || $account->balance()->currency !== $currency
        ) {
            throw new ValidationException([['field' => 'account_id', 'message' => match ($block) {
                'no_student' => trans('Only a person with a student record can receive account credit.'),
                'accounting' => trans(
                    'This fee has no accounting assignment for the active ledger. Record a completed refund instead.'
                ),
                default => trans('Choose one of this student\'s accounts in the fee currency.'),
            }]]);
        }
        return [
            'payment_id' => $input['payment_id'],
            'minor' => $input['minor'],
            'currency' => $currency,
            'account_id' => $input['account_id'],
            'student_id' => $student->value,
        ];
    }

    /** Posts the credit to the student account in the same transaction and context as the fee decision. */
    private function postCredit(EntityId $fee, EntityId $operation, array $details, EventContext $context): void
    {
        $decision = $this->ledger->latest($fee);
        $payload = $decision->event->payload();
        if ($payload['operation_id'] !== $operation->value || $payload['action'] !== 'credit') {
            throw new ConcurrentModificationException('This fee changed. Review it again.');
        }
        $credit = new \Domain\ServiceFee\ValueObject\FeeCredit([
            'fee_id' => $fee->value,
            'event_id' => (string) $decision->event->eventId(),
            'operation_id' => $operation->value,
            'payment_id' => $details['payment_id'],
            'account_id' => $details['account_id'],
            'minor' => $details['minor'],
            'currency' => $details['currency'],
        ]);
        $account = $this->accounts->get(new \Domain\Finance\ValueObject\AccountId($details['account_id']));
        if ($account->studentId()->value !== $details['student_id']) {
            throw new ConcurrentModificationException('This fee changed. Review it again.');
        }
        $account->post(
            $credit->operation(),
            \Domain\Finance\Enum\EntryType::Payment,
            new \Domain\Finance\ValueObject\Money($details['minor'], $details['currency']),
            $context->actor ?? throw new AccessDeniedException(),
            source: $credit->accountSource(),
        );
        $this->accounts->save($account, $context);
    }

    /**
     * The recorded facts of a staff payment, completed refund or account credit being corrected as recorded in
     * error. Staff choose only the entry; the amount and links come from the fee's history.
     *
     * @return array<string, mixed>
     */
    private function correctionDetails(
        ServiceFee $root,
        string $action,
        array $input,
        EntityId $person,
        EntityId $actor,
    ): array {
        $kind = substr($action, 5);
        $key = $kind . '_id';
        if ($kind === 'credit') {
            $this->creditDuty($actor);
        }
        $id = count($input) === 1 && is_string($input[$key] ?? null) ? $input[$key] : null;
        $item = $id === null ? null : array_find(
            $root->correctable(),
            static fn (array $item): bool => $item['action'] === $action && $item['id'] === $id,
        );
        if ($item === null) {
            throw new ValidationException([['field' => $key, 'message' => trans(
                'This entry cannot be corrected now. Correct any refund or account credit taken from a payment '
                . 'before the payment itself. Checkout payments and bank returns are resolved through '
                . 'payment reconciliation.'
            )]]);
        }
        $s = $root->state();
        if ($kind === 'payment') {
            return ['payment_id' => $id, 'minor' => $item['minor']];
        }
        if ($kind === 'refund') {
            return ['refund_id' => $id, 'payment_id' => $item['payment_id'], 'minor' => $item['minor']];
        }
        $credit = $s['credits'][$id];
        try {
            $account = $this->accounts->get(new \Domain\Finance\ValueObject\AccountId($credit['account_id']));
            $account->reversalBalance(new EntityId($id), true);
        } catch (RecordNotFoundException | \InvalidArgumentException | \DomainException) {
            $account = null;
        }
        if (
            $account === null || $account->studentId()->value !== $credit['student_id']
            || $this->admissions->studentForPerson($person)?->value !== $credit['student_id']
        ) {
            throw new ValidationException([['field' => $key, 'message' => trans(
                'The student account entry for this credit cannot be reversed now. Check the student account.'
            )]]);
        }
        return ['credit_id' => $id] + $credit;
    }

    /** Reverses the account credit in the same transaction and context as the fee correction that names it. */
    private function reverseCredit(EntityId $fee, EntityId $operation, array $details, EventContext $context): void
    {
        $decision = $this->ledger->latest($fee);
        $payload = $decision->event->payload();
        if ($payload['operation_id'] !== $operation->value || $payload['action'] !== 'void_credit') {
            throw new ConcurrentModificationException('This fee changed. Review it again.');
        }
        $account = $this->accounts->get(new \Domain\Finance\ValueObject\AccountId($details['account_id']));
        if ($account->studentId()->value !== $details['student_id']) {
            throw new ConcurrentModificationException('This fee changed. Review it again.');
        }
        $account->reverse(
            new EntityId($details['credit_id']),
            $context->actor ?? throw new AccessDeniedException(),
            sourceReturn: new EntityId((string) $decision->event->eventId()),
        );
        $this->accounts->save($account, $context);
    }

    private function reason(string $reason): void
    {
        if (
            !mb_check_encoding($reason, "UTF-8") ||
            trim($reason) === "" ||
            mb_strlen($reason) > 1000 ||
            preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/', $reason)
        ) {
            throw new ValidationException([
                [
                    "field" => "reason",
                    "message" => trans("Enter a reason of 1 to 1,000 characters."),
                ],
            ]);
        }
    }
    private function same(string $expected, string $actual): void
    {
        if (!hash_equals($expected, $actual)) {
            throw new ConcurrentModificationException(
                "This fee changed. Review it again.",
            );
        }
    }
}
