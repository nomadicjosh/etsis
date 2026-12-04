<?php

declare(strict_types=1);

require_once __DIR__ . "/HiatusFixture.php";

use Domain\Audit\Repository\AuditTrail;
use Domain\Communications\Service\MessageCipher;
use Domain\Gradebook\GradeDefinition;
use Domain\Shared\ValueObject\DateRange;
use Domain\Shared\ValueObject\EntityId;
use Domain\Transfer\Service\TransferAwardService;
use Domain\Transfer\Service\TransferService;
use Domain\Transfer\Service\TransferCourseService;
use Domain\Transfer\TransferEquivalency;
use Infrastructure\Persistence\Repository\SqlGradebookRepository;
use Infrastructure\Persistence\Repository\SqlTransferAwardRepository;
use Infrastructure\Persistence\Repository\SqlTransferCatalogRepository;
use Infrastructure\Persistence\Repository\SqlTransferRepository;
use Domain\Transfer\ValueObject\TransferRevision;
use Domain\Transfer\ValueObject\TransferAwardRequest;

final class TransferAwardFixture
{
    public EntityId $student;
    public EntityId $course;
    public EntityId $award;
    public EntityId $credit;
    public ?EntityId $courseVersion = null;
    public TransferEquivalency $equivalency;
    public SqlTransferAwardRepository $repository;
    public TransferService $opening;
    public ?TransferAwardRequest $openingRequest = null;
    private array $openingInstructions = [];


    public function __construct(
        public SisFixture $sis,
        public MessageCipher $cipher,
        ?EntityId $student = null,
        bool $legacy = false,
        ?EntityId $course = null,
        ?DateTimeImmutable $completedOn = null,
        ?EntityId $courseVersion = null,
    ) {
        $f = $sis;
        $this->student = $student ?? $f->student()->id;
        $this->course = $course ?? $f->section(20, 0)->courseId;
        $grades = new SqlGradebookRepository($f->sql);
        $cases1 = [["TR", 0, true, false], ["B", 3000, true, true], ["F", 0, false, true]];
        foreach ($cases1 as [$code, $points, $passes, $gpa]) {
            $f->legacyGrade(new GradeDefinition(EntityId::generate(), $code, $points, $passes, $gpa));
        }
        $catalog = new SqlTransferCatalogRepository($f->sql, $f->gradeCatalog());
        $transfer = new TransferService(
            new SqlTransferRepository($f->sql, $f->gradeCatalog()),
            $f->registration,
            $f->admissions,
            $f->access,
            $f->transactions,
            $f->audit,
            $catalog,
            $f->transferCredits(),
        );
        $this->opening = $transfer;
        $institution = $transfer->addInstitution("FICTIONAL.EXT", "Fictional Sending College");
        $external = $transfer->addExternalCourse($institution, "MATH.101", "Fictional algebra");
        $this->equivalency = new TransferEquivalency(
            EntityId::generate(),
            $institution,
            $external,
            $this->course,
            new DateRange(new DateTimeImmutable("2020-01-01")),
            2,
            3000,
            "TR",
        );
        $transfer->equate($this->equivalency);
        if ($legacy) {
            // Explicit older current-state fixture; no existing journal events are deleted or fabricated.
            $this->credit = EntityId::generate();
            $oldAward = EntityId::generate();
            $grade = $f->gradeCatalog()->byCode("TR", $this->student);
            $f->sql->insert("sis_academic_credits", [
                "id" => $this->credit->value,
                "student_id" => $this->student->value,
                "course_id" => $this->course->value,
                "term_id" => $f->term->value,
                "source_id" => $oldAward->value,
                "credit_type" => "transfer",
                "course_code" => "OBS.101",
                "course_title" => "Observed existing transfer",
                "attempted_milli" => 3000,
                "completed_milli" => 3000,
                "grade_points_milli" => 0,
                "grade_id" => $grade["id"],
                "status" => "A",
                "version" => 0,
            ]);
            $f->sql->insert("sis_transfer_awards", [
                "id" => $oldAward->value,
                "student_id" => $this->student->value,
                "equivalency_id" => $this->equivalency->id->value,
                "completed_on" => "2026-05-01",
                "term_id" => $f->term->value,
                "credit_id" => $this->credit->value,
            ]);
        } else {
            $this->courseVersion = $courseVersion ?? $f->publishCourse($this->course);
            $this->openingRequest = $this->request(
                $this->courseVersion,
                ($completedOn ?? new DateTimeImmutable('2026-05-01'))->format('Y-m-d')
            );
            $this->credit = $transfer->award($this->openingRequest);
        }
        $this->award = new EntityId(
            $f->sql->one("sis_academic_credits", ["id" => $this->credit->value])["source_id"],
        );
        $this->repository = new SqlTransferAwardRepository($f->sql, $f->gradeCatalog());
    }

