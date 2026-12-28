<?php

declare(strict_types=1);

namespace Domain\Transcript\Service;

use DateTimeImmutable;
use DateTimeZone;
use Domain\Admissions\Repository\AdmissionsRepository;
use Domain\Audit\Repository\AuditTrail;
use Domain\Catalog\Service\PublishedProgramReader;
use Domain\Communications\Service\MessageCipher;
use Domain\DegreeAudit\Service\AcademicInputVerifier;
use Domain\Person\Service\ProfileLedger;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\HistoryReadBudget;
use Domain\Shared\EventSourcing\HistoryReadLimitException;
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
use Domain\Student\Service\StudentPrimaryProgramLedger;
use Domain\Transcript\Repository\TranscriptRepository;
use Domain\Transcript\Repository\TranscriptReleasePolicyRepository;
use Domain\Transcript\ValueObject\TranscriptHoldRelease;
use Domain\Transcript\ValueObject\TranscriptReleasePolicy;
use Domain\Transcript\ValueObject\TranscriptStandingPresentation;
use Domain\Transcript\ValueObject\TranscriptReleaseConfirmation;
use Domain\Transcript\ValueObject\TranscriptIssuer;
use Domain\Transcript\ValueObject\TranscriptPursuitSelection;
use Domain\Transcript\ValueObject\TranscriptLayout;

use function Codefy\Framework\Helpers\trans;

