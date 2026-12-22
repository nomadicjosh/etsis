<?php

declare(strict_types=1);

namespace Domain\Aid\Service;

use Domain\Access\Repository\AccessRepository;
use Domain\Admissions\Repository\AdmissionsRepository;
use Domain\Aid\ValueObject\FederalExchangeRules;
use Domain\Aid\ValueObject\FederalExchangeQueue;
use Domain\Aid\ValueObject\FederalFile;
use Domain\Audit\Repository\AuditTrail;
use Domain\Finance\ValueObject\LedgerSchema;
use Domain\Person\Service\PersonSsnService;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\EventContext;
use Domain\Shared\EventSourcing\HistoryReadBudget;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Exception\RecordNotFoundException;
use Domain\Shared\Persistence\UnitOfWork;
use Domain\Shared\Security\StudentAccess;
use Domain\Shared\Service\Clock;
use Domain\Shared\Service\ReviewProof;
use Domain\Shared\ValueObject\EntityId;
use Domain\Student\Repository\StudentRecordRepository;

use function Codefy\Framework\Helpers\trans;

/** Authoritative file operations. Raw files are returned only through the separately audited custody read. */
final readonly class FederalExchangeService
{
    public const string READ = "sis:aid:exchange:read";
    public const string SUBMIT = "sis:aid:exchange:submit";
    public const string RESOLVE = "sis:aid:exchange:resolve";

    private const array RESOLUTION_ACTIONS = ['release', 'resolve_retry', 'resolve_rejection',
        'reconcile_web', 'reconcile_correction'];

    public function __construct(
        private FederalExchangeLedger $ledger,
        private PellAwardLedger $awards,
        private PellAwardService $awardService,
        private PellFederalFence $fence,
        private PellFederalProtocol $protocol,
        private FederalFileStorage $files,
        private FederalTransportCatalog $transports,
        private AccessRepository $roles,
        private StudentAccess $access,
        private AdmissionsRepository $people,
        private StudentRecordRepository $students,
        private UnitOfWork $transactions,
        private AuditTrail $audit,
        private Clock $clock,
        private ReviewProof $proof,
        private PellDisbursementSources $disbursements,
    ) {
    }

    private function gate(
        bool $write = false,
        bool $sensitive = false,
        bool $resolve = false,
    ): EntityId {
        $actor = $this->access->requirePermission(self::READ);
        $duties = [
            self::READ,
            ...$write ? [self::SUBMIT] : [],
            ...$sensitive ? [PersonSsnService::READ] : [],
            ...$resolve ? [self::RESOLVE] : [],
        ];
        foreach ($duties as $duty) {
            if (
                $this->access->requirePermission($duty)->value !==
                    $actor->value ||
                !$this->roles->allows($actor->value, $duty)
            ) {
                throw new AccessDeniedException();
            }
        }
        return $actor;
    }

    private function authority(
        EntityId $student,
        bool $write = false,
        bool $sensitive = false,
        bool $resolve = false,
    ): array {
        $actor = $this->gate($write, $sensitive, $resolve);
        $scope = $this->awardService->exchangeAuthority($student);
        if ($scope["actor_id"] !== $actor->value) {
            throw new AccessDeniedException();
        }
        return $scope;
    }

    private function locks(EntityId $student, array $scope): void
    {
        $this->people->lockPerson(new EntityId($scope["person_id"]));
        $this->students->lock($student);
    }

    private static function awardReference(#[\SensitiveParameter] array $record): array
    {
        $last = $record["history"][count($record["history"]) - 1];
        return [
            "id" => $record["id"],
            "version" => $record["version"],
            "event_id" => $last["event_id"],
            "source_hash" => LedgerSchema::hash($record["definition"]),
        ];
    }

    private function prepare(
        EntityId $student,
        int $year,
        int $version,
        EntityId $file,
        string $document,
        #[\SensitiveParameter] array $facts,
        #[\SensitiveParameter] string $reason,
        bool $linked = false,
    ): array {
        FederalExchangeRules::facts($facts, $year, $this->clock->now()->format('Y-m-d'));
        $scope = $this->authority($student, true, true);
        $parent =
        $this->awards->load(PellAwardLedger::id($student, $year)) ??
        throw new RecordNotFoundException();
        if (
            $parent["version"] !== $version + ($linked ? 1 : 0) ||
            ($facts['purpose'] === 'origination' && $parent['definition']['financial_actions'] !== []) ||
            $version >= 64 ||
            $parent["definition"]["person_id"] !== $scope["person_id"]
        ) {
            throw new ConcurrentModificationException();
        }
        if ($facts['purpose'] === 'origination') {
            $this->fence->requireAvailable($parent, $linked ? $file : null);
        }
        $basisMethod = $facts['purpose'] === 'disbursement' ? 'financialExchangeBasis' : 'originationBasis';
        $record = $this->awardService->$basisMethod(
            $student,
            $year,
            $version,
        );
        $d = $record["definition"];
        if (
            !in_array(
                $d["institution"]["transport"],
                $this->transports->available(),
                true,
            )
        ) {
            throw new \InvalidArgumentException(
                trans("The selected federal exchange provider is unavailable."),
            );
        }
        $reference = self::awardReference($record);
        $submission = $this->protocol->build(
            $file,
            $document,
            $reference + ["student_id" => $student->value, "year" => $year],
            $facts,
        );
        $action = [
            "kind" => "prepare",
            "request" => [
                "student_id" => $student->value,
                "person_id" => $scope["person_id"],
                "year" => $year,
                "award" => $reference,
                "institution" => $d["institution"],
                "basis" => $submission->basis,
                "preview" => $submission->preview,
                "facts" => $facts,
                "file" => $submission->file->metadata(),
                "wire" => $submission->file->bytes(),
                "prepared_on" => $this->clock->now()->format("Y-m-d"),
            ],
        ];
        FederalExchangeRules::action($action);
        \Domain\Aid\ValueObject\SapRules::text($reason, 1000, multiline: true);
        return [
            "id" => $file->value,
            "version" => 0,
            "action" => $action,
            "reason" => $reason,
            "basis_hash" => LedgerSchema::hash($scope),
            "input_hash" => LedgerSchema::hash([
                "award_version" => $version,
                "facts" => $facts,
                "document_id" => $document,
            ]),
        ];
    }

    private static function requestFile(
        #[\SensitiveParameter] array $record,
    ): FederalFile {
        $r = $record["state"]["request"];
        $m = $r["file"];
        $file = new FederalFile(
            new EntityId($m["id"]),
            $m["protocol"],
            $m["direction"],
            $m["message_class"],
            $m["mailbox"],
            $m["external_id"],
            $r["wire"],
        );
        if (LedgerSchema::hash($m) !== LedgerSchema::hash($file->metadata())) {
            throw new CorruptHistoryException();
        }
        return $file;
    }

    private function verifyArtifact(#[\SensitiveParameter] FederalFile $expected): void
    {
        $retained = $this->files->read($expected->id);
        if (
            LedgerSchema::hash($retained->metadata()) !==
                LedgerSchema::hash($expected->metadata()) ||
            !hash_equals($expected->bytes(), $retained->bytes())
        ) {
            throw new CorruptHistoryException();
        }
    }

    private static function publicAction(#[\SensitiveParameter] array $action): array
    {
        if (
            in_array(
                $action['kind'] ?? null,
                ['resolve_retry', 'resolve_rejection', 'reconcile_web', 'reconcile_correction'],
                true
            )
        ) {
            unset($action['basis']);
        }
        if (in_array($action['kind'] ?? null, ['reconcile_web', 'reconcile_correction'], true)) {
            unset($action['preview']['reduction_events']);
        }
        if (isset($action['file'])) {
            // A digest of a predictable XML envelope can also reveal a low-entropy protected identifier.
            unset($action['file']['sha256']);
        }
        return $action;
    }

    private function issue(
        #[\SensitiveParameter] array $p,
        EntityId $actor,
        EntityId $operation,
    ): array {
        // Explicit safe shape. Never return the action's protected prepare/request/wire data.
        $action = $p["action"];
        $proposal =
        $action["kind"] === "prepare"
        ? [
                    "kind" => "prepare",
                    "file" => $action["request"]["file"],
                    "preview" => $action["request"]["preview"],
                    "award" => $action["request"]["award"],
                    "facts" => $action["request"]["facts"],
                ]
        : $action;
        return [
            "proposal" => [
                "id" => $p["id"],
                "version" => $p["version"],
                "action" => self::publicAction($proposal),
                "reason" => $p["reason"],
            ],
            "operation_id" => $operation->value,
            "review_token" => $this->proof->issue(
                "federal_exchange",
                $action["kind"],
                new EntityId($p["id"]),
                $actor,
                $operation,
                LedgerSchema::hash($p),
            ),
        ];
    }

    public function reviewPrepare(
        EntityId $student,
        int $year,
        int $awardVersion,
        #[\SensitiveParameter] array $facts,
        #[\SensitiveParameter] string $reason,
        ?EntityId $file = null,
    ): array {
        return $this->transactions->run(function () use (
            $student,
            $year,
            $awardVersion,
            $facts,
            $reason,
            $file,
        ): array {
            $file ??= EntityId::generate();
            [$p, $document, $scope] = $this->stageRequest($student, $year, $awardVersion, $facts, $reason, $file);
            return $this->sealRequest($student, $year, $awardVersion, $facts, $reason, $file, $document, $scope, $p);
        });
    }

    /** Stores the request file under the caller's id after the same checks as its review. */
    public function stagePrepare(
        EntityId $student,
        int $year,
        int $awardVersion,
        #[\SensitiveParameter] array $facts,
        #[\SensitiveParameter] string $reason,
        EntityId $file,
    ): void {
        $this->transactions->run(function () use ($student, $year, $awardVersion, $facts, $reason, $file): void {
            $this->stageRequest($student, $year, $awardVersion, $facts, $reason, $file);
        });
    }

    /**
     * Reviews a staged request file and seals the confirmation proof.
     *
     * @throws RecordNotFoundException When no request file was staged under the id.
     */
    public function stagedPrepare(
        EntityId $student,
        int $year,
        int $awardVersion,
        #[\SensitiveParameter] array $facts,
        #[\SensitiveParameter] string $reason,
        EntityId $file,
    ): array {
        return $this->transactions->run(function () use (
            $student,
            $year,
            $awardVersion,
            $facts,
            $reason,
            $file,
        ): array {
            $this->roles->lock();
            $scope = $this->authority($student, true, true);
            $this->locks($student, $scope);
            try {
                $retained = $this->files->read($file);
            } catch (\RuntimeException) {
                throw new RecordNotFoundException(trans('Federal request file not found.'));
            }
            $document = $retained->externalId;
            if ($this->ledger->records->documentExists($document)) {
                throw new ConcurrentModificationException(
                    trans(
                        "Refresh the file review to reserve a new actual COD document identity.",
                    ),
                );
            }
            // Same audit, then the same single re-derivation the direct review performs after its audit.
            $actor = new EntityId($scope["actor_id"]);
            $this->audit->record($actor, "federal_exchange.prepare_reviewed", $file);
            $p = $this->prepare($student, $year, $awardVersion, $file, $document, $facts, $reason);
            $expected = self::requestFile(["state" => ["request" => $p["action"]["request"]]]);
            if (
                $scope !== $this->authority($student, true, true)
                || LedgerSchema::hash($expected->metadata()) !== LedgerSchema::hash($retained->metadata())
            ) {
                throw new ConcurrentModificationException();
            }
            return $this->issue($p, $actor, EntityId::generate()) + [
                "file_id" => $file->value,
                "document_id" => $document,
            ];
        });
    }

    /** @return array{0: array, 1: string, 2: array} */
    private function stageRequest(
        EntityId $student,
        int $year,
        int $awardVersion,
        #[\SensitiveParameter] array $facts,
        #[\SensitiveParameter] string $reason,
        EntityId $file,
    ): array {
        $this->roles->lock();
        $scope = $this->authority($student, true, true);
        $this->locks($student, $scope);
        $disbursement = ($facts['purpose'] ?? null) === 'disbursement';
        $basisMethod = $disbursement ? 'financialExchangeBasis' : 'originationBasis';
        $record = $this->awardService->$basisMethod(
            $student,
            $year,
            $awardVersion,
        );
        $document = $this->protocol->documentId(
            $this->clock->now(),
            $record["definition"]["institution"]["source_routing_id"],
        );
        if ($this->ledger->records->documentExists($document)) {
            throw new ConcurrentModificationException(
                trans(
                    "Refresh the file review to reserve a new actual COD document identity.",
                ),
            );
        }
        $p = $this->prepare(
            $student,
            $year,
            $awardVersion,
            $file,
            $document,
            $facts,
            $reason,
        );
        $this->files->retain(
            self::requestFile([
                "state" => ["request" => $p["action"]["request"]],
            ]),
        );
        return [$p, $document, $scope];
    }

    private function sealRequest(
        EntityId $student,
        int $year,
        int $awardVersion,
        #[\SensitiveParameter] array $facts,
        #[\SensitiveParameter] string $reason,
        EntityId $file,
        string $document,
        array $scope,
        #[\SensitiveParameter] array $p,
    ): array {
        $actor = new EntityId($scope["actor_id"]);
        $this->audit->record(
            $actor,
            "federal_exchange.prepare_reviewed",
            $file,
        );
        if (
            $scope !== $this->authority($student, true, true) ||
            LedgerSchema::hash($p) !==
                LedgerSchema::hash(
                    $this->prepare(
                        $student,
                        $year,
                        $awardVersion,
                        $file,
                        $document,
                        $facts,
                        $reason,
                    ),
                )
        ) {
            throw new ConcurrentModificationException();
        }
        return $this->issue($p, $actor, EntityId::generate()) + [
            "file_id" => $file->value,
            "document_id" => $document,
        ];
    }

    public function confirmPrepare(
        EntityId $student,
        int $year,
        int $awardVersion,
        #[\SensitiveParameter] array $facts,
        #[\SensitiveParameter] string $reason,
        EntityId $file,
        string $document,
        EntityId $operation,
        #[\SensitiveParameter] string $token,
    ): array {
        return $this->preparing(
            $student,
            $year,
            $awardVersion,
            $facts,
            $reason,
            $file,
            $document,
            $operation,
            $token,
            false,
        );
    }

    /**
     * Reads back a confirmed preparation under the confirmation's own checks; records nothing.
     *
     * @throws RecordNotFoundException When the file was never prepared.
     */
    public function prepared(
        EntityId $student,
        int $year,
        int $awardVersion,
        #[\SensitiveParameter] array $facts,
        #[\SensitiveParameter] string $reason,
        EntityId $file,
        string $document,
        EntityId $operation,
        #[\SensitiveParameter] string $token,
    ): array {
        return $this->preparing(
            $student,
            $year,
            $awardVersion,
            $facts,
            $reason,
            $file,
            $document,
            $operation,
            $token,
            true,
        );
    }

    private function preparing(
        EntityId $student,
        int $year,
        int $awardVersion,
        #[\SensitiveParameter] array $facts,
        #[\SensitiveParameter] string $reason,
        EntityId $file,
        string $document,
        EntityId $operation,
        #[\SensitiveParameter] string $token,
        bool $replay,
    ): array {
        return $this->transactions->run(function () use (
            $student,
            $year,
            $awardVersion,
            $facts,
            $reason,
            $file,
            $document,
            $operation,
            $token,
            $replay,
        ): array {
            $this->roles->lock();
            $scope = $this->authority($student, true, true);
            $this->locks($student, $scope);
            $actor = new EntityId($scope["actor_id"]);
            $record = $this->ledger->load($file);
            $inputHash = LedgerSchema::hash([
                "award_version" => $awardVersion,
                "facts" => $facts,
                "document_id" => $document,
            ]);
            if ($record !== null) {
                $parent =
                    $this->awards->load(PellAwardLedger::id($student, $year)) ??
                    throw new CorruptHistoryException();
                PellFederalFence::verify($parent, $record);
                if (
                    $record["state"]["request"]["student_id"] !==
                        $student->value ||
                    $record["state"]["request"]["person_id"] !==
                        $scope["person_id"] ||
                    $record["state"]["request"]["year"] !== $year
                ) {
                    throw new AccessDeniedException();
                }
                $known =
                    $this->retry(
                        $record,
                        0,
                        "prepare",
                        $inputHash,
                        $reason,
                        $actor,
                        $operation,
                        $token,
                    ) ?? throw new ConcurrentModificationException();
                if ($scope !== $this->authority($student, true, true)) {
                    throw new ConcurrentModificationException();
                }
                return $known;
            }
            if ($replay) {
                throw new RecordNotFoundException(trans('Federal file preparation not found.'));
            }
            $p = $this->prepare(
                $student,
                $year,
                $awardVersion,
                $file,
                $document,
                $facts,
                $reason,
            );
            $this->proof->validate(
                $token,
                "federal_exchange",
                "prepare",
                $file,
                $actor,
                $operation,
                LedgerSchema::hash($p),
            );
            $this->verifyArtifact(
                self::requestFile([
                    "state" => ["request" => $p["action"]["request"]],
                ]),
            );
            $saved = $this->ledger->record(
                $file,
                $p["action"],
                0,
                $p["basis_hash"],
                $p["input_hash"],
                new EventContext(
                    $actor,
                    $this->clock->now(),
                    $operation,
                    reason: $reason,
                ),
            );
            $this->awardService->linkExchange(
                $student,
                $year,
                $awardVersion,
                $file,
            );
            $this->audit->record($actor, "federal_exchange.prepared", $file);
            $after = $this->ledger->load($file);
            if (
                $after["version"] !== 1 ||
                $scope !== $this->authority($student, true, true) ||
                LedgerSchema::hash($p) !==
                    LedgerSchema::hash(
                        $this->prepare(
                            $student,
                            $year,
                            $awardVersion,
                            $file,
                            $document,
                            $facts,
                            $reason,
                            true,
                        ),
                    )
            ) {
                throw new ConcurrentModificationException();
            }
            $this->proof->validate(
                $token,
                "federal_exchange",
                "prepare",
                $file,
                $actor,
                $operation,
                LedgerSchema::hash($p),
            );
            return $saved;
        });
    }

    private function retry(
        #[\SensitiveParameter] array $r,
        int $version,
        string $kind,
        string $inputHash,
        string $reason,
        EntityId $actor,
        EntityId $operation,
        #[\SensitiveParameter] string $token,
    ): ?array {
        foreach ($r["history"] as $item) {
            if ($item["operation_id"] !== $operation->value) {
                continue;
            }
            if (
                $item["actor_id"] !== $actor->value ||
                $item["version"] !== $version + 1 ||
                $item["action"]["kind"] !== $kind ||
                $item["input_hash"] !== $inputHash ||
                $item["reason"] !== $reason
            ) {
                throw new AccessDeniedException();
            }
            $p = [
                "id" => $r["id"],
                "version" => $version,
                "action" => $item["action"],
                "reason" => $reason,
                "basis_hash" => $item["basis_hash"],
                "input_hash" => $inputHash,
            ];
            $this->proof->validate(
                $token,
                "federal_exchange",
                $kind,
                new EntityId($r["id"]),
                $actor,
                $operation,
                LedgerSchema::hash($p),
                true,
            );
            return [
                "id" => $r["id"],
                "version" => $item["version"],
                "event_id" => $item["event_id"],
            ];
        }
        return null;
    }

    private function scoped(
        EntityId $file,
        bool $write = false,
        bool $sensitive = false,
        bool $resolve = false,
    ): array {
        $this->gate($write, $sensitive, $resolve);
        $r = $this->ledger->load($file) ?? throw new RecordNotFoundException();
        $request = $r["state"]["request"];
        $student = new EntityId($request["student_id"]);
        $scope = $this->authority($student, $write, $sensitive, $resolve);
        if ($scope["person_id"] !== $request["person_id"]) {
            throw new AccessDeniedException();
        }
        if ($write) {
            $this->locks($student, $scope);
        }
        $parent =
        $this->awards->load(new EntityId($request["award"]["id"])) ??
        throw new CorruptHistoryException();
        PellFederalFence::verify($parent, $r);
        return [$r, $scope, $parent];
    }

    private function currentPacket(#[\SensitiveParameter] array $r): void
    {
        $request = $r["state"]["request"];
        $packet = $this->protocol->build(
            new EntityId($r["id"]),
            $request["file"]["external_id"],
            $request["award"] + [
                "student_id" => $request["student_id"],
                "year" => $request["year"],
            ],
            $request["facts"],
            retained: true,
        );
        if (
            LedgerSchema::hash([
                $packet->basis,
                $packet->preview,
                $packet->file->metadata(),
            ]) !==
            LedgerSchema::hash([
                $request["basis"],
                $request["preview"],
                $request["file"],
            ])
        ) {
            throw new ConcurrentModificationException(
                trans(
                    "The retained federal file no longer matches the current approved sources.",
                ),
            );
        }
        $this->verifyArtifact($packet->file);
    }

    private function reconciliationBasis(#[\SensitiveParameter] array $r, #[\SensitiveParameter] array $input): array
    {
        $parent = $this->awards->load(new EntityId($r['state']['request']['award']['id']))
        ?? throw new CorruptHistoryException();
        if ($input['kind'] === 'reconcile_correction') {
            $verified = $this->awardService->financialExchangeBasis(
                new EntityId($parent['definition']['student_id']),
                $parent['definition']['year'],
                $parent['version']
            );
            if (LedgerSchema::hash($parent) !== LedgerSchema::hash($verified)) {
                throw new ConcurrentModificationException();
            }
        }
        $peers = array_map(
            static fn(array $peer): array => $peer['id'] === $r['id'] ? $r : $peer,
            $this->fence->inspect($parent)
        );
        return ($input['kind'] === 'reconcile_correction'
            ? PellCorrectionReconciliationSources::class : PellWebReconciliationSources::class)::capture(
                $r,
                $parent,
                $peers,
                $this->disbursements->capture($parent),
                $input
            );
    }

    private function retryBasis(#[\SensitiveParameter] array $r, #[\SensitiveParameter] array $input): array
    {
        \Domain\Aid\ValueObject\PellFederalRetryRules::input($input);
        $request = $r['state']['request'];
        if ($request['facts']['purpose'] !== 'disbursement' || PellFederalReportChain::outcome($r) !== 'R') {
            throw new \InvalidArgumentException();
        }
        $parent = $this->awards->load(new EntityId($request['award']['id'])) ?? throw new CorruptHistoryException();
        $peers = $this->fence->inspect($parent);
        if ($r['state']['status'] === 'resolved_retry' && PellFederalReportChain::resolutionCurrent($r, $peers)) {
            throw new \InvalidArgumentException(trans('This rejected report already has a current accepted-retry ' .
                'resolution.'));
        }
        $chain = PellFederalReportChain::group(
            $peers,
            $request['facts'],
            $request['preview']['disbursement']['disbursed_on']
        );
        $current = $chain['previous'];
        $accepted = array_find($chain['items'], static fn(array $peer): bool => $peer['id'] === $input['accepted_id']);
        $ids = array_column($chain['items'], 'id');
        $rejectedIndex = array_search($r['id'], $ids, true);
        $acceptedIndex = array_search($input['accepted_id'], $ids, true);
        if (
            $accepted === null || $current === null || $rejectedIndex === false ||
            $acceptedIndex === false || $acceptedIndex <= $rejectedIndex ||
            $accepted['source_kind'] !== 'school' || $accepted['code'] !== 'A' || !$current['accepted'] ||
            $request['preview']['disbursement']['sequence'] !==
                $accepted['sequence']
        ) {
            throw new \InvalidArgumentException(trans('Select the latest genuinely accepted retry of this rejected ' .
                'sequence.'));
        }
        $financial = $this->disbursements->capture($parent);
        $credits = array_column($financial['items'], null, 'credit_id');
        $total = 0;
        foreach ($request['facts']['credit_ids'] as $id) {
            $credit = $credits[$id] ?? throw new CorruptHistoryException();
            foreach (['disbursed_on', 'period_starts_on', 'period_ends_on', 'timezone'] as $key) {
                if ($credit[$key] !== $current[$key]) {
                    throw new ConcurrentModificationException();
                }
            }
            $total += $credit['net_minor'];
        }
        if ($total !== $current['amount_minor']) {
            throw new ConcurrentModificationException(
                trans('Reconcile the accepted report against current genuine net credits.')
            );
        }
        $positions = array_map(PellFederalReportChain::position(...), array_values(array_filter(
            $peers,
            static fn(array $peer): bool => $peer['id'] !== $r['id']
        )));
        return ['basis' => ['parent' => self::awardReference($parent),
            'rejected' => PellFederalReportChain::position($r),
                'accepted' => $accepted['anchor'],
            'current' => $current['anchor'],
            'financial_hash' => $financial['basis_hash'], 'inventory_hash' => LedgerSchema::hash($positions)],
            'preview' => ['number' => $request['facts']['number'],
                'sequence' => $request['preview']['disbursement']['sequence'],
                'current_id' => $current['id'], 'current_source' => $current['source_kind'],
                'current_sequence' => $current['sequence'],
                'accepted_amount_minor' => $accepted['amount_minor'],
                'credit_ids' => $request['facts']['credit_ids'], 'amount_minor' => $total,
                'disbursed_on' => $request['preview']['disbursement']['disbursed_on']]];
    }

    private function rejectionBasis(#[\SensitiveParameter] array $r, #[\SensitiveParameter] array $input): array
    {
        \Domain\Aid\ValueObject\PellOriginationRejectionRules::input($input);
        $level = \Domain\Aid\ValueObject\PellOriginationRejectionRules::rejection($r['state']);
        if (\Domain\Aid\ValueObject\PellOriginationRejectionRules::current($r['state'])) {
            throw new \InvalidArgumentException(trans('This rejected origination already has a current resolution.'));
        }
        $d = $r['state']['request'];
        $parent = $this->awards->load(new EntityId($d['award']['id'])) ?? throw new CorruptHistoryException();
        PellFederalFence::verify($parent, $r);
        if ($parent['definition']['financial_actions'] !== []) {
            throw new \InvalidArgumentException(trans('Reconcile actual paid Pell activity through its financial ' .
                'correction workflow.'));
        }
        $unpaid = $this->awardService->verifyExchangeUnpaid(
            new EntityId($d['student_id']),
            $d['year'],
            $d['award']['version']
        );
        $peers = $this->fence->inspect($parent);
        $last = $parent['history'][count($parent['history']) - 1];
        return ['basis' => ['parent' => ['id' => $parent['id'], 'version' => $parent['version'],
            'event_id' => $last['event_id'], 'source_hash' => LedgerSchema::hash($parent['definition'])],
            'rejected' => PellFederalReportChain::position($r),
            'peers' => array_map(
                PellFederalReportChain::position(...),
                array_values(array_filter($peers, static fn(array $p): bool => $p['id'] !== $r['id']))
            ),
            'responses_hash' => LedgerSchema::hash($r['state']['responses']),
            'unpaid' => $unpaid], 'preview' => ['level' => $level]];
    }

    private function proposal(
        #[\SensitiveParameter] array $r,
        int $version,
        #[\SensitiveParameter] array $input,
        #[\SensitiveParameter] string $reason,
        array $scope,
    ): array {
        if ($r["version"] !== $version || $version < 1 || $version >= 64) {
            throw new ConcurrentModificationException();
        }
        \Domain\Aid\ValueObject\SapRules::text($reason, 1000, multiline: true);
        $kind = $input["kind"] ?? null;
        if (in_array($kind, ["response", "web_response"], true)) {
            LedgerSchema::keys($input, [
                "kind",
                "file_id",
                "received_on",
                "reference",
                "source_qualified",
                "qualified",
            ]);
            $response = $this->files->read(new EntityId($input["file_id"]));
            $matched = $kind === 'web_response'
            ? $this->protocol->correlateWeb(self::requestFile($r), $response->bytes())
            : $this->protocol->correlate(self::requestFile($r), $response->bytes());
            if ($matched->protocol !== $response->protocol) {
                throw new CorruptHistoryException();
            }
            $action = array_diff_key($input, ["file_id" => true]) + [
                "file" => $response->metadata(),
                "result" => $matched->result(),
            ];
        } elseif (in_array($kind, ['reconcile_web', 'reconcile_correction'], true)) {
            $basis = $this->reconciliationBasis($r, $input);
            $this->audit->record(
                new EntityId($scope['actor_id']),
                $kind === 'reconcile_correction'
                    ? 'federal_exchange.correction_source_read' : 'federal_exchange.web_source_read',
                new EntityId($r['id'])
            );
            if (LedgerSchema::hash($basis) !== LedgerSchema::hash($this->reconciliationBasis($r, $input))) {
                throw new ConcurrentModificationException();
            }
            $action = $input + $basis;
        } elseif ($kind === 'resolve_rejection') {
            $basis = $this->rejectionBasis($r, $input);
            $this->audit->record(
                new EntityId($scope['actor_id']),
                'federal_exchange.rejection_source_read',
                new EntityId($r['id'])
            );
            if (LedgerSchema::hash($basis) !== LedgerSchema::hash($this->rejectionBasis($r, $input))) {
                throw new ConcurrentModificationException();
            }
            $action = $input + $basis;
        } elseif ($kind === 'resolve_retry') {
            $basis = $this->retryBasis($r, $input);
            $this->audit->record(
                new EntityId($scope['actor_id']),
                'federal_exchange.retry_source_read',
                new EntityId($r['id'])
            );
            if ($basis !== $this->retryBasis($r, $input)) {
                throw new ConcurrentModificationException();
            }
            $action = $input + $basis;
        } else {
            $action = $input;
        }
        FederalExchangeRules::action($action);
        if ($kind === "prepare") {
            throw new \InvalidArgumentException();
        }
        if ($kind === "handoff") {
            if (
                $r["state"]["request"]["institution"]["transport"] !== "saig" ||
                !in_array(
                    $r["state"]["status"],
                    ["prepared", "handed_off"],
                    true,
                )
            ) {
                throw new \InvalidArgumentException(
                    trans(
                        "This file requires its selected transport or recorded reconciliation workflow.",
                    ),
                );
            }
            $this->currentPacket($r);
        }
        if ($kind === "release" && $r["state"]["request"]["facts"]["purpose"] === "origination") {
            $d = $r["state"]["request"];
            // A custody release does not authorize erasing subsequently observed cash.
            $this->awardService->verifyExchangeUnpaid(
                new EntityId($d["student_id"]),
                $d["year"],
                $d["award"]["version"],
            );
        }
        FederalExchangeRules::apply($r["state"], $action, [
            "version" => $version + 1,
            "event_id" => EntityId::generate()->value,
            "actor_id" => $scope["actor_id"],
            "on" => $this->clock->now()->format("Y-m-d"),
            "effective_at" => $this->clock->now()->format(DATE_ATOM),
            "recorded_at" => $this->clock->now()->format(DATE_ATOM),
        ]);
        return [
            "id" => $r["id"],
            "version" => $version,
            "action" => $action,
            "reason" => $reason,
            "basis_hash" => LedgerSchema::hash($scope),
            "input_hash" => LedgerSchema::hash($input),
        ];
    }

    public function review(
        EntityId $file,
        int $version,
        #[\SensitiveParameter] array $input,
        #[\SensitiveParameter] string $reason,
    ): array {
        return $this->transactions->run(function () use (
            $file,
            $version,
            $input,
            $reason,
        ): array {
            $this->roles->lock();
            $kind = $input["kind"] ?? null;
            [$r, $scope] = $this->scoped(
                $file,
                true,
                in_array($kind, ["handoff", "response", "web_response"], true),
                in_array($kind, self::RESOLUTION_ACTIONS, true),
            );
            $p = $this->proposal($r, $version, $input, $reason, $scope);
            $actor = new EntityId($scope["actor_id"]);
            $this->audit->record(
                $actor,
                "federal_exchange.action_reviewed",
                $file,
            );
            [$after, $afterScope] = $this->scoped(
                $file,
                true,
                in_array($kind, ["handoff", "response", "web_response"], true),
                in_array($kind, self::RESOLUTION_ACTIONS, true),
            );
            if (
                $scope !== $afterScope ||
                LedgerSchema::hash($p) !==
                    LedgerSchema::hash(
                        $this->proposal(
                            $after,
                            $version,
                            $input,
                            $reason,
                            $afterScope,
                        ),
                    )
            ) {
                throw new ConcurrentModificationException();
            }
            return $this->issue($p, $actor, EntityId::generate());
        });
    }

    public function confirm(
        EntityId $file,
        int $version,
        #[\SensitiveParameter] array $input,
        #[\SensitiveParameter] string $reason,
        EntityId $operation,
        #[\SensitiveParameter] string $token,
    ): array {
        return $this->confirming($file, $version, $input, $reason, $operation, $token, false);
    }

    /**
     * Reads back a confirmed federal file action under the confirmation's own checks; records nothing.
     *
     * @throws RecordNotFoundException When the action was never confirmed.
     */
    public function confirmed(
        EntityId $file,
        int $version,
        #[\SensitiveParameter] array $input,
        #[\SensitiveParameter] string $reason,
        EntityId $operation,
        #[\SensitiveParameter] string $token,
    ): array {
        return $this->confirming($file, $version, $input, $reason, $operation, $token, true);
    }

    private function confirming(
        EntityId $file,
        int $version,
        #[\SensitiveParameter] array $input,
        #[\SensitiveParameter] string $reason,
        EntityId $operation,
        #[\SensitiveParameter] string $token,
        bool $replay,
    ): array {
        return $this->transactions->run(function () use (
            $file,
            $version,
            $input,
            $reason,
            $operation,
            $token,
            $replay,
        ): array {
            $this->roles->lock();
            $kind = $input["kind"] ?? null;
            [$r, $scope] = $this->scoped(
                $file,
                true,
                in_array($kind, ["handoff", "response", "web_response"], true),
                in_array($kind, self::RESOLUTION_ACTIONS, true),
            );
            $actor = new EntityId($scope["actor_id"]);
            $known = $this->retry(
                $r,
                $version,
                (string) $kind,
                LedgerSchema::hash($input),
                $reason,
                $actor,
                $operation,
                $token,
            );
            if ($known !== null) {
                if (
                    $scope !==
                    $this->authority(
                        new EntityId($r["state"]["request"]["student_id"]),
                        true,
                        in_array($kind, ["handoff", "response", "web_response"], true),
                        in_array($kind, self::RESOLUTION_ACTIONS, true),
                    )
                ) {
                    throw new ConcurrentModificationException();
                }
                return $known;
            }
            if ($replay) {
                throw new RecordNotFoundException(trans('Federal file action not found.'));
            }
            $p = $this->proposal($r, $version, $input, $reason, $scope);
            $this->proof->validate(
                $token,
                "federal_exchange",
                $kind,
                $file,
                $actor,
                $operation,
                LedgerSchema::hash($p),
            );
            $saved = $this->ledger->record(
                $file,
                $p["action"],
                $version,
                $p["basis_hash"],
                $p["input_hash"],
                new EventContext(
                    $actor,
                    $this->clock->now(),
                    $operation,
                    reason: $reason,
                ),
            );
            $this->audit->record(
                $actor,
                "federal_exchange.action_recorded",
                $file,
            );
            [$after, $afterScope] = $this->scoped(
                $file,
                true,
                in_array($kind, ["handoff", "response", "web_response"], true),
                in_array($kind, self::RESOLUTION_ACTIONS, true),
            );
            if (
                $scope !== $afterScope ||
                $after["version"] !== $saved["version"] ||
                LedgerSchema::hash($p) !==
                    LedgerSchema::hash(
                        $this->proposal(
                            $r,
                            $version,
                            $input,
                            $reason,
                            $afterScope,
                        ),
                    )
            ) {
                throw new ConcurrentModificationException();
            }
            $this->proof->validate(
                $token,
                "federal_exchange",
                $kind,
                $file,
                $actor,
                $operation,
                LedgerSchema::hash($p),
            );
            return $saved;
        });
    }

    public function reviewResponse(
        EntityId $file,
        int $version,
        #[\SensitiveParameter] string $bytes,
        #[\SensitiveParameter] array $facts,
        #[\SensitiveParameter] string $reason,
        bool $web = false,
        ?EntityId $responseId = null,
    ): array {
        return $this->transactions->run(function () use (
            $file,
            $version,
            $bytes,
            $facts,
            $reason,
            $web,
            $responseId,
        ): array {
            $input = $this->retainResponse($file, $version, $bytes, $facts, $web, $responseId ?? EntityId::generate());
            return $this->review($file, $version, $input, $reason) + [
                "input" => $input,
            ];
        });
    }

    /** Retains an uploaded COD response under the caller's id after the same checks as its review. */
    public function stageResponse(
        EntityId $file,
        int $version,
        #[\SensitiveParameter] string $bytes,
        #[\SensitiveParameter] array $facts,
        bool $web,
        EntityId $responseId,
    ): void {
        $this->transactions->run(function () use ($file, $version, $bytes, $facts, $web, $responseId): void {
            $this->retainResponse($file, $version, $bytes, $facts, $web, $responseId);
        });
    }

    /** Reviews a retained COD response; the review re-correlates the retained bytes with the request. */
    public function stagedResponse(
        EntityId $file,
        int $version,
        #[\SensitiveParameter] array $facts,
        #[\SensitiveParameter] string $reason,
        bool $web,
        EntityId $responseId,
    ): array {
        LedgerSchema::keys($facts, [
            "received_on",
            "reference",
            "source_qualified",
            "qualified",
        ]);
        $input = [
            "kind" => $web ? "web_response" : "response",
            "file_id" => $responseId->value,
            ...$facts,
        ];
        return $this->review($file, $version, $input, $reason) + [
            "input" => $input,
        ];
    }

    private function retainResponse(
        EntityId $file,
        int $version,
        #[\SensitiveParameter] string $bytes,
        #[\SensitiveParameter] array $facts,
        bool $web,
        EntityId $responseId,
    ): array {
        $this->roles->lock();
        LedgerSchema::keys($facts, [
            "received_on",
            "reference",
            "source_qualified",
            "qualified",
        ]);
        [$r] = $this->scoped($file, true, true);
        $sent = self::requestFile($r);
        $matched = $web ? $this->protocol->correlateWeb($sent, $bytes) : $this->protocol->correlate($sent, $bytes);
        $result = $matched->result();
        $request = $r["state"]["request"]["file"];
        $response = new FederalFile(
            $responseId,
            $matched->protocol,
            "inbound",
            "CRPG27OP",
            $request["mailbox"],
            $web ? $result['document_id'] : $request["external_id"],
            $bytes,
        );
        // Validate the actual transition and qualifications before retaining an upload.
        FederalExchangeRules::apply(
            $r["state"],
            [
                "kind" => $web ? "web_response" : "response",
                ...$facts,
                "file" => $response->metadata(),
                "result" => $result,
            ],
            ["on" => $this->clock->now()->format("Y-m-d")],
        );
        if ($r["version"] !== $version || $version >= 64) {
            throw new ConcurrentModificationException();
        }
        $this->files->retain($response);
        return [
            "kind" => $web ? "web_response" : "response",
            "file_id" => $response->id->value,
            ...$facts,
        ];
    }

    private function lease(#[\SensitiveParameter] array $r, #[\SensitiveParameter] array $scope): void
    {
        if (!in_array($r["state"]["status"], ["handed_off"], true)) {
            throw new AccessDeniedException();
        }
        $last =
        $r["state"]["handoffs"][count($r["state"]["handoffs"]) - 1] ?? null;
        if ($last === null || $last["actor_id"] !== $scope["actor_id"]) {
            throw new AccessDeniedException();
        }
        $at = new \DateTimeImmutable($last["effective_at"]);
        if (
            $at > $this->clock->now() ||
            $at->modify("+5 minutes") < $this->clock->now()
        ) {
            throw new AccessDeniedException(
                trans(
                    "Review a fresh private handoff before downloading this file.",
                ),
            );
        }
    }

    public function download(EntityId $file): FederalFile
    {
        return $this->transactions->run(function () use ($file): FederalFile {
            $this->roles->lock();
            [$r, $scope] = $this->scoped($file, true, true);
            $this->lease($r, $scope);
            $this->currentPacket($r);
            $this->audit->record(
                new EntityId($scope["actor_id"]),
                "federal_exchange.file_downloaded",
                $file,
            );
            [$after, $afterScope] = $this->scoped($file, true, true);
            if ($after["version"] !== $r["version"] || $scope !== $afterScope) {
                throw new ConcurrentModificationException();
            }
            $this->lease($after, $afterScope);
            $this->currentPacket($after);
            return $this->files->read($file);
        });
    }

    private static function summary(
        #[\SensitiveParameter] array $r,
        #[\SensitiveParameter] array $peers,
        #[\SensitiveParameter] array $inventory
    ): array {
        $request = $r["state"]["request"];
        $rejectionLevel = null;
        try {
            $rejectionLevel = \Domain\Aid\ValueObject\PellOriginationRejectionRules::rejection($r['state']);
        } catch (\InvalidArgumentException) {
            // A receipt, correction, duplicate or contradictory response cannot offer unpaid rejection resolution.
        }
        $acceptedIdentity = false;
        if ($request['facts']['purpose'] === 'origination') {
            try {
                $acceptedIdentity = PellFederalReportChain::outcome($r) === 'A';
            } catch (\InvalidArgumentException) {
                // Unknown or conflicting identity acceptance remains explicitly unavailable.
            }
        }
        $corrections = [];
        foreach (
            ['school' => $r['state']['responses'], 'web' => $r['state']['web_responses']] as $kind => $observations
        ) {
            foreach ($observations as $o) {
                if ($o['result']['correction'] === null) {
                    continue;
                }
                $qualifiable = false;
                try {
                    \Domain\Aid\ValueObject\PellCorrectionReconciliationRules::corrected($o);
                    $qualifiable = true;
                } catch (\InvalidArgumentException) {
                    // Incomplete, unsupported and conflicting corrections remain visible but unavailable.
                }
                $corrections[] = ['id' => $o['file']['id'], 'source_kind' => $kind,
                    'document_id' => $o['file']['external_id'], 'correction' => $o['result']['correction'],
                    'qualifiable' => $qualifiable,
                    'current' => \Domain\Aid\ValueObject\PellCorrectionReconciliationRules::current(
                        $r['state'],
                        $o['file']['id']
                    )];
            }
        }
        $school = array_find(PellFederalReportChain::nodes([$r]), static fn(array $n): bool =>
            $n['source_kind'] === 'school');
        return [
            'correction_sources' => $corrections,
            'school_checkpoint' => $school === null ? null : array_diff_key(
                $school,
                ['anchor' => true, 'reduction_events' => true]
            ),
            "id" => $r["id"],
            "version" => $r["version"],
            "student_id" => $request["student_id"],
            "year" => $request["year"],
            "status" => $r["state"]["status"],
            'origination_accepted' => $acceptedIdentity,
            'web_responses' => array_map(static fn(array $o): array => [
                'id' => $o['file']['id'], 'version' => $o['version'], 'event_id' => $o['event_id'],
                'document_id' => $o['file']['external_id'], 'received_on' => $o['received_on'],
                'result' => $o['result']], $r['state']['web_responses']),

            'web_checkpoints' => array_map(static fn(array $n): array => array_diff_key(
                $n,
                ['anchor' => true, 'reduction_events' => true]
            ), array_values(array_filter(
                PellFederalReportChain::nodes([$r]),
                static fn(array $n): bool => $n['source_kind'] === 'web'
            ))),
            'correction_reconciliation_current' => $r['state']['correction_reconciliations'] === [] ? null
                : \Domain\Aid\ValueObject\PellCorrectionReconciliationRules::current($r['state']) &&
                    PellFederalReportChain::financialCurrent($peers, $inventory),
            'web_reconciliation_current' => $r['state']['web_reconciliations'] === [] &&
                !array_any($r['state']['correction_reconciliations'], static fn(array $a): bool =>
                    $a['source_kind'] === 'web') ? null
                : \Domain\Aid\ValueObject\PellWebReconciliationRules::covered($r['state']) &&
                    PellFederalReportChain::financialCurrent($peers, $inventory, $r['id']),
            "rejection_level" => $rejectionLevel,
            'rejection_resolution_current' => $r['state']['rejection_resolutions'] === [] ? null
                : \Domain\Aid\ValueObject\PellOriginationRejectionRules::current($r['state']),
            'retry_resolution_current' => $r['state']['retry_resolutions'] === [] ? null
                : PellFederalReportChain::resolutionCurrent($r, $peers),
            'purpose' => $request['facts']['purpose'],
            'reporting' => $request['facts']['purpose'] === 'disbursement'
                ? array_intersect_key($request['facts'], array_flip(['origin_id', 'previous_id', 'number',
                    'credit_ids', 'enrollment_school_code', 'enrollment_status', 'enrollment_intensity',
                        'program'])) : null,
            "award" => $request["award"],
            'file' => array_diff_key($request['file'], ['sha256' => true]),
            "transport" => $request["institution"]["transport"],
            "preview" => array_diff_key($request["preview"], [
                "ssn_last_four" => true,
            ]),
            "prepared_on" => $request["prepared_on"],
        ];
    }

    private function queueActor(): EntityId
    {
        $actor = $this->gate();
        foreach (FederalExchangeQueue::DUTIES as $duty) {
            if (
                $this->access->requirePermission($duty)->value !== $actor->value ||
                !$this->roles->allows($actor->value, $duty)
            ) {
                throw new AccessDeniedException();
            }
        }
        return $actor;
    }

    private function queueCapture(
        #[\SensitiveParameter] array $rows,
        HistoryReadBudget $budget,
        bool $recordReads
    ): array {
        $contexts = $scopes = $items = [];
        foreach (array_slice($rows, 0, 10) as $row) {
            $student = new EntityId($row['student_id']);
            $key = $row['student_id'] . ':' . $row['year'];
            $scope = $this->authority($student);
            $this->locks($student, $scope);
            $scopes[$key] = $scope;
            $contexts[$key] ??= $this->awardInventory($student, (int) $row['year'], $budget, $recordReads);
            $item = array_find($contexts[$key]['items'], static fn(array $item): bool => $item['id'] === $row['id'])
            ?? throw new CorruptHistoryException();
            $items[] = FederalExchangeQueue::item($item, $scope);
        }
        return ['contexts' => $contexts, 'scopes' => $scopes, 'items' => $items];
    }

    public function worklist(?int $year, string $filter, ?EntityId $after = null): array
    {
        return $this->transactions->run(function () use ($year, $filter, $after): array {
            $this->roles->lock();
            $actor = $this->queueActor();
            if (
                ($year !== null && ($year < 2000 || $year > 2200)) ||
                !in_array($filter, FederalExchangeQueue::FILTERS, true)
            ) {
                throw new \InvalidArgumentException(trans('Choose a valid exchange queue year and work filter.'));
            }
            $budget = new HistoryReadBudget(
                maximumEvents: 4096,
                maximumBytes: 33554432,
                maximumMilliseconds: 10000
            );
            $rows = $this->ledger->records->page($year, $after);
            if (count($rows) > 11 || !array_is_list($rows)) {
                throw new CorruptHistoryException();
            }
            $previous = $after?->value ?? '';
            foreach ($rows as $row) {
                new EntityId($row['id']);
                if (strcmp($previous, $row['id']) >= 0) {
                    throw new CorruptHistoryException();
                }
                $previous = $row['id'];
            }
            $snapshot = $this->queueCapture($rows, $budget, true);
            $this->audit->record($actor, 'federal_exchange.queue_read', $actor);
            $again = $this->ledger->records->page($year, $after);
            if (
                $this->queueActor()->value !== $actor->value || $rows !== $again ||
                $snapshot !== $this->queueCapture($again, $budget, false)
            ) {
                throw new ConcurrentModificationException();
            }
            $budget->checkTime();
            return ['items' => array_values(array_filter($snapshot['items'], static fn(array $item): bool =>
                $filter === 'all' || ($filter === 'pending' ? $item['queue_kind'] !== 'recorded'
                    : $item['queue_kind'] === $filter))),
                'year' => $year, 'filter' => $filter,
                'next_after' => count($rows) > 10 ? $rows[9]['id'] : null];
        });
    }

    private function reportingCapture(
        #[\SensitiveParameter] array $rows,
        HistoryReadBudget $budget,
        bool $recordReads
    ): array {
        $sources = $items = [];
        foreach (array_slice($rows, 0, 10) as $row) {
            $budget->checkTime();
            $student = new EntityId($row['student_id']);
            $year = (int) $row['year'];
            $id = PellAwardLedger::id($student, $year);
            if ($row['id'] !== $id->value) {
                throw new CorruptHistoryException();
            }
            $scope = $this->authority($student);
            $this->locks($student, $scope);
            $parent = $this->awards->load($id, $budget) ?? throw new CorruptHistoryException();
            if ($parent['definition']['person_id'] !== $scope['person_id']) {
                throw new AccessDeniedException();
            }
            $peers = $this->fence->inspect($parent, $budget);
            $financial = $this->disbursements->capture($parent);
            $summaries = [];
            foreach ($peers as $peer) {
                $summaries[] = self::summary($peer, $peers, $financial['items']);
            }
            $sources[] = ['scope' => $scope, 'parent' => $parent, 'peers' => $peers, 'financial' => $financial];
            if ($financial['items'] !== []) {
                $items[] = ['id' => $id->value, 'version' => $parent['version'],
                    'student_id' => $student->value, 'year' => $year,
                    'student' => ['institutional_id' => $scope['identity'][1],
                        'name' => trim($scope['identity'][2] . ' ' . $scope['identity'][3])],
                    ...PellFederalReportingQueue::summarize($peers, $financial['items'], $summaries)];
            }
            if ($recordReads) {
                $this->audit->record(new EntityId($scope['actor_id']), 'federal_exchange.financial_source_read', $id);
            }
        }
        return ['sources' => $sources, 'items' => $items];
    }

    public function reportingWorklist(?int $year, string $filter, ?EntityId $after = null): array
    {
        return $this->transactions->run(function () use ($year, $filter, $after): array {
            $this->roles->lock();
            $actor = $this->queueActor();
            if (
                ($year !== null && ($year < 2000 || $year > 2200)) ||
                !in_array($filter, PellFederalReportingQueue::FILTERS, true)
            ) {
                throw new \InvalidArgumentException(trans('Choose a valid reporting queue year and work filter.'));
            }
            $budget = new HistoryReadBudget(
                maximumEvents: 4096,
                maximumBytes: 33554432,
                maximumMilliseconds: 10000
            );
            $rows = $this->awards->records->page($year, $after);
            if (count($rows) > 11 || !array_is_list($rows)) {
                throw new CorruptHistoryException();
            }
            $previous = $after?->value ?? '';
            foreach ($rows as $row) {
                new EntityId($row['id']);
                if (strcmp($previous, $row['id']) >= 0) {
                    throw new CorruptHistoryException();
                }
                $previous = $row['id'];
            }
            $snapshot = $this->reportingCapture($rows, $budget, true);
            $this->audit->record($actor, 'federal_exchange.reporting_queue_read', $actor);
            $again = $this->awards->records->page($year, $after);
            if (
                $this->queueActor()->value !== $actor->value || $again !== $rows ||
                $snapshot !== $this->reportingCapture($again, $budget, false)
            ) {
                throw new ConcurrentModificationException();
            }
            $budget->checkTime();
            $items = [];
            foreach ($snapshot['items'] as $item) {
                if (PellFederalReportingQueue::matches($item, $filter)) {
                    $items[] = $item;
                }
            }
            return ['items' => $items, 'year' => $year, 'filter' => $filter,
                'next_after' => count($rows) > 10 ? $rows[9]['id'] : null];
        });
    }

    public function forAward(EntityId $student, int $year): array
    {
        return $this->awardInventory($student, $year, null, true);
    }

    private function awardInventory(
        EntityId $student,
        int $year,
        ?HistoryReadBudget $budget,
        bool $recordRead
    ): array {
        return $this->transactions->run(function () use (
            $student,
            $year,
            $budget,
            $recordRead,
        ): array {
            $this->roles->lock();
            $scope = $this->authority($student);
            $parent = $this->awards->load(PellAwardLedger::id($student, $year), $budget);
            if (
                $parent !== null &&
                $parent["definition"]["person_id"] !== $scope["person_id"]
            ) {
                throw new AccessDeniedException();
            }
            $peers = $parent === null ? [] : $this->fence->inspect($parent, $budget);
            $disbursements = $parent === null ? ['items' => [], 'basis_hash' => null]
                : $this->disbursements->capture($parent);
            $items = array_map(static fn(array $item): array =>
                self::summary($item, $peers, $disbursements['items']), $peers);
            if ($recordRead) {
                $this->audit->record(
                    new EntityId($scope["actor_id"]),
                    "federal_exchange.award_read",
                    PellAwardLedger::id($student, $year),
                );
            }
            if (
                $scope !== $this->authority($student) ||
                ($parent["version"] ?? 0) !==
                    ($this->awards->load(PellAwardLedger::id($student, $year), $budget)[
                        "version"
                    ] ??
                        0)
            ) {
                throw new ConcurrentModificationException();
            }
            if (
                $parent !== null && ($disbursements !== $this->disbursements->capture($parent) ||
                $peers !== $this->fence->inspect($parent, $budget))
            ) {
                throw new ConcurrentModificationException();
            }
            return [
                "award_version" => $parent["version"] ?? 0,
                'disbursements' => $disbursements['items'],
                "items" => $items,
            ];
        });
    }

    public function show(EntityId $file, int $before = 65): array
    {
        return $this->transactions->run(function () use (
            $file,
            $before,
        ): array {
            $this->roles->lock();
            if ($before < 1 || $before > 65) {
                throw new \InvalidArgumentException();
            }
            [$r, $scope] = $this->scoped($file);
            $parent = $this->awards->load(new EntityId($r['state']['request']['award']['id']))
                ?? throw new CorruptHistoryException();
            $peers = $this->fence->inspect($parent);
            $inventory = $r['state']['web_reconciliations'] === [] &&
                $r['state']['correction_reconciliations'] === [] ? null : $this->disbursements->capture($parent);
            $rows = array_values(
                array_filter(
                    array_reverse($r["history"]),
                    static fn(array $item): bool => $item["version"] < $before,
                ),
            );
            $more = count($rows) > 10;
            $rows = array_slice($rows, 0, 10);
            $items = array_map(static function (array $item): array {
                $action =
                    $item["action"]["kind"] === "prepare"
                        ? ["kind" => "prepare"]
                        : $item["action"];
                return array_intersect_key(
                    $item,
                    array_flip([
                        "version",
                        "actor_id",
                        "on",
                        "recorded_at",
                        "reason",
                    ]),
                ) + ['action' => self::publicAction($action)];
            }, $rows);
            $this->audit->record(
                new EntityId($scope["actor_id"]),
                "federal_exchange.read",
                $file,
            );
            [$after, $afterScope] = $this->scoped($file);
            $currentParent = $this->awards->load(new EntityId($r['state']['request']['award']['id']))
                ?? throw new CorruptHistoryException();
            if (
                $r["version"] !== $after["version"] || $scope !== $afterScope ||
                $parent['version'] !== $currentParent['version'] ||
                $peers !== $this->fence->inspect($currentParent) ||
                ($inventory !== null && $inventory !== $this->disbursements->capture($currentParent))
            ) {
                throw new ConcurrentModificationException();
            }
            return self::summary($r, $peers, $inventory['items'] ?? []) + [
                "history" => $items,
                "next_before" => $more
                    ? $rows[count($rows) - 1]["version"]
                    : null,
            ];
        });
    }
}