    /** Fictional request factory keeps each original confirmation identity/revision for deliberate retry tests. */
    public function request(
        EntityId $courseVersion,
        string $completed = '2026-05-01',
        ?EntityId $term = null,
        ?EntityId $assignment = null,
        ?string $revision = null,
        int $gradeRank = 3,
        ?EntityId $operation = null,
    ): TransferAwardRequest {
        if (!isset($this->openingInstructions[$completed])) {
            $catalog = new SqlTransferCatalogRepository($this->sis->sql, $this->sis->gradeCatalog());
            $this->openingInstructions[$completed] = [
                EntityId::generate(),
                TransferRevision::of('equivalencies', $catalog->get('equivalencies', $this->equivalency->id)),
            ];
        }
        [$original, $originalRevision] = $this->openingInstructions[$completed];
        return new TransferAwardRequest(
            $operation ?? $original,
            $this->student,
            $this->equivalency->id,
            $this->equivalency->externalInstitutionId,
            $term ?? $this->sis->term,
            new DateTimeImmutable($completed),
            $gradeRank,
            $revision ?? $originalRevision,
            $courseVersion,
            $assignment,
        );
    }

    public function service(?AuditTrail $audit = null): TransferAwardService
    {
        $f = $this->sis;
        return new TransferAwardService(
            $this->repository,
            $f->registration,
            $f->access,
            $f->transactions,
            $audit ?? $f->audit,
            $this->cipher,
            $f->clock,
            $f->transferCredits(),
            new \Domain\Shared\Service\ReviewProof($this->cipher, $f->clock),
        );
    }
    public function courses(?AuditTrail $audit = null): TransferCourseService
    {
        $f = $this->sis;
        $history = new \Infrastructure\EventSourcing\SqlHistoricalEventStore(
            $f->sql,
            $f->transactions,
            $f->clock,
            new \Infrastructure\EventSourcing\ProtectedEventCodec(
                EventStoreFixture::config($f->connection->queryBuilder())
            ),
            new \Infrastructure\EventSourcing\HistoricalSchemaRegistry(),
        );
        return new \Domain\Transfer\Service\TransferCourseService(
            $f->transferCredits(),
            new \Infrastructure\Persistence\Repository\SqlTransferCreditRepository($f->sql),
            $this->repository,
            $f->registration,
            new \Domain\Catalog\Service\PublishedCourseReader($history),
            $history,
            $f->transactions,
            $f->access,
            $this->cipher,
            $f->clock,
            $audit ?? $f->audit,
            new \Infrastructure\Persistence\Repository\SqlCourseSearchRepository($f->sql),
        );
    }
    public function periods(?AuditTrail $audit = null): \Domain\Transfer\Service\TransferAcademicDetailsService
    {
        $f = $this->sis;
        return new \Domain\Transfer\Service\TransferAcademicDetailsService(
            $f->transferCredits(),
            new \Infrastructure\Persistence\Repository\SqlTransferCreditRepository($f->sql),
            $this->repository,
            $f->registration,
            new \Infrastructure\EventSourcing\SqlHistoricalEventStore(
                $f->sql,
                $f->transactions,
                $f->clock,
                new \Infrastructure\EventSourcing\ProtectedEventCodec(
                    EventStoreFixture::config($f->connection->queryBuilder())
                ),
                new \Infrastructure\EventSourcing\HistoricalSchemaRegistry(),
            ),
            $f->transactions,
            $f->access,
            $this->cipher,
            $f->clock,
            $audit ?? $f->audit,
        );
    }
}