final readonly class TranscriptFulfillmentService
{
    public function __construct(
        private TranscriptRepository $records,
        private AdmissionsRepository $admissions,
        private StudentRecordRepository $students,
        private TranscriptDocumentRenderer $renderer,
        private TranscriptIssuer $issuer,
        private StudentAccess $access,
        private UnitOfWork $transactions,
        private AuditTrail $audit,
        private MessageCipher $cipher,
        private Clock $clock,
        private ReviewProof $reviews,
        private AcademicInputVerifier $academicInputs,
        private ProfileLedger $profiles,
        private StudentPrimaryProgramLedger $primaryPrograms,
        private PublishedProgramReader $programDefinitions,
        private TranscriptLayoutCatalog $layouts,
        private TranscriptReleasePolicyRepository $releasePolicies,
        private TranscriptStandingSource $standing,
        private TranscriptNotifications $notifications,
        private \Domain\Graduation\Service\GraduationReader $graduation,
        private \Domain\ServiceFee\Service\FeeClearance $fees,
        private TranscriptGpaService $gpa,
        private TranscriptCalculationSource $calculationSources,
        private TranscriptCalculationService $calculations,
        private TranscriptPursuitSource $pursuits,
        private TranscriptReleaseHolds $holds,
    ) {
    }

    private function authorize(?EntityId $expected = null): EntityId
    {
        $actor = $this->access->requirePermission("sis:transcript:manage");
        if (
            $this->access->requirePermission("sis:student:read")->value !== $actor->value ||
            ($expected !== null && $actor->value !== $expected->value)
        ) {
            throw new AccessDeniedException("The transcript staff account changed. Review again.");
        }
        return $actor;
    }

    /** @return array<string, mixed> */
    public function review(
        EntityId $request,
        ?string $layoutCode = null,
        ?EntityId $calculationProfile = null,
        array $assignments = [],
    ): array {
        $actor = $this->authorize();
        $assignments = TranscriptPursuitSelection::ids($assignments);
        $routing = $this->routing($request);
        return $this->transactions->run(function () use (
            $request,
            $routing,
            $actor,
            $layoutCode,
            $calculationProfile,
            $assignments
        ): array {
            $this->lock($request, $routing);
            $this->authorize($actor);
            $budget = new HistoryReadBudget();
            $context = $this->context($request, $layoutCode, $calculationProfile, $budget, $assignments);
            $profiles = $this->calculationSources->choices($context['layout_scope'], $budget);
            $pursuits = ($context['snapshot']['purpose'] ?? 'academic') === 'academic'
                ? $this->pursuits->choices($routing['student'], $budget) : [];
            $this->audit->record($actor, "transcript.preparation_reviewed", $request);
            $this->authorize($actor);
            if ($assignments !== []) {
                $this->check($this->revision($this->context(
                    $request,
                    $layoutCode,
                    $calculationProfile,
                    budget: $budget,
                    assignments: $assignments
                )), $this->revision($context));
            }
            if (
                $calculationProfile !== null && $context['snapshot']['calculation_policy'] !==
                $this->calculationSources->select($calculationProfile, $context['layout_scope'], $budget)
            ) {
                throw new ConcurrentModificationException();
            }
            $revision = $this->revision($context);
            $operation = EntityId::generate();
            return $context + [
                'pursuits' => $pursuits,
                'calculation_profiles' => array_map(static fn(array $profile): array =>
                    array_intersect_key($profile, array_flip(['id', 'code', 'label'])), $profiles),
                'layouts' => array_map(
                    static fn(TranscriptLayout $layout): array => $layout->describe(),
                    (new TranscriptPresentation($this->layouts))->choices($context['layout_scope'], true, true)
                ),
                "revision" => $revision,
                "operation_id" => $operation->value,
                "review_token" => $this->reviews->issue(
                    "transcript.review",
                    "prepare",
                    $request,
                    $actor,
                    $operation,
                    $revision,
                ),
            ];
        });
    }

    /** Private, explicitly requested preview. It neither prepares nor delivers an official document. */
    public function preview(
        EntityId $request,
        EntityId $operation,
        string $revision,
        #[\SensitiveParameter] string $reviewToken,
        ?string $layoutCode = null,
        ?EntityId $calculationProfile = null,
        array $assignments = [],
    ): string {
        $actor = $this->authorize();
        $assignments = TranscriptPursuitSelection::ids($assignments);
        $routing = $this->routing($request);
        $context = $this->transactions->run(function () use (
            $request,
            $operation,
            $revision,
            $reviewToken,
            $layoutCode,
            $calculationProfile,
            $assignments,
            $actor,
            $routing
        ): array {
            $this->lock($request, $routing);
            $this->authorize($actor);
            $this->reviews->validate(
                $reviewToken,
                'transcript.review',
                'prepare',
                $request,
                $actor,
                $operation,
                $revision
            );
            $context = $this->context($request, $layoutCode, $calculationProfile, assignments: $assignments);
            $this->check($this->revision($context), $revision);
            return $context;
        });
        $html = $this->renderedHtml($context['snapshot'] + ['presentation' => $context['layout'], 'preview' => true]);
        $this->transactions->run(function () use (
            $request,
            $operation,
            $revision,
            $reviewToken,
            $layoutCode,
            $calculationProfile,
            $assignments,
            $actor,
            $routing
        ): void {
            $this->lock($request, $routing);
            $this->check($this->revision($this->context(
                $request,
                $layoutCode,
                $calculationProfile,
                assignments: $assignments
            )), $revision);
            $this->reviews->validate(
                $reviewToken,
                'transcript.review',
                'prepare',
                $request,
                $actor,
                $operation,
                $revision
            );
            $this->audit->record($actor, 'transcript.preparation_previewed', $request);
            $this->authorize($actor);
            if ($calculationProfile !== null || $assignments !== []) {
                $this->check($this->revision($this->context(
                    $request,
                    $layoutCode,
                    $calculationProfile,
                    assignments: $assignments
                )), $revision);
            }
            $this->reviews->validate(
                $reviewToken,
                'transcript.review',
                'prepare',
                $request,
                $actor,
                $operation,
                $revision
            );
        });
        return $html;
    }

    /** @return array<string, mixed> */
    public function prepare(
        EntityId $request,
        EntityId $operation,
        string $revision,
        bool $releaseReviewed,
        #[\SensitiveParameter] string $reviewToken,
        ?string $layoutCode = null,
        ?TranscriptReleaseConfirmation $release = null,
        ?EntityId $calculationProfile = null,
        array $assignments = [],
        ?TranscriptHoldRelease $holdRelease = null,
    ): array {
        $actor = $this->authorize();
        $assignments = TranscriptPursuitSelection::ids($assignments);
        if (!$releaseReviewed) {
            throw new ValidationException([
                [
                    "field" => "release_reviewed",
                    "message" => "Confirm the academic record and institutional release checks.",
                ],
            ]);
        }
        $existing = $this->records->document($operation);
        if ($existing !== null) {
            return $this->replay(
                $existing,
                $request,
                $actor,
                $revision,
                $layoutCode,
                $release,
                $calculationProfile,
                $assignments,
                $holdRelease
            );
        }
        $this->reviews->validate(
            $reviewToken,
            "transcript.review",
            "prepare",
            $request,
            $actor,
            $operation,
            $revision,
        );
        $routing = $this->routing($request);
        $preparation = $this->transactions->run(function () use (
            $request,
            $routing,
            $actor,
            $revision,
            $reviewToken,
            $operation,
            $layoutCode,
            $calculationProfile,
            $assignments,
            $release,
            $holdRelease,
        ): array {
            $this->lock($request, $routing);
            $this->authorize($actor);
            $existing = $this->records->document($operation);
            if ($existing !== null) {
                return [
                    "existing" => $this->replay(
                        $existing,
                        $request,
                        $actor,
                        $revision,
                        $layoutCode,
                        $release,
                        $calculationProfile,
                        $assignments,
                        $holdRelease
                    ),
                ];
            }
            $context = $this->context($request, $layoutCode, $calculationProfile, assignments: $assignments);
            $this->check($this->revision($context), $revision);
            $this->policy($context)->confirm("preparation", $release);
            $this->holdDecision($context, $holdRelease);
            $this->reviews->validate(
                $reviewToken,
                "transcript.review",
                "prepare",
                $request,
                $actor,
                $operation,
                $revision,
            );
            $this->authorize($actor);
            return ["context" => $context];
        });
        if (isset($preparation["existing"])) {
            return $preparation["existing"];
        }
        $context = $preparation["context"];

        if (trim($this->issuer->name) === "") {
            throw new ValidationException([
                [
                    "field" => "issuer",
                    "message" => "Configure the institutional transcript issuer before preparing a document.",
                ],
            ]);
        }
        // Rendering runs outside database locks. A second locked review validates the exact snapshot before saving.
        $document = $context["snapshot"] + [
            'presentation' => $context['layout'],
            "document_id" => $operation->value,
            "issued_at" => $this->now(),
            "preview" => false,
        ];
        $html = $this->renderedHtml($document);
        $pdf = $this->renderer->pdf($document);
        if (!str_starts_with($pdf, "%PDF-") || strlen($pdf) > 4 * 1024 * 1024) {
            throw new ValidationException([
                [
                    "field" => "document",
                    "message" => "The generated document exceeds the supported PDF size or is invalid.",
                ],
            ]);
        }
        $packet = json_encode([
            'revision' => $revision,
            'academic_revision' => $this->academicRevision($context['snapshot']),
            'document' => $document,
            'pdf' => base64_encode($pdf),
            'html' => $html,
            'html_hash' => hash('sha256', $html),
            'release_review' => $this->policy($context)->evidence(
                'preparation',
                $actor,
                $document['issued_at'],
                $release
            ),
        ] + $this->holdEvidence($context, $holdRelease, $actor, $document['issued_at']), JSON_THROW_ON_ERROR);
        if (strlen($packet) > 6 * 1024 * 1024) {
            throw new ValidationException([['field' => 'document',
                'message' => 'The combined transcript exceeds the supported document size.']]);
        }
        // Protect the complete artifact before acquiring commit locks; source checks still run after encryption.
        $encrypted = $this->cipher->seal($packet);
        $pdfHash = hash('sha256', $pdf);
        unset($packet, $pdf, $html);
        return $this->transactions->run(function () use (
            $request,
            $operation,
            $revision,
            $actor,
            $context,
            $document,
            $pdfHash,
            $encrypted,
            $routing,
            $reviewToken,
            $layoutCode,
            $calculationProfile,
            $assignments,
            $release,
            $holdRelease,
        ): array {
            $this->lock($request, $routing);
            $this->authorize($actor);
            $existing = $this->records->document($operation);
            if ($existing !== null) {
                return $this->replay(
                    $existing,
                    $request,
                    $actor,
                    $revision,
                    $layoutCode,
                    $release,
                    $calculationProfile,
                    $assignments,
                    $holdRelease
                );
            }
            $current = $this->context($request, $layoutCode, $calculationProfile, assignments: $assignments);
            $this->check($this->revision($current), $revision);
            $this->reviews->validate(
                $reviewToken,
                "transcript.review",
                "prepare",
                $request,
                $actor,
                $operation,
                $revision,
            );
            $this->releasePolicies->assertCurrent($this->policy($context));
            $this->policy($context)->confirm("preparation", $release);
            $this->holdDecision($current, $holdRelease);
            $version = $current["request_version"];
            $record = [
                "request_id" => $request->value,
                "actor_id" => $actor->value,
                "prepared_version" => $version + 1,
                "created_at" => $document["issued_at"],
                "pdf_hash" => $pdfHash,
                "encrypted_content" => $encrypted,
            ];
            $this->records->addDocument($operation, $record);
            $this->records->status($request, "ready", $version);
            $notification = $this->notifications->record($request, $operation, $operation, "ready");
            $this->audit->record($actor, "transcript.document_prepared", $operation);
            if ($holdRelease !== null) {
                $this->audit->record($actor, "transcript.release_hold_overridden", $operation);
            }
            $after = $this->context($request, $layoutCode, $calculationProfile, assignments: $assignments);
            if (
                $after["request_version"] !== $version + 1 ||
                $this->records->request($request)["status"] !== "ready"
            ) {
                throw new ConcurrentModificationException(
                    "The transcript request changed during confirmation.",
                );
            }
            $after["request_version"] = $version;
            $this->check($this->revision($after), $revision);
            $this->reviews->validate(
                $reviewToken,
                "transcript.review",
                "prepare",
                $request,
                $actor,
                $operation,
                $revision,
            );
            $this->releasePolicies->assertCurrent($this->policy($context));
            $this->authorize($actor);
            $this->notifications->verify($notification);
            $saved = $this->records->document($operation);
            if (
                $saved === null || ($this->records->latest($request)['id'] ?? null) !== $operation->value
                || !array_all($record, static fn(mixed $value, string $key): bool =>
                    $key === 'prepared_version' ? $value === (int) $saved[$key] : $value === ($saved[$key] ?? null))
            ) {
                throw new ConcurrentModificationException(trans('The prepared transcript changed. Review it again.'));
            }
            return $this->describe($saved);
        });
    }

    /** @return array<string, mixed> */
    public function current(EntityId $request): array
    {
        $actor = $this->authorize();
        $record = $this->records->request($request);
        $this->fees->verifyTranscript($record);
        $latest = $this->records->latest($request);
        $this->authorize($actor);
        return [
            "request_id" => $request->value,
            "status" => $record["status"],
            "version" => (int) $record["version"],
            "document" => $latest === null ? null : $this->describe($latest),
        ];
    }

    /** @return array<string, mixed> */
    public function view(EntityId $request, EntityId $document): array
    {
        $actor = $this->authorize();
        $routing = $this->routing($request);
        $verificationFailed = false;
        $read = function (bool $verify) use (
            $request,
            $document,
            $actor,
            $routing,
            &$verificationFailed,
        ): array {
            $this->lock($request, $routing);
            $this->authorize($actor);
            $row = $this->ownedDocument($request, $document);
            $payload = $this->preparedPayload($row);
            $academicCheck = "unavailable";
            $academicChanged = null;
            if ($verify) {
                try {
                    $current = $this->snapshot(
                        $routing["student"],
                        $payload["document"]["standing"]["through"] ?? null,
                        isset($payload["document"]["standing"]),
                        $payload['release_review']['policy']['standing_definitions'] ?? null,
                        continuingEducation: ($payload['document']['purpose'] ?? 'academic') === 'continuing_education',
                        standingPresentation: isset($payload['document']['standing']['presentation'])
                            ? TranscriptStandingPresentation::fromArray(
                                $payload['document']['standing']['presentation']
                            ) : null,
                        retainedCalculation: $payload['document']['calculation_policy'] ?? null,
                        assignments: TranscriptPursuitSelection::retained($payload['document']),
                    );
                } catch (ValidationException $error) {
                    $verificationFailed = true;
                    throw $error;
                }
                $academicCheck = $current["academic_verification"]["status"];
                $academicChanged = !hash_equals($payload["academic_revision"], $this->academicRevision($current));
            }
            $delivery = $this->records->documentDelivery($document);
            $deliveryPayload = $delivery === null ? null : $this->deliveryPayload($delivery);
            $result = $this->describe($row) + [
                "snapshot" => $payload["document"],
                "academic_check" => $academicCheck,
                "academic_changed" => $academicChanged,
                "is_latest" => ($this->records->latest($request)["id"] ?? null) === $document->value,
                "delivery" => $deliveryPayload["request"] ?? null,
                "preparation_release" => $payload["release_review"] === null ? null :
                    TranscriptReleasePolicy::summary($payload["release_review"]),
                "delivery_release" => ($deliveryPayload["release_review"] ?? null) === null ? null :
                    TranscriptReleasePolicy::summary($deliveryPayload["release_review"]),
                "preparation_holds" => self::holdSummary($payload["release_holds"]),
                "delivery_holds" => self::holdSummary($deliveryPayload["release_holds"] ?? null),
            ];
            $this->audit->record($actor, "transcript.document_read", $document);
            $this->authorize($actor);
            return $result;
        };
        try {
            return $this->transactions->run(static fn(): array => $read(true));
        } catch (ValidationException $error) {
            if (!$verificationFailed) {
                throw $error;
            }
            // Failed nested journal reads must fully roll back before the independent original-document
            // read. Never clear a rollback-only transaction or treat failed verification as unchanged.
            return $this->transactions->run(static fn(): array => $read(false));
        }
    }

    public function pdf(EntityId $request, EntityId $document): string
    {
        $actor = $this->authorize();
        $row = $this->ownedDocument($request, $document);
        $reader = new TranscriptArtifactReader($this->cipher);
        $bytes = $reader->pdf($row, $reader->prepared($row));
        $this->audit->record($actor, "transcript.document_downloaded", $document);
        $this->authorize($actor);
        return $bytes;
    }

    public function html(EntityId $request, EntityId $document): string
    {
        $actor = $this->authorize();
        $row = $this->ownedDocument($request, $document);
        $payload = $this->preparedPayload($row);
        $this->audit->record($actor, "transcript.document_read", $document);
        $this->authorize($actor);
        // The accessible companion is the protected original, not a new academic verification/release.
        return $payload['html'];
    }

    /** Review evidence of actual delivery; this does not send the document.
     * @return array<string,mixed> */
    public function reviewDelivery(
        EntityId $request,
        EntityId $document,
        int $version,
        DateTimeImmutable $on,
        #[\SensitiveParameter] string $evidence,
        ?TranscriptReleaseConfirmation $release = null,
        ?TranscriptHoldRelease $holdRelease = null,
    ): array {
        $actor = $this->authorize();
        $input = $this->deliveryInput($request, $document, $version, $on, $evidence, $release, $holdRelease);
        $routing = $this->routing($request);
        return $this->transactions->run(function () use (
            $request,
            $document,
            $version,
            $input,
            $routing,
            $actor,
        ): array {
            $this->lock($request, $routing);
            $this->authorize($actor);
            $context = $this->deliveryContext($request, $document, $input);
            $this->audit->record($actor, "transcript.delivery_reviewed", $document);
            $this->authorize($actor);
            $this->check(
                $this->revision($this->deliveryContext($request, $document, $input)),
                $this->revision($context),
            );
            $operation = EntityId::generate();
            return [
                "operation_id" => $operation->value,
                "delivery" => $input,
                "release_policy" => $context["release_policy"],
                "release_holds" => $context["release_holds"],
                "review_token" => $this->reviews->issue(
                    "transcript.review",
                    "deliver",
                    $request,
                    $actor,
                    $operation,
                    $this->revision($context),
                ),
            ];
        });
    }

    /** @return array<string, mixed> */
    public function deliver(
        EntityId $request,
        EntityId $document,
        EntityId $operation,
        int $version,
        DateTimeImmutable $on,
        #[\SensitiveParameter] string $evidence,
        #[\SensitiveParameter] string $reviewToken,
        ?TranscriptReleaseConfirmation $release = null,
        ?TranscriptHoldRelease $holdRelease = null,
    ): array {
        $actor = $this->authorize();
        $input = $this->deliveryInput($request, $document, $version, $on, $evidence, $release, $holdRelease);
        $routing = $this->routing($request);
        return $this->transactions->run(function () use (
            $request,
            $document,
            $operation,
            $actor,
            $input,
            $routing,
            $version,
            $reviewToken,
        ): array {
            $this->lock($request, $routing);
            $this->authorize($actor);
            $this->ownedDocument($request, $document);
            $previous = $this->records->delivery($operation);
            if ($previous !== null) {
                return $this->recordedDelivery($previous, $document, $actor, $input);
            }
            $context = $this->deliveryContext($request, $document, $input);
            $revision = $this->revision($context);
            $this->reviews->validate(
                $reviewToken,
                "transcript.review",
                "deliver",
                $request,
                $actor,
                $operation,
                $revision,
            );
            $result = [
                "request_id" => $request->value,
                "document_id" => $document->value,
                "operation_id" => $operation->value,
                "status" => "fulfilled",
                "delivered_at" => $input["delivered_at"],
            ];
            $policy = $this->policy($context);
            $this->releasePolicies->assertCurrent($policy);
            $holdRelease = TranscriptHoldRelease::from($input["hold_release"]);
            $this->holdDecision($context, $holdRelease);
            $confirmedAt = $this->now();
            $receipt = [
                "document_id" => $document->value,
                "actor_id" => $actor->value,
                "created_at" => $confirmedAt,
                "encrypted_content" => $this->cipher->seal(
                    json_encode(
                        [
                            "request" => $input,
                            "result" => $result,
                            "release_review" => $policy->evidence(
                                "delivery",
                                $actor,
                                $confirmedAt,
                                $this->confirmation($input)
                            ),
                        ] + $this->holdEvidence($context, $holdRelease, $actor, $confirmedAt),
                        JSON_THROW_ON_ERROR,
                    ),
                ),
            ];
            $this->records->addDelivery($operation, $receipt);
            $this->records->status($request, "fulfilled", $version);
            $notification = $this->notifications->record($request, $document, $operation, "fulfilled");
            $this->audit->record($actor, "transcript.delivery_recorded", $document);
            if ($holdRelease !== null) {
                $this->audit->record($actor, "transcript.release_hold_overridden", $document);
            }
            $this->check(
                $this->revision($this->deliveryContext($request, $document, $input, completed: true)),
                $revision,
            );
            $this->reviews->validate(
                $reviewToken,
                "transcript.review",
                "deliver",
                $request,
                $actor,
                $operation,
                $revision,
            );
            $this->releasePolicies->assertCurrent($policy);
            $this->authorize($actor);
            $this->notifications->verify($notification);
            $saved = $this->records->delivery($operation);
            if (
                $saved === null
                || !array_all(
                    $receipt,
                    static fn(string $value, string $key): bool => $value === ($saved[$key] ?? null)
                )
            ) {
                throw new ConcurrentModificationException(trans('The transcript delivery changed. Check it again.'));
            }
            return $result;
        });
    }

    /**
     * The result of a delivery this actor recorded under the operation, checked against the same input. It takes the
     * delivery's locks and permission and records nothing.
     *
     * @return array<string,mixed>
     */
    public function delivered(
        EntityId $request,
        EntityId $document,
        EntityId $operation,
        int $version,
        DateTimeImmutable $on,
        #[\SensitiveParameter] string $evidence,
        ?TranscriptReleaseConfirmation $release = null,
        ?TranscriptHoldRelease $holdRelease = null,
    ): array {
        $actor = $this->authorize();
        $input = $this->deliveryInput($request, $document, $version, $on, $evidence, $release, $holdRelease);
        $routing = $this->routing($request);
        return $this->transactions->run(function () use (
            $request,
            $document,
            $operation,
            $actor,
            $input,
            $routing,
        ): array {
            $this->lock($request, $routing);
            $this->authorize($actor);
            $this->ownedDocument($request, $document);
            $previous = $this->records->delivery($operation);
            if ($previous === null) {
                throw new RecordNotFoundException('Transcript delivery not found.');
            }
            return $this->recordedDelivery($previous, $document, $actor, $input);
        });
    }

    /** @return array<string,mixed> */
    private function recordedDelivery(
        #[\SensitiveParameter] array $previous,
        EntityId $document,
        EntityId $actor,
        #[\SensitiveParameter] array $input,
    ): array {
        $data = $this->deliveryPayload($previous);
        // Earlier receipts may lack newer optional fields; compare the same keys regardless of their order.
        $stored = $data["request"] + ["release_confirmation" => null, "hold_release" => null];
        $expected = $input;
        ksort($stored);
        ksort($expected);
        if (
            $previous["document_id"] !== $document->value ||
            $previous["actor_id"] !== $actor->value ||
            $stored !== $expected
        ) {
            throw new ConcurrentModificationException(
                "The delivery operation belongs to another request.",
            );
        }
        $this->authorize($actor);
        return $data["result"];
    }

    /**
     * The document this actor prepared under the operation, checked against the same preparation choices. It takes
     * the preparation's locks and permission and records nothing.
     *
     * @return array<string, mixed>
     */
    public function prepared(
        EntityId $request,
        EntityId $operation,
        string $revision,
        ?string $layoutCode = null,
        ?TranscriptReleaseConfirmation $release = null,
        ?EntityId $calculationProfile = null,
        array $assignments = [],
        ?TranscriptHoldRelease $holdRelease = null,
    ): array {
        $actor = $this->authorize();
        $assignments = TranscriptPursuitSelection::ids($assignments);
        $routing = $this->routing($request);
        return $this->transactions->run(function () use (
            $request,
            $routing,
            $actor,
            $operation,
            $revision,
            $layoutCode,
            $release,
            $calculationProfile,
            $assignments,
            $holdRelease,
        ): array {
            $this->lock($request, $routing);
            $this->authorize($actor);
            $existing = $this->records->document($operation);
            if ($existing === null) {
                throw new RecordNotFoundException('Prepared transcript not found.');
            }
            return $this->replay(
                $existing,
                $request,
                $actor,
                $revision,
                $layoutCode,
                $release,
                $calculationProfile,
                $assignments,
                $holdRelease
            );
        });
    }

    /** @return array<string,mixed> */
    public function deliveryReceipt(EntityId $request, EntityId $document, EntityId $operation): array
    {
        $actor = $this->authorize();
        $routing = $this->routing($request);
        return $this->transactions->run(function () use ($request, $document, $operation, $actor, $routing): array {
            $this->lock($request, $routing);
            $this->authorize($actor);
            $prepared = $this->ownedDocument($request, $document);
            $row = $this->records->delivery($operation);
            if ($row === null || $row['document_id'] !== $document->value || $row['actor_id'] !== $actor->value) {
                throw new RecordNotFoundException('Transcript delivery receipt not found.');
            }
            $data = $this->deliveryPayload($row);
            $current = $this->records->request($request);
            $result = $data['result'];
            $version = (int) $prepared['prepared_version'];
            $deliveredAt = $result['delivered_at'] ?? null;
            if (
                ($data['request']['request_id'] ?? null) !== $request->value ||
                ($data['request']['version'] ?? null) !== $version ||
                ($result['request_id'] ?? null) !== $request->value ||
                ($result['status'] ?? null) !== 'fulfilled' ||
                !is_string($deliveredAt) ||
                ($data['request']['delivered_at'] ?? null) !== $deliveredAt ||
                $current['status'] !== 'fulfilled' ||
                (int) $current['version'] !== $version + 1
            ) {
                throw new CorruptHistoryException();
            }
            $this->audit->record($actor, 'transcript.delivery_receipt_read', $document);
            $this->lock($request, $routing);
            $this->authorize($actor);
            if (
                $prepared !== $this->ownedDocument($request, $document)
                || $row !== $this->records->delivery($operation)
                || $current !== $this->records->request($request)
            ) {
                throw new ConcurrentModificationException(trans('The transcript delivery changed. Check it again.'));
            }
            return [
                'request_id' => $request->value,
                'document_id' => $document->value,
                'operation_id' => $operation->value,
                'status' => 'fulfilled',
                'delivered_at' => $deliveredAt,
            ];
        });
    }

    /** @return array<string,mixed> */
    private function deliveryInput(
        EntityId $request,
        EntityId $document,
        int $version,
        DateTimeImmutable $on,
        #[\SensitiveParameter] string $evidence,
        ?TranscriptReleaseConfirmation $release = null,
        ?TranscriptHoldRelease $holdRelease = null,
    ): array {
        $reason = trim($evidence);
        if (
            !mb_check_encoding($reason, "UTF-8") ||
            $reason === "" ||
            mb_strlen($reason) > 2000 ||
            preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $reason) ||
            $on > $this->clock->now() ||
            $version < 1
        ) {
            throw new ValidationException([
                [
                    "field" => "evidence",
                    "message" =>
                        "Record valid delivery evidence (up to 2,000 characters) and a timestamp no later than now.",
                ],
            ]);
        }
        return [
            "request_id" => $request->value,
            "document_id" => $document->value,
            "version" => $version,
            "delivered_at" => $on->setTimezone(new DateTimeZone("UTC"))->format(DATE_ATOM),
            "evidence" => $reason,
            "release_confirmation" => $release?->describe(),
            "hold_release" => $holdRelease?->reason,
        ];
    }

    /** @param array<string,mixed> $input
     * @return array<string,mixed> */
    private function deliveryContext(
        EntityId $request,
        EntityId $document,
        #[\SensitiveParameter] array $input,
        bool $completed = false,
    ): array {
        $row = $this->ownedDocument($request, $document);
        $current = $this->records->request($request);
        $retained = $this->preparedPayload($row);
        $snapshot = $this->snapshot(
            new EntityId($current["student_id"]),
            $retained["document"]["standing"]["through"] ?? null,
            isset($retained["document"]["standing"]),
            $retained['release_review']['policy']['standing_definitions'] ?? null,
            continuingEducation: ($retained['document']['purpose'] ?? 'academic') === 'continuing_education',
            standingPresentation: isset($retained['document']['standing']['presentation'])
                ? TranscriptStandingPresentation::fromArray($retained['document']['standing']['presentation']) : null,
            retainedCalculation: $retained['document']['calculation_policy'] ?? null,
            assignments: TranscriptPursuitSelection::retained($retained['document']),
        );
        $academic = $this->academicRevision($snapshot);
        if (
            $current["status"] !== ($completed ? "fulfilled" : "ready") ||
            (int) $current["version"] !== $input["version"] + (int) $completed ||
            ($this->records->latest($request)["id"] ?? null) !== $document->value ||
            !hash_equals($this->preparedPayload($row)["academic_revision"], $academic)
        ) {
            throw new ConcurrentModificationException(
                "Review the latest academic record and prepare an updated document before recording delivery.",
            );
        }
        $policy = $this->releasePolicies->current();
        $policy->confirm("delivery", $this->confirmation($input));
        $person = $this->admissions->student(new EntityId($current["student_id"]))->personId;
        return [
            "input" => $input,
            "release_policy" => $policy->describe(),
            "release_holds" => $this->holds->evaluate(
                new EntityId($current["student_id"]),
                $person,
                $policy->holdRules,
            ),
            "student_id" => $current["student_id"],
            "person_id" => $this->admissions->student(new EntityId($current["student_id"]))->personId->value,
            "academic_revision" => $academic,
            "pdf_hash" => $row["pdf_hash"],
            "delivery" => $current["delivery"],
            "recipient_revision" => hash("sha256", $current["encrypted_recipient"]),
        ];
    }

    /** @return array{student: EntityId, person: EntityId} */
    private function routing(EntityId $request): array
    {
        $student = new EntityId($this->records->request($request)["student_id"]);
        return [
            "student" => $student,
            "person" => $this->admissions->student($student)->personId,
        ];
    }

    /** @param array{student: EntityId, person: EntityId} $routing */
    private function lock(EntityId $request, array $routing): void
    {
        $this->records->lockStudent($routing["student"]);
        $this->records->lockPerson($routing["person"]);
        $this->records->lockRequest($request);
        $this->authorize();
        if (
            $this->records->request($request)["student_id"] !== $routing["student"]->value ||
            $this->admissions->student($routing["student"])->personId->value !== $routing["person"]->value
        ) {
            throw new ConcurrentModificationException(
                "The transcript student identity changed. Review again.",
            );
        }
    }

    private function unofficialActor(EntityId $student, bool $staff, ?EntityId $expected = null): EntityId
    {
        $actor = $staff
        ? $this->access->requirePermission('sis:student:read')
        : $this->access->authenticatedUserId();
        if ($expected !== null && $actor->value !== $expected->value) {
            throw new AccessDeniedException();
        }
        if (!$staff) {
            $person = $this->admissions->person($this->admissions->student($student)->personId);
            if ($person->ownerUserId?->value !== $actor->value) {
                throw new AccessDeniedException();
            }
        }
        return $actor;
    }

    public function unofficialChoices(
        EntityId $student,
        bool $staff,
        bool $ceu = false,
        array $assignments = [],
    ): array {
        $actor = $this->unofficialActor($student, $staff);
        $assignments = TranscriptPursuitSelection::ids($assignments);
        $budget = new HistoryReadBudget();
        $snapshot = $this->snapshot(
            $student,
            continuingEducation: $ceu,
            includeLevel: true,
            budget: $budget,
            assignments: $assignments
        );
        $presentations = new TranscriptPresentation($this->layouts);
        $items = $presentations->choices($snapshot, false);
        $default = $presentations->select($snapshot, false)->code;
        $profiles = $this->calculationSources->choices($snapshot, $budget);
        $pursuits = $ceu ? [] : $this->pursuits->choices($student, $budget);
        $this->unofficialActor($student, $staff, $actor);
        return [
            'student_id' => $student->value,
            'purpose' => $ceu ? 'continuing_education' : 'academic',
            'audience' => $staff ? 'staff' : 'owner',
            'pursuits' => $pursuits,
            'assignment_ids' => $assignments,
            'calculation_profiles' => array_map(static fn(array $profile): array =>
                array_intersect_key($profile, array_flip(['id', 'code', 'label'])), $profiles),
            'default' => $default,
            'items' => array_map(static fn(TranscriptLayout $l): array =>
                ['code' => $l->code, 'label' => $l->label, 'paper' => $l->paper], $items),
        ];
    }

    public function unofficial(
        EntityId $student,
        bool $staff,
        bool $ceu,
        ?string $code = null,
        bool $pdf = false,
        ?EntityId $calculationProfile = null,
        array $assignments = [],
    ): string {
        $actor = $this->unofficialActor($student, $staff);
        $assignments = TranscriptPursuitSelection::ids($assignments);
        $snapshot = $this->snapshot(
            $student,
            continuingEducation: $ceu,
            includeLevel: true,
            calculationProfile: $calculationProfile,
            assignments: $assignments
        );
        $layout = (new TranscriptPresentation($this->layouts))->select($snapshot, false, $code);
        unset($snapshot['academic_level']);
        $document = $snapshot + ['copy' => 'unofficial', 'preview' => false,
            'presentation' => $layout->describe(), 'issued_at' => $this->clock->now()->format(DATE_ATOM)];
        $html = $this->renderedHtml($document);
        $bytes = $pdf ? $this->renderer->pdf($document) : $html;
        if ($pdf && (strlen($bytes) > 10 * 1024 * 1024 || !str_starts_with($bytes, '%PDF-'))) {
            throw new ValidationException([['field' => 'document',
                'message' => 'The unofficial PDF is unavailable or exceeds its size limit.']]);
        }
        $this->audit->record($actor, 'transcript.unofficial_viewed', $student);
        $this->unofficialActor($student, $staff, $actor);
        $now = $this->snapshot(
            $student,
            continuingEducation: $ceu,
            includeLevel: true,
            calculationProfile: $calculationProfile,
            assignments: $assignments
        );
        $fresh = (new TranscriptPresentation($this->layouts))->select($now, false, $code);
        unset($now['academic_level']);
        if ($snapshot !== $now || $layout->describe() !== $fresh->describe()) {
            throw new ConcurrentModificationException('The transcript changed. Open the current record again.');
        }
        $this->unofficialActor($student, $staff, $actor);
        return $bytes;
    }

    /** @return array<string, mixed> */
    private function context(
        EntityId $request,
        ?string $layoutCode = null,
        ?EntityId $calculationProfile = null,
        ?HistoryReadBudget $budget = null,
        array $assignments = [],
    ): array {
        $record = $this->records->request($request);
        $this->fees->verifyTranscript($record);
        if (!in_array($record["status"], ["pending", "ready"], true)) {
            throw new ValidationException([
                [
                    "field" => "request",
                    "message" => "Only pending or ready requests can prepare a document.",
                ],
            ]);
        }
        $snapshot = $this->snapshot(
            new EntityId($record['student_id']),
            continuingEducation: $this->layouts->get($layoutCode)->purpose === 'continuing_education',
            includeLevel: true,
            calculationProfile: $calculationProfile,
            budget: $budget,
            assignments: $assignments
        );
        $scope = ['purpose' => $snapshot['purpose'] ?? 'academic', 'academic_level' => $snapshot['academic_level']];
        unset($snapshot['academic_level']);
        $layout = (new TranscriptPresentation($this->layouts))->select($scope, true, $layoutCode);
        $policy = $this->releasePolicies->current();
        $person = $this->admissions->student(new EntityId($record["student_id"]))->personId->value;
        return [
            "request_id" => $request->value,
            "request_version" => (int) $record["version"],
            "student_id" => $record["student_id"],
            "person_id" => $person,
            "delivery" => $record["delivery"],
            "recipient_revision" => hash("sha256", $record["encrypted_recipient"]),
            'snapshot' => $snapshot,
            'layout' => $layout->describe(),
            'layout_scope' => $scope,
            'release_policy' => $policy->describe(),
            'release_holds' => $this->holds->evaluate(
                new EntityId($record['student_id']),
                new EntityId($person),
                $policy->holdRules,
                $budget,
            ),
        ];
    }

    /** @return array<string, mixed> */
    private function snapshot(
        EntityId $student,
        ?string $standingThrough = null,
        ?bool $includeStanding = null,
        ?array $standingDefinitions = null,
        bool $continuingEducation = false,
        ?TranscriptStandingPresentation $standingPresentation = null,
        bool $includeLevel = false,
        ?EntityId $calculationProfile = null,
        ?array $retainedCalculation = null,
        ?HistoryReadBudget $budget = null,
        array $assignments = [],
    ): array {
        if ($continuingEducation && $assignments !== []) {
            throw new ValidationException([['field' => 'assignment_id', 'message' =>
                \Codefy\Framework\Helpers\trans('Choose a program pursuit only for an academic transcript.')]]);
        }
        if ($continuingEducation) {
            $includeStanding = false;
        }
        $s = $this->admissions->student($student);
        $person = $this->admissions->person($s->personId);
        $rows = $this->records->creditLabels($student);
        if (count($rows) > 500) {
            throw new ValidationException([
                [
                    "field" => "credits",
                    "message" =>
                        "This academic record exceeds 500 rows and needs the institutional bulk document process. " .
                        "No partial transcript was generated.",
                ],
            ]);
        }
        try {
            $budget ??= new HistoryReadBudget();
            $identity = $this->profiles->coreReference($person, $budget);
            $programSource = new TranscriptProgramSource(
                $this->students,
                $this->primaryPrograms,
                $this->pursuits,
                $this->programDefinitions
            );
            $grouped = count($assignments) > 1;
            $programs = [];
            foreach ($assignments === [] ? [null] : $assignments as $id) {
                $programs[] = $programSource->context($s, $id === null ? null : new EntityId($id), $budget);
            }
            $program = $programs[0];
            $academicLevel = $program['academic_level'];
            foreach ($programs as $member) {
                if (($member['academic_level']['id'] ?? null) !== ($academicLevel['id'] ?? null)) {
                    $academicLevel = null;
                    break;
                }
            }
            $credentials = $continuingEducation ? [] : $this->graduation->credentials($student, $budget);
            if ($assignments !== []) {
                $credentials = array_values(array_filter($credentials, static fn(array $credential): bool =>
                    in_array($credential['pursuit_id'], $assignments, true)));
            }
            $inventory = $this->academicInputs->verify($student, $budget);
            if (count($inventory->items) !== count($rows)) {
                throw new CorruptHistoryException();
            }
            $verified = $assignments === [] ? $inventory
            : $this->pursuits->filter($inventory, $student, $assignments, $budget);
            $scope = ['purpose' => $continuingEducation ? 'continuing_education' : 'academic',
                'academic_level' => $academicLevel];
            $selection = $calculationProfile === null ? null
            : $this->calculationSources->select($calculationProfile, $scope, $budget);
            if ($retainedCalculation !== null) {
                if ($continuingEducation || $selection !== null) {
                    throw new CorruptHistoryException();
                }
                $selection = $this->calculationSources->retained($retainedCalculation, $budget);
            }
            $gpa = $continuingEducation ? null : ($selection === null
                ? $this->gpa->summarize($verified->items, $budget)
                : $this->calculations->calculate($verified, $selection['profile'], $budget));
            if ($includeStanding === null) {
                $standingPolicy = $this->releasePolicies->current();
                $includeStanding = $standingPolicy->includeStanding;
                $standingDefinitions = $standingPolicy->standingDefinitions;
                $standingPresentation = $standingPolicy->standingPresentation;
            }
            $standing = null;
            if ($includeStanding) {
                $through = $standingThrough ?? $this->clock->now()->format('Y-m-d');
                $standings = [];
                foreach ($programs as $member) {
                    $id = $member['program_verification']['assignment_id'];
                    $snapshot = $this->standing->snapshot(
                        $student,
                        new EntityId($id),
                        $through,
                        $standingDefinitions,
                        $budget
                    );
                    if ($standingPresentation !== null) {
                        $snapshot = $standingPresentation->apply($snapshot);
                    }
                    $standings[] = ['assignment_id' => $id, 'standing' => $snapshot];
                }
                $standing = $grouped ? ['through' => $through, 'pursuits' => $standings,
                    'presentation' => $standingPresentation?->describe()] : $standings[0]['standing'];
            }
        } catch (CorruptHistoryException) {
            throw new ValidationException([
                [
                    "field" => "academic_history",
                    "message" =>
                        "The current identity, program or academic record does not match its recorded history. " .
                        "Ask the records office to review it before preparing or releasing a transcript.",
                ],
            ]);
        } catch (HistoryReadLimitException) {
            throw new ValidationException([
                [
                    "field" => "academic_history",
                    "message" =>
                        "This record exceeds the bounded academic-history verification limit " .
                        "and needs a separate institutional review. No partial transcript was prepared.",
                ],
            ]);
        }
        $workById = array_column($verified->items, null, "id");
        $references = array_column($verified->references, null, "credit_id");
        if ($assignments !== []) {
            $rows = array_values(array_filter($rows, static fn(array $row): bool => isset($workById[$row['id']])));
        }
        if (count($workById) !== count($rows)) {
            throw new ValidationException([
                [
                    "field" => "academic_history",
                    "message" =>
                        "The transcript inventory changed. Review the academic record again " .
                        "before preparing a document.",
                ],
            ]);
        }
        foreach ($rows as &$row) {
            $work = $workById[$row["id"]] ?? null;
            $reference = $references[$row["id"]] ?? null;
            if ($work === null || $reference === null) {
                throw new ValidationException([
                    [
                        "field" => "academic_history",
                        "message" =>
                            "The transcript inventory changed. Review the academic record again " .
                            "before preparing a document.",
                    ],
                ]);
            }
            if (
                !$continuingEducation && ($work['basis'] ?? null) !== 'audit' &&
                empty($work['continuing_education_only']) && $work["grade"] === null &&
                ($work["grade_recorded"] ||
                    $work["status"] === "W" ||
                    $work["completed_milli"] > 0 ||
                    $work["quality_points_milli"] > 0)
            ) {
                throw new ValidationException([
                    [
                        "field" => "academic_history",
                        "message" =>
                            "A recorded grade has no verified grading definition. " .
                            "Ask the records office to review its grade history " .
                            "before preparing or releasing a transcript.",
                    ],
                ]);
            }
            // Term labels remain explicitly current-calendar fallbacks where the source retained none.
            // Academic titles, quantities, grades and dates come exclusively from verified ledger facts.
            $row = [
                "id" => $work["id"],
                "course_code" => $work["course_code"],
                "course_title" => $work["course_title"],
                "credit_type" => $work["credit_type"],
                ...$grouped ? ['pursuit_id' => $reference['owner_assignment_id']] : [],
                ...isset($work['basis']) ? ['basis' => $work['basis']] : [],
                "status" => $work["status"],
                "version" => $row["version"],
                "term_code" => $work["term_code"] ?? $row["term_code"],
                "term_label_retained" => $work["term_label_retained"],
                "term_starts_on" => $row["term_starts_on"],
                "attempted_milli" => $work["attempted_milli"],
                ...!empty($work['continuing_education_only']) ? ['continuing_education_only' => true] : [],
                ...isset($work['earned_ceus']) ? ['earned_ceus' => $work['earned_ceus']] : [],
                "completed_milli" => $work["completed_milli"],
                "grade_points_milli" => $work["quality_points_milli"],
                "grade_code" => ($work['basis'] ?? null) === 'audit'
                    ? ($work['status'] === 'W' ? 'AU/W' : 'AU')
                    : ($work["status"] === "V" ? "Voided" : $work["grade"]["code"] ?? null),
                "counts_gpa" => $work["grade"]["counts_gpa"] ?? false,
                ...$continuingEducation ? [] : ['gpa_context' => $gpa['contexts'][$work['id']] ?? null],
                ...$selection === null ? [] : ['calculation_treatment' => array_intersect_key(
                    $gpa['calculation']['records'][$work['id']] ?? [],
                    array_flip(['credit', 'gpa', 'ordering_on'])
                )],
                "academic_on" => $work["academic_on"],
                "completed_on" => $work["completed_on"],
                "history_recorded" => $work["history_recorded"],
                "earlier_history_unknown" => $reference["earlier_history_unknown"],
                "academic_version" => $reference["academic_version"],
                "registration_version" => $reference["registration_version"],
                "course_version_id" => $work["course_version_id"],
                "section_version_id" => $work["section_version_id"],
            ];
        }
        unset($row);
        if ($continuingEducation) {
            $rows = array_values(array_filter($rows, static fn (array $row): bool =>
                isset($row['earned_ceus']['earned_milli']) && in_array($row['status'], ['A', 'N', 'W'], true)));
        } else {
            $rows = array_values(array_filter($rows, static fn (array $row): bool =>
                empty($row['continuing_education_only'])));
            foreach ($rows as &$academicRow) {
                unset($academicRow['earned_ceus'], $academicRow['continuing_education_only']);
            }
            unset($academicRow);
        }
        $attempted = $earned = 0;
        foreach ($rows as $row) {
            $attempted += $row["attempted_milli"];
            $earned += $row["completed_milli"];
        }
        return [
            "issuer" => [
                "name" => $this->issuer->name,
                "address" => $this->issuer->address,
            ],
            "student" => [
                "name" => trim($person->givenName . " " . $person->familyName),
                "institutional_id" => $person->institutionalId->value,
            ],
            ...$grouped ? ['programs' => array_map(static function (array $member): array {
                unset($member['academic_level']);
                return $member;
            }, $programs), 'work_scope' => ['assignment_ids' => $assignments, 'basis' => 'recorded_ownership']]
                : ['program' => $program['program'],
                    ...$assignments === [] ? [] : ['work_scope' => $program['work_scope']],
                    'catalog' => $program['catalog']],
            "identity_verification" => $identity,
            ...$grouped ? [] : ['program_verification' => $program['program_verification']],
            ...($continuingEducation ? ['purpose' => 'continuing_education'] : []),
            "credits" => $continuingEducation ? array_map(static fn (array $row): array => array_intersect_key(
                $row,
                array_flip([
                    'id',
                    'course_code',
                    'course_title',
                    'term_code',
                    'term_label_retained',
                    'earned_ceus',
                    'academic_version',
                    'history_recorded',
                    'earlier_history_unknown',
                ])
            ), $rows) : $rows,
            "academic_verification" => [
                "status" => $verified->status->value,
                "references_digest" => $this->revision($verified->references),
            ],
            "totals" => $continuingEducation ? ['earned_ceu_milli' => array_sum(array_map(
                static fn (array $row): int => $row['earned_ceus']['earned_milli'],
                $rows
            ))] : [
                "attempted_milli" => $attempted,
                "completed_milli" => $earned,
                "gpa_milli" => $gpa['review']['value_milli'],
            ],
            ...$continuingEducation ? [] : ['gpa_review' => $gpa['review']],
            ...$selection === null ? [] : ['calculation_policy' => $selection,
                'calculation_review' => array_intersect_key(
                    $gpa['calculation'],
                    array_flip(['earned_milli', 'issues'])
                )],
        ] + ($includeLevel ? ['academic_level' => $academicLevel] : [])
        + ($standing === null ? [] : ['standing' => $standing])
        + ($credentials === [] ? [] : ['credentials' => $credentials]);
    }

    /** @return array<string, mixed> */
    private function ownedDocument(EntityId $request, EntityId $id): array
    {
        $row = $this->records->document($id);
        if ($row === null || $row["request_id"] !== $request->value) {
            throw new RecordNotFoundException("Transcript document not found.");
        }
        return $row;
    }

    /** @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function replay(
        #[\SensitiveParameter] array $row,
        EntityId $request,
        EntityId $actor,
        string $revision,
        ?string $layoutCode = null,
        ?TranscriptReleaseConfirmation $release = null,
        ?EntityId $calculationProfile = null,
        array $assignments = [],
        ?TranscriptHoldRelease $holdRelease = null,
    ): array {
        $payload = $this->preparedPayload($row);
        if (
            $row["request_id"] !== $request->value ||
            $row["actor_id"] !== $actor->value ||
            $payload["revision"] !== $revision ||
            ($layoutCode !== null && $payload['document']['presentation']['code'] !== $layoutCode) ||
            ($payload['document']['calculation_policy']['profile']['id'] ?? null) !== $calculationProfile?->value ||
            TranscriptPursuitSelection::retained($payload['document']) !== $assignments ||
            ($payload['release_holds']['released']['reason'] ?? null) !== $holdRelease?->reason
        ) {
            throw new ConcurrentModificationException(
                "The preparation operation belongs to another request.",
            );
        }
        if ($payload['release_review'] !== null) {
            $this->policy(['release_policy' => $payload['release_review']['policy']])->confirm('preparation', $release);
        } elseif ($release !== null) {
            throw new ConcurrentModificationException(
                'This earlier preparation has no retained release-check confirmation.'
            );
        }
        $this->authorize($actor);
        return $this->describe($row);
    }

    /** @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function describe(#[\SensitiveParameter] array $row): array
    {
        return [
            "id" => $row["id"],
            "request_id" => $row["request_id"],
            "created_at" => $row["created_at"],
            "prepared_version" => (int) $row["prepared_version"],
            "pdf_hash" => $row["pdf_hash"],
        ];
    }

    /** @param array<string,mixed> $document */
    private function renderedHtml(#[\SensitiveParameter] array $document): string
    {
        $html = $this->renderer->html($document);
        if (trim($html) === '' || strlen($html) > 1024 * 1024 || !mb_check_encoding($html, 'UTF-8')) {
            throw new ValidationException([['field' => 'document',
                'message' => 'The accessible transcript exceeds its size limit or is invalid.']]);
        }
        return $html;
    }

    /** @param array<string,mixed> $row
     * @return array<string,mixed> */
    private function preparedPayload(#[\SensitiveParameter] array $row): array
    {
        return new TranscriptArtifactReader($this->cipher)->prepared($row);
    }

    /** @param array<string,mixed> $context */
    private function policy(array $context): TranscriptReleasePolicy
    {
        return TranscriptReleasePolicy::fromArray($context['release_policy']);
    }

    /**
     * Staff view of retained hold evidence; the releasing account stays in the protected artifact.
     *
     * @param array<string,mixed>|null $evidence
     * @return array<string,mixed>|null
     */
    private static function holdSummary(?array $evidence): ?array
    {
        return $evidence === null ? null : [
            'evaluated_at' => $evidence['evaluated_at'],
            'holds' => $evidence['holds'],
            'release_reason' => $evidence['released']['reason'] ?? null,
        ];
    }

    /**
     * Refuse an official transcript that the institution's hold rules hold, unless staff release it with a reason.
     * A release is refused when nothing holds the transcript, so retained evidence never records an empty override.
     *
     * @param array<string,mixed> $context
     */
    private function holdDecision(array $context, ?TranscriptHoldRelease $release): void
    {
        $holds = $context['release_holds'] ?? [];
        if ($holds !== [] && $release === null) {
            throw new ValidationException([[
                'field' => 'release_holds',
                'message' => trans(
                    'This official transcript is on hold. Resolve the hold or release it with a reason.'
                ),
            ]]);
        }
        if ($holds === [] && $release !== null) {
            throw new ValidationException([[
                'field' => 'hold_release_reason',
                'message' => trans('Nothing holds this transcript now. Review it again without a release reason.'),
            ]]);
        }
    }

    /**
     * The hold rules as they applied to this decision, retained with the protected artifact. Nothing is added while
     * the institution has no hold rules, so those artifacts keep their earlier shape.
     *
     * @param array<string,mixed> $context
     * @return array{}|array{release_holds:array<string,mixed>}
     */
    private function holdEvidence(
        array $context,
        ?TranscriptHoldRelease $release,
        EntityId $actor,
        string $at,
    ): array {
        $this->holdDecision($context, $release);
        if (!$this->policy($context)->holdRules->configured()) {
            return [];
        }
        return ['release_holds' => [
            'evaluated_at' => $at,
            'holds' => $context['release_holds'] ?? [],
            'released' => $release === null ? null : ['reason' => $release->reason, 'actor_id' => $actor->value],
        ]];
    }

    /** @param array<string,mixed> $input */
    private function confirmation(array $input): ?TranscriptReleaseConfirmation
    {
        return ($input['release_confirmation'] ?? null) === null ? null :
        TranscriptReleaseConfirmation::fromArray($input['release_confirmation']);
    }

    /** @param array<string,mixed> $row
     * @return array<string,mixed> */
    private function deliveryPayload(#[\SensitiveParameter] array $row): array
    {
        return new TranscriptArtifactReader($this->cipher)->delivery($row);
    }

    /** Source-version changes alone do not change the printed standing facts at the retained cutoff. */
    private function academicRevision(#[\SensitiveParameter] array $snapshot): string
    {
        // Added comparison explanations do not by themselves claim an academic-record change.
        unset($snapshot['gpa_review']);
        foreach ($snapshot['credits'] as &$credit) {
            unset($credit['gpa_context']);
        }
        unset($credit);
        if (isset($snapshot['standing'])) {
            $snapshot['standing'] = $this->standingFacts($snapshot['standing']);
        }
        return $this->revision($snapshot);
    }

    private function standingFacts(array $standing): array
    {
        if (isset($standing['pursuits'])) {
            foreach ($standing['pursuits'] as &$member) {
                $member['standing'] = $this->standingFacts($member['standing']);
            }
            unset($member);
        } else {
            unset($standing['stream_version']);
            if (($standing['presentation']['show_dates'] ?? true) === false) {
                foreach ($standing['periods'] as &$period) {
                    unset($period['starts_on'], $period['ends_on']);
                }
                unset($period);
            }
        }
        return $standing;
    }

    /** @param array<string, mixed> $data */
    private function revision(array $data): string
    {
        return hash("sha256", json_encode($data, JSON_THROW_ON_ERROR));
    }

    private function check(string $current, string $expected): void
    {
        if (!hash_equals($current, $expected)) {
            throw new ConcurrentModificationException("The transcript preparation changed. Review it again.");
        }
    }

    private function now(): string
    {
        return $this->clock
            ->now()
            ->setTimezone(new DateTimeZone("UTC"))
            ->format(DATE_ATOM);
    }
}
