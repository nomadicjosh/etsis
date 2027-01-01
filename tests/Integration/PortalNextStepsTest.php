<?php

declare(strict_types=1);

namespace Tests\Integration;

use CampusFixture;
use DateTimeImmutable;
use Domain\Admissions\Service\AdmissionCaseworkService;
use Domain\Admissions\Service\AdmissionDocumentPolicy;
use Domain\Admissions\Service\AdmissionDocumentScanner;
use Domain\Admissions\Service\AdmissionDocumentService;
use Domain\Admissions\Service\AdmissionDocumentWorker;
use Domain\Person\Repository\ProfileUpdateRequestRepository;
use Domain\Person\Service\PersonProfileAccess;
use Domain\Person\Service\ProfileUpdateRequestService;
use Domain\Portal\Repository\CampusRepository;
use Domain\Portal\Service\CampusService;
use Domain\Portal\Service\PaymentNextSteps;
use Domain\Portal\Service\PaymentPlanNextSteps;
use Domain\Portal\Service\ProfileNextSteps;
use Domain\Portal\Service\RefundNextSteps;
use Domain\Portal\Service\TaxFormNextSteps;
use Domain\Portal\Service\TranscriptNextSteps;
use Domain\User\Service\OwnerEmailState;
use Infrastructure\Admissions\PrivateAdmissionDocumentStorage;
use Infrastructure\Persistence\Repository\SqlAdmissionDocumentRepository;
use Infrastructure\Persistence\Repository\SqlProfileUpdateRequestRepository;
use Tests\Support\EmailVerificationFixture;
use Domain\Advising\Service\AdvisingAppointmentService;
use Domain\Advising\Service\AdvisingCheckInNotifications;
use Domain\Advising\Service\AdvisingCheckInService;
use Domain\DegreeAudit\Service\DegreeProgressReader;
use Domain\Portal\Query\NextStepsQuery;
use Domain\Portal\Query\NextStepsQueryHandler;
use Domain\Portal\Service\AdvisingNextSteps;
use Domain\Portal\Service\AgreementNextSteps;
use Domain\Portal\Service\ApplicationNextSteps;
use Domain\Portal\Service\BalanceNextSteps;
use Domain\Portal\Service\FeeNextSteps;
use Domain\Portal\Service\HoldNextSteps;
use Domain\Portal\Service\NextStepsService;
use Domain\Portal\Service\RegistrationNextSteps;
use Domain\Portal\Service\StudentProgressService;
use Domain\Portal\Service\WaitlistNextSteps;
use Domain\Portal\ValueObject\NextSteps;
use Domain\Registration\Repository\RegistrationRepository;
use Domain\Registration\Waitlist\WaitlistPolicy;
use Domain\ServiceFee\Repository\ServiceFeeRepository;
use Domain\ServiceFee\Service\ServiceFeeService;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\HistoryReadLimitException;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\ValueObject\DateRange;
use Domain\Shared\ValueObject\EntityId;
use Domain\Student\Repository\StudentRecordRepository;
use Domain\Student\Restriction;
use EventStoreFixture;
use Infrastructure\Persistence\Repository\SqlAccessRepository;
use Infrastructure\Persistence\Repository\SqlAdvisingAppointmentRepository;
use Infrastructure\Persistence\Repository\SqlAdvisingCheckInRepository;
use Infrastructure\Persistence\Repository\SqlAdvisingUpdatesRepository;
use Infrastructure\Persistence\Repository\SqlPersonProfileRepository;
use Infrastructure\Persistence\Repository\SqlStudentRecordRepository;
use PHPUnit\Framework\TestCase;
use SisFixture;
use Tests\Support\AdmissionChangeRequestFixture;
use Tests\Support\AdvisingAppointmentsFixture;

/** The portal's read-only next steps: fictional applicants, students, sections and deadlines only. */
final class PortalNextStepsTest extends TestCase
{
    private const string PDF = "%PDF-1.4\nFictional next-steps document.\n%%EOF";
    /** @var list<string> */
    private array $roots = [];

    public static function setUpBeforeClass(): void
    {
        require_once dirname(__DIR__) . '/Support/CampusFixture.php';
        require_once dirname(__DIR__) . '/Support/AdmissionChangeRequestFixture.php';
        require_once dirname(__DIR__) . '/Support/EmailVerificationFixture.php';
    }

    protected function tearDown(): void
    {
        foreach ($this->roots as $root) {
            foreach (glob($root . '/*/*') ?: [] as $file) {
                unlink($file);
            }
            foreach (glob($root . '/*') ?: [] as $directory) {
                rmdir($directory);
            }
            if (is_dir($root)) {
                rmdir($root);
            }
        }
    }

    public function testOfficeProfileRequestsAndAnUnverifiedRequiredEmailAskForTheOwnersReply(): void
    {
        $e = new EmailVerificationFixture();
        $s = $e->sis;
        $campus = new CampusFixture($s);
        $s->access->actor = $s->user();
        $s->access->staff = true;
        $requests = $this->profileRequests($campus);
        $contact = EntityId::generate();
        $education = EntityId::generate();
        $requests->request($e->person, $contact, 'contact', 'Fictional private instructions about a phone number.');
        $requests->request($e->person, $education, 'education', 'Fictional private instructions about a school.');
        $s->access->actor = $e->owner;
        $s->access->staff = false;
        $requests->act(null, $education, false, 'respond', 0, 'Fictional reply already sent.');
        $facts = $this->facts($s);

        $result = $this->service($campus, email: $e->service())->forOwner();

        self::assertSame($facts, $this->facts($s));
        self::assertSame(
            [
                ['email_verify', NextSteps::ACTION, '/portal/verify-email/', []],
                ['profile_request', NextSteps::ACTION, '/portal/student/profile/', ['area' => 'contact']],
            ],
            array_map(
                static fn(array $item): array => [$item['code'], $item['priority'], $item['link'], $item['params']],
                $result['items'],
            ),
        );
        $json = json_encode($result, JSON_THROW_ON_ERROR);
        foreach (['Fictional private instructions', 'Fictional reply', 'proof@example.invalid'] as $text) {
            self::assertStringNotContainsString($text, $json);
        }

        $e->service()->request(0);
        $sent = $this->service($campus, email: $e->service())->forOwner();
        self::assertSame('email_verify_sent', $sent['items'][0]['code']);
        $e->required = false;
        $optional = $this->service($campus, email: $e->service())->forOwner();
        self::assertSame(['profile_request'], array_column($optional['items'], 'code'));
    }

    public function testDocumentsThatFailedTheScanAskForAReplacementUntilANewerUploadArrives(): void
    {
        $f = new AdmissionChangeRequestFixture();
        $s = $f->sis;
        $casework = $f->casework();
        $s->access->actor = $f->owner;
        $s->access->staff = false;
        $s->access->grants = [];
        $root = '/tmp/etsis-next-step-documents-' . bin2hex(random_bytes(8));
        $this->roots[] = $root;
        $storage = new PrivateAdmissionDocumentStorage($s->dropCipher, $root);
        $policy = new AdmissionDocumentPolicy(true, 365, true);
        $documents = $this->documents($s, $storage, $policy);
        $scanner = new class implements AdmissionDocumentScanner {
            public string $verdict = 'infected';
            public function scan(#[\SensitiveParameter] string $bytes): string
            {
                return $this->verdict;
            }
        };
        $worker = new AdmissionDocumentWorker(
            new SqlAdmissionDocumentRepository($s->sql),
            $s->admissions,
            $storage,
            $scanner,
            $policy,
            $s->dropCipher,
            $s->transactions,
            $s->clock,
            $this->documentHolds($s),
        );
        $documents->upload($f->application, EntityId::generate(), 'fictional-private-name.pdf', self::PDF, false);
        $worker->run();
        $campus = new CampusFixture($s);
        $facts = $this->facts($s);

        $one = $this->service($campus, $casework, documents: $documents)->forOwner();

        self::assertSame($facts, $this->facts($s));
        self::assertSame(
            [['application_document_rejected', NextSteps::ACTION, 1, '/portal/student/applications/']],
            array_map(
                static fn(array $item): array => [$item['code'], $item['priority'], $item['params']['count'] ?? null,
                    $item['link']],
                $one['items'],
            ),
        );
        self::assertSame('BSCS', $one['items'][0]['params']['program']);
        self::assertStringNotContainsString('fictional-private-name', json_encode($one, JSON_THROW_ON_ERROR));

        $s->clock->time = $s->clock->now()->modify('+1 minute');
        $documents->upload($f->application, EntityId::generate(), 'second.pdf', self::PDF, false);
        $worker->run();
        $two = $this->service($campus, $casework, documents: $documents)->forOwner();
        self::assertSame(['application_documents_rejected', 2], [$two['items'][0]['code'],
            $two['items'][0]['params']['count']]);
        $closed = $this->documents($s, $storage, new AdmissionDocumentPolicy(false, 365, true));
        $contact = $this->service($campus, $casework, documents: $closed)->forOwner();
        self::assertSame('application_documents_rejected_contact', $contact['items'][0]['code']);

        $s->clock->time = $s->clock->now()->modify('+1 minute');
        $scanner->verdict = 'clean';
        $documents->upload($f->application, EntityId::generate(), 'replacement.pdf', self::PDF, false);
        $worker->run();
        $replaced = $this->service($campus, $casework, documents: $documents)->forOwner();
        self::assertSame(['application_in_review'], array_column($replaced['items'], 'code'));
    }

    public function testTranscriptRequestsInProgressAreCountedAndPickupAsksTheStudentToContactTheRegistrar(): void
    {
        $s = new SisFixture();
        $campus = new CampusFixture($s);
        $student = $s->student();
        $other = $s->student($s->user());
        foreach (
            [
                [$student, 'pickup', 'ready'], [$student, 'electronic', 'ready'], [$student, 'electronic', 'ready'],
                [$student, 'mail', 'ready'], [$student, 'mail', 'pending'],
                [$student, 'pickup', 'pending'], [$student, 'electronic', 'pending'],
                [$student, 'pickup', 'fulfilled'], [$student, 'electronic', 'cancelled'], [$other, 'pickup', 'ready'],
            ] as [$owner, $delivery, $status]
        ) {
            $s->sql->insert('sis_transcript_requests', [
                'id' => EntityId::generate()->value,
                'student_id' => $owner->id->value,
                'owner_user_id' => $s->admissions->person($owner->personId)->ownerUserId->value,
                'delivery' => $delivery,
                'encrypted_recipient' => $s->dropCipher->seal(match ($delivery) {
                    'electronic' => 'f@example.invalid',
                    'mail' => '{"name":"F","organization":"","line1":"1 F Way","line2":"","city":"F","region":"",'
                        . '"postal_code":"","country":"F"}',
                    default => '',
                }),
                'status' => $status,
                'requested_at' => $s->clock->now()->format(DATE_ATOM),
                'version' => 0,
            ]);
        }
        $facts = $this->facts($s);

        $result = $this->service($campus)->forOwner();

        self::assertSame($facts, $this->facts($s));
        self::assertSame(
            [
                ['transcript_ready_pickup', NextSteps::ACTION, ['count' => 1]],
                ['transcript_ready_mail', NextSteps::INFO, ['count' => 1]],
                ['transcript_ready_electronic_many', NextSteps::INFO, ['count' => 2]],
                ['transcript_pending_many', NextSteps::INFO, ['count' => 3]],
            ],
            array_map(
                static fn(array $item): array => [$item['code'], $item['priority'], $item['params']],
                $result['items'],
            ),
        );
        self::assertSame('/portal/student/transcripts/', $result['items'][0]['link']);
        self::assertStringNotContainsString('example.invalid', json_encode($result, JSON_THROW_ON_ERROR));
    }

    public function testFailingProfileAndTranscriptSourcesAreEachReportedOnceAndRefusalsStopTheRead(): void
    {
        $s = new SisFixture();
        $campus = new CampusFixture($s);
        $student = $s->student();
        $s->service->register($student->id, $s->section()->id, true);
        $email = $this->createStub(OwnerEmailState::class);
        $email->method('status')->willThrowException(new \RuntimeException('Fictional unavailable status.'));
        $repository = $this->createStub(CampusRepository::class);
        $repository->method('personForUser')->willReturn($student->personId);
        $repository->method('transcriptRequests')->willThrowException(new HistoryReadLimitException());
        $failing = self::rebuilt($campus->service, 'repository', $repository);

        $result = $this->service($campus, email: $email, transcripts: $failing)->forOwner();

        self::assertSame(
            [['balance_due', 'accounts'], ['unavailable', 'transcripts'], ['unavailable', 'profile']],
            array_map(static fn(array $item): array => [$item['code'], $item['area']], $result['items']),
        );
        $denied = $this->createStub(ProfileUpdateRequestRepository::class);
        $denied->method('page')->willThrowException(new AccessDeniedException());
        $this->expectException(AccessDeniedException::class);
        $this->service($campus, requests: $denied)->forOwner();
    }

    public function testPaymentPlanInstallmentsAreDatedStepsBesideTheBalanceAndTurnOverdueAfterTheirDate(): void
    {
        require_once dirname(__DIR__) . '/Support/PaymentPlanRecoverySetup.php';
        $f = \Tests\Support\PaymentPlanRecoverySetup::prepare();
        $s = $f['s'];
        $plans = $s->paymentPlans();
        $quote = $plans->quote($f['bill'], 'default', null);
        $review = $plans->reviewPlan(
            $f['bill'],
            $quote['version'],
            'default',
            null,
            $quote['definition']['installments'],
            'Fictional reviewed arrangement.',
        );
        $plans->confirm($review['review_token']);
        $campus = new CampusFixture($s);
        $first = $plans->show($f['bill'], 'owner')['plan']['installments'][0];
        $facts = $this->facts($s);

        $result = $this->service($campus)->forOwner();

        self::assertSame($facts, $this->facts($s));
        $plan = array_values(array_filter($result['items'], static fn(array $item): bool =>
            str_starts_with($item['code'], 'payment_plan')));
        self::assertSame([[
            'area' => 'accounts', 'code' => 'payment_plan_installment', 'priority' => NextSteps::DEADLINE,
            'due' => ['on' => $first['due_on']], 'link' => '/portal/student/accounts/',
            'params' => ['amount_minor' => $first['outstanding_minor'], 'currency' => 'USD', 'term' => '2026FA'],
        ]], $plan);
        // The balance stays as the total owed; the installment is the dated step toward it.
        self::assertContains('balance_due', array_column($result['items'], 'code'));
        self::assertSame('payment_plan_installment', $result['items'][0]['code']);

        $s->clock->time = new DateTimeImmutable($first['due_on'] . 'T12:00:00-07:00')->modify('+1 day');
        $later = $this->service($campus)->forOwner()['items'];
        $overdue = array_values(array_filter($later, static fn(array $item): bool =>
            str_starts_with($item['code'], 'payment_plan')));
        self::assertSame('payment_plan_overdue', $overdue[0]['code']);
        self::assertSame(['on' => $first['due_on']], $overdue[0]['due']);
        $encoded = json_encode($result, JSON_THROW_ON_ERROR);
        self::assertStringNotContainsString('Fictional reviewed arrangement', $encoded);
    }

    public function testAPlanRequestUnderReviewIsInformationAndADeclinedOneAsksForAnotherWayToPay(): void
    {
        require_once dirname(__DIR__) . '/Support/PaymentPlanRecoverySetup.php';
        $f = \Tests\Support\PaymentPlanRecoverySetup::prepare();
        $s = $f['s'];
        $plans = $s->paymentPlans();
        $owner = $plans->show($f['bill'], 'owner');
        $operation = new EntityId($owner['request_operation_id']);
        $plans->submitRequest($f['bill'], $operation, 0, 3, '2026-08-31', 'Fictional request.');
        $campus = new CampusFixture($s);
        $codes = fn(): array => array_values(array_filter(
            array_map(
                static fn(array $item): array => [$item['code'], $item['priority'], $item['params']],
                $this->service($campus)->forOwner()['items']
            ),
            static fn(array $row): bool => str_starts_with($row[0], 'payment_plan'),
        ));

        self::assertSame([['payment_plan_pending', NextSteps::INFO, ['term' => '2026FA']]], $codes());

        $decline = $plans->reviewDecline($f['bill'], $operation, 1, 'Fictional decision note for the student.');
        $plans->confirm($decline['review_token']);
        $facts = $this->facts($s);
        $declined = $this->service($campus)->forOwner();
        self::assertSame($facts, $this->facts($s));
        self::assertSame([['payment_plan_declined', NextSteps::ACTION, ['term' => '2026FA']]], $codes());
        self::assertStringNotContainsString('Fictional decision note', json_encode($declined, JSON_THROW_ON_ERROR));
    }

    public function testAnOpenCheckoutAsksTheOwnerToFinishItWithoutPaymentDetailsUntilItExpires(): void
    {
        $campus = new CampusFixture();
        $s = $campus->sis;
        $student = $s->student();
        $s->service->register($student->id, $s->section(fee: 12345)->id);
        $account = new EntityId($campus->service->accountOverview()['accounts'][0]['id']);
        $url = $campus->checkout->checkout(EntityId::generate(), $account);
        $facts = $this->facts($s);

        $result = $this->service($campus)->forOwner();

        self::assertSame($facts, $this->facts($s));
        $payment = array_values(array_filter($result['items'], static fn(array $item): bool =>
            str_starts_with($item['code'], 'payment_')));
        $expected = [['payment_resume', NextSteps::ACTION, ['amount_minor' => 12345, 'currency' => 'USD']]];
        self::assertSame($expected, array_map(
            static fn(array $item): array => [$item['code'], $item['priority'], $item['params']],
            $payment,
        ));
        $encoded = json_encode($result, JSON_THROW_ON_ERROR);
        self::assertStringNotContainsString($url, $encoded);
        self::assertStringNotContainsString('checkout.stripe.com', $encoded);

        $s->clock->time = $s->clock->now()->modify('+2 days');
        self::assertNotContains('payment_resume', array_column($this->service($campus)->forOwner()['items'], 'code'));
    }

    public function testRefundsAwaitingADecisionAreCountedAndOtherStudentsAndDecidedRefundsAreLeftOut(): void
    {
        $campus = new CampusFixture();
        $s = $campus->sis;
        $student = $s->student();
        $other = $s->student($s->user());
        $bills = [];
        foreach ([$student, $other] as $owner) {
            $bills[] = $bill = EntityId::generate()->value;
            $s->sql->insert('sis_tuition_bills', [
                'id' => $bill, 'student_id' => $owner->id->value, 'term_id' => $s->term->value, 'currency' => 'USD',
                'pending_count' => 0, 'version' => 1, 'event_id' => EntityId::generate()->value,
                'source_hash' => str_repeat('a', 64),
            ]);
        }
        $cases = [[0, 'pending'], [0, 'pending'], [0, 'approved'], [0, 'declined'], [1, 'pending']];
        foreach ($cases as [$bill, $status]) {
            $s->sql->insert('sis_tuition_refund_cases', [
                'id' => EntityId::generate()->value, 'bill_id' => $bills[$bill], 'status' => $status,
                'source_hash' => str_repeat('b', 64),
            ]);
        }
        $facts = $this->facts($s);

        $result = $this->service($campus)->forOwner();

        self::assertSame($facts, $this->facts($s));
        self::assertSame(
            [['refund_pending_many', NextSteps::INFO, ['count' => 2]]],
            array_values(array_map(
                static fn(array $item): array => [$item['code'], $item['priority'], $item['params']],
                array_filter(
                    $result['items'],
                    static fn(array $item): bool => str_starts_with($item['code'], 'refund'),
                ),
            )),
        );
    }

    public function testATaxFormOutcomeAsksForContactOnlyWhileItIsTheNewestForItsYearAndRecent(): void
    {
        $campus = new CampusFixture();
        $s = $campus->sis;
        $student = $s->student();
        $person = $s->admissions->person($student->personId);
        $owner = $person->ownerUserId;
        $staff = $s->user();
        $repository = new \Infrastructure\Persistence\Repository\SqlTaxFormRequestRepository($s->sql, $s->dropCipher);
        $ids = array_map(static fn(): string => EntityId::generate()->value, range(1, 6));
        sort($ids);
        $record = static function (string $id, int $year, string $kind, string $status = 'open', ?string $at = null)
 use ($repository, $student, $person, $owner, $staff): void {
            $open = new \Domain\Finance\TaxFormRequest(
                new EntityId($id),
                $student->id,
                $person->id,
                $owner,
                $year,
                $kind,
                '2026-01-15T12:00:00Z'
            );
            $repository->add($open);
            if ($status !== 'open') {
                // The owner cancels their own request; the office resolves the rest.
                $repository->finish($open->finish($status === 'cancelled' ? $owner : $staff, $status, $at));
            }
        };
        $record($ids[0], 2024, 'copy', 'contact', '2026-08-01T12:00:00Z');
        $record($ids[1], 2024, 'copy', 'mailed', '2026-08-02T12:00:00Z');
        $record($ids[2], 2023, 'correction', 'reviewed', '2026-07-01T12:00:00Z');
        $record($ids[3], 2022, 'copy', 'contact', '2026-05-01T12:00:00Z');
        $record($ids[4], 2025, 'copy');
        $record($ids[5], 2021, 'copy', 'cancelled', '2026-08-03T12:00:00Z');
        $facts = $this->facts($s);

        $result = $this->service($campus)->forOwner();

        self::assertSame($facts, $this->facts($s));
        self::assertSame(
            [
                ['tax_form_contact', NextSteps::ACTION, ['year' => '2023']],
                ['tax_form_open', NextSteps::INFO, ['year' => '2025']],
            ],
            array_values(array_map(
                static fn(array $item): array => [$item['code'], $item['priority'], $item['params']],
                array_filter(
                    $result['items'],
                    static fn(array $item): bool => str_starts_with($item['code'], 'tax_form'),
                ),
            )),
        );
    }

    public function testFailingAccountSourcesShowOneUncheckedAccountsItemAndRefusalsStopTheRead(): void
    {
        $campus = new CampusFixture();
        $s = $campus->sis;
        $student = $s->student();
        $s->service->register($student->id, $s->section()->id, true);
        $refunds = $this->createStub(\Domain\Tuition\Repository\RefundRepository::class);
        $refunds->method('pendingForStudents')
            ->willThrowException(new \RuntimeException('Fictional unavailable rows.'));
        $taxForms = $this->createStub(\Domain\Finance\Repository\TaxFormRequestRepository::class);
        $taxForms->method('page')->willThrowException(new HistoryReadLimitException());

        $result = $this->service($campus, refunds: $refunds, taxForms: $taxForms)->forOwner();

        self::assertSame(
            [['balance_due', 'accounts'], ['unavailable', 'accounts']],
            array_map(static fn(array $item): array => [$item['code'], $item['area']], $result['items']),
        );
        $denied = $this->createStub(\Domain\Tuition\Repository\RefundRepository::class);
        $denied->method('pendingForStudents')->willReturn([[
            'id' => EntityId::generate()->value, 'bill_id' => EntityId::generate()->value, 'status' => 'pending',
            'student_id' => EntityId::generate()->value,
        ]]);
        $this->expectException(AccessDeniedException::class);
        $this->service($campus, refunds: $denied)->forOwner();
    }

    public function testApplicantSeesRequestedChecklistItemsAndTheirPendingQuestionInPriorityOrder(): void
    {
        $f = new AdmissionChangeRequestFixture();
        $s = $f->sis;
        $casework = $f->casework();
        $casework->save($f->application, [
            'office' => 'Admissions',
            'private_notes' => 'Fictional private staff note.',
            'items' => [
                $this->checklist('transcript', 'Previous transcript', '2026-09-01'),
                $this->checklist('essay', 'Personal statement', ''),
                $this->checklist('private', 'Private staff task', '2026-08-20', false),
                ['status' => 'received'] + $this->checklist('test', 'Placement result', ''),
            ],
        ], 0, 'me');
        $owner = $f->owner();
        $page = $owner->listing($f->application, true);
        $owner->request(
            $f->application,
            new EntityId($page['new_id']),
            'checklist',
            'Fictional question about my transcript.',
            $page['application_revision'],
        );
        $campus = new CampusFixture($s);
        $facts = $this->facts($s);
        $result = $this->service($campus, $casework)->forOwner();

        self::assertSame($facts, $this->facts($s));
        self::assertFalse($result['students']);
        self::assertSame(0, $result['more']);
        self::assertSame(
            [
                ['application_item', NextSteps::DEADLINE, ['on' => '2026-09-01'], 'Previous transcript'],
                ['application_item', NextSteps::ACTION, null, 'Personal statement'],
                ['application_request_pending', NextSteps::INFO, null, null],
            ],
            array_map(
                static fn(array $item): array => [$item['code'], $item['priority'], $item['due'],
                    $item['params']['item'] ?? null],
                $result['items'],
            ),
        );
        self::assertSame('BSCS', $result['items'][0]['params']['program']);
        self::assertSame('/portal/student/applications/', $result['items'][0]['link']);
        $json = json_encode($result, JSON_THROW_ON_ERROR);
        $hidden = ['Private staff task', 'Fictional private staff note', 'Fictional question', 'Placement result'];
        foreach ($hidden as $text) {
            self::assertStringNotContainsString($text, $json);
        }
        self::assertNoReasonKeys($result);
    }

    public function testStudentSeesHoldSeatOfferOpenWindowAndBalanceWithoutAnotherStudentsFacts(): void
    {
        $s = new SisFixture();
        $campus = new CampusFixture($s);
        $owner = $s->access->actor;
        $student = $s->student();
        $s->service->register($student->id, $s->section()->id, true);
        [$section, $other] = $this->offeredSeat($s, $student->id);
        $window = $s->registration->window($s->term);
        $pending = $s->windowPolicies()->review($s->term, $window, 0, 'Fictional policy approval.');
        $s->windowPolicies()->publish($s->term, $pending['review_token']);
        $this->hold($s, $student->personId);
        $this->hold($s, $other->personId);
        $calendar = $s->sql->rows('sis_term_calendar', ['id' => $s->term->value], 1)[0] ?? null;
        if ($calendar === null) {
            $s->sql->insert('sis_term_calendar', ['id' => $s->term->value, 'kind' => 'standard',
                'name' => 'Fictional Fall 2026', 'version' => 0]);
        } else {
            $s->sql->update('sis_term_calendar', ['name' => 'Fictional Fall 2026'], ['id' => $s->term->value]);
        }
        $s->access->actor = $owner;
        $s->access->staff = false;
        $facts = $this->facts($s);

        $result = $this->service($campus)->forOwner($student->personId);

        self::assertSame($facts, $this->facts($s));
        self::assertTrue($result['students']);
        self::assertSame($student->personId->value, $result['person_id']);
        self::assertSame($s->clock->now()->getTimezone()->getName(), $result['timezone']);
        $codes = array_map(static fn(array $item): array => [$item['code'], $item['priority']], $result['items']);
        self::assertSame([
            ['waitlist_offer', NextSteps::DEADLINE],
            ['hold_blocks_registration', NextSteps::ACTION],
            ['balance_due', NextSteps::ACTION],
            ['registration_open', NextSteps::INFO],
        ], $codes);
        $offer = $result['items'][0];
        self::assertSame(
            ['at' => $s->clock->now()->setTimezone(new \DateTimeZone('UTC'))->modify('+48 hours')
                ->format('Y-m-d\TH:i:s\Z')],
            $offer['due'],
        );
        self::assertSame($section->code, $offer['params']['section']);
        self::assertSame(['amount_minor' => 10000, 'currency' => 'USD'], $result['items'][2]['params']);
        self::assertSame(['at' => '2026-08-31T07:00:00Z'], $result['items'][3]['due']);
        self::assertSame(['term' => 'Fictional Fall 2026'], $result['items'][3]['params']);
        self::assertSame([], $result['items'][1]['params']);
        $json = json_encode($result, JSON_THROW_ON_ERROR);
        foreach (['NEXTHOLD', $other->id->value, $other->personId->value, $student->id->value] as $text) {
            self::assertStringNotContainsString($text, $json);
        }
        self::assertNoReasonKeys($result);
    }

    public function testAPersonWithNothingOutstandingGetsAnEmptyList(): void
    {
        $s = new SisFixture();
        $campus = new CampusFixture($s);
        $s->legacyPerson($s->access->actor, 'Fictional', 'Visitor');
        $facts = $this->facts($s);

        $result = $this->service($campus)->forOwner();

        self::assertSame([], $result['items']);
        self::assertSame(0, $result['more']);
        self::assertFalse($result['students']);
        self::assertSame($facts, $this->facts($s));
    }

    public function testAFailingSourceIsReportedAsUncheckedWhileTheOthersStayCurrent(): void
    {
        $s = new SisFixture();
        $campus = new CampusFixture($s);
        $student = $s->student();
        $s->service->register($student->id, $s->section()->id, true);
        $broken = $this->createStub(RegistrationRepository::class);
        $broken->method('blockingRestriction')->willThrowException(
            new \Domain\Shared\EventSourcing\CorruptHistoryException()
        );
        $facts = $this->facts($s);

        $result = $this->service($campus, holds: $broken)->forOwner();

        self::assertSame($facts, $this->facts($s));
        self::assertSame(
            [['balance_due', NextSteps::ACTION, 'accounts'], ['unavailable', NextSteps::INFO, 'holds']],
            array_map(
                static fn(array $item): array => [$item['code'], $item['priority'], $item['area']],
                $result['items'],
            ),
        );
        self::assertSame([], $result['items'][1]['params']);
    }

    public function testOwnershipRefusalsAreNeverSoftenedIntoUncheckedAreas(): void
    {
        $s = new SisFixture();
        $campus = new CampusFixture($s);
        $student = $s->student();
        $outsider = $s->student($s->user());
        $denied = $this->createStub(RegistrationRepository::class);
        $denied->method('blockingRestriction')->willThrowException(new AccessDeniedException());
        foreach (
            [fn() => $this->service($campus)->forOwner($outsider->personId),
            fn() => $this->service($campus, holds: $denied)->forOwner($student->personId)] as $read
        ) {
            try {
                $read();
                self::fail('A next-steps read crossed its owner boundary.');
            } catch (AccessDeniedException) {
                self::assertTrue(true);
            }
        }
        $s->access->actor = $s->user();
        $this->expectException(\Domain\Shared\Exception\RecordNotFoundException::class);
        $this->service($campus)->forOwner();
    }

    public function testQueryHandlerReturnsTheOwnersArrangedSteps(): void
    {
        $s = new SisFixture();
        $campus = new CampusFixture($s);
        $student = $s->student();
        $s->service->register($student->id, $s->section()->id, true);

        $result = new NextStepsQueryHandler($this->service($campus))->handle(new NextStepsQuery($student->personId));

        self::assertSame(['person_id', 'timezone', 'students', 'items', 'more'], array_keys($result));
        self::assertSame('balance_due', $result['items'][0]['code']);
    }

    public function testArrangementCapsTheListAndCountsTheRest(): void
    {
        $items = [
            NextSteps::item('accounts', 'balance_due', NextSteps::ACTION, ['amount_minor' => 1, 'currency' => 'USD']),
        ];
        for ($i = 1; $i <= 12; $i++) {
            $items[] = NextSteps::item('waitlists', 'waitlist_place', NextSteps::INFO, [
                'course' => 'FIC-' . $i, 'section' => '01', 'rank' => $i,
            ]);
        }
        $agreement = ['title' => 'B', 'term' => ''];
        $items[] = NextSteps::item('agreements', 'agreement_decide', NextSteps::DEADLINE, $agreement, [
            'on' => '2026-09-02',
        ]);
        $seat = ['course' => 'A', 'section' => '01'];
        $items[] = NextSteps::item('waitlists', 'waitlist_offer', NextSteps::DEADLINE, $seat, [
            'at' => '2026-09-02T08:00:00Z',
        ]);

        $arranged = NextSteps::arrange($items);

        self::assertCount(NextSteps::SHOWN, $arranged['items']);
        self::assertSame(5, $arranged['more']);
        self::assertSame(
            ['waitlist_offer', 'agreement_decide', 'balance_due', 'waitlist_place'],
            array_slice(array_column($arranged['items'], 'code'), 0, 4),
        );
        foreach ([['reason' => 'x'], ['Note' => 'x'], ['detail' => ['nested']]] as $params) {
            try {
                NextSteps::item('holds', 'hold_blocks_registration', NextSteps::ACTION, $params);
                self::fail('A next step accepted a detail it must not carry.');
            } catch (\InvalidArgumentException) {
                self::assertTrue(true);
            }
        }
    }

    public function testAHoldNamesItsRecordedOfficeWithoutItsCodeOrNote(): void
    {
        $s = new SisFixture();
        $campus = new CampusFixture($s);
        $owner = $s->access->actor;
        $student = $s->student();
        $s->restrictions()->create(new Restriction(
            EntityId::generate(),
            $student->personId,
            'OFFICEHOLD',
            99,
            new DateRange(new DateTimeImmutable('2026-01-01')),
            true,
        ), 'Fictional private hold note.', $s->office);
        $s->access->actor = $owner;
        $s->access->staff = false;
        $facts = $this->facts($s);

        $result = $this->service($campus)->forOwner($student->personId);

        self::assertSame($facts, $this->facts($s));
        $holds = array_values(array_filter(
            $result['items'],
            static fn(array $item): bool => $item['area'] === 'holds',
        ));
        self::assertCount(1, $holds);
        self::assertSame('hold_blocks_registration_office', $holds[0]['code']);
        self::assertSame(['office' => 'Fictional Registrar'], $holds[0]['params']);
        $json = json_encode($result, JSON_THROW_ON_ERROR);
        foreach (['OFFICEHOLD', 'Fictional private hold note.', $s->office->value] as $text) {
            self::assertStringNotContainsString($text, $json);
        }
    }

    public function testStudentSeesLotteryAdvisingAndFeeStepsWithoutPrivateDetails(): void
    {
        require_once dirname(__DIR__) . '/Support/AdvisingAppointmentsFixture.php';
        $s = new SisFixture();
        $advising = new AdvisingAppointmentsFixture($s);
        $campus = new CampusFixture($s);
        $student = $advising->student;
        $person = $s->admissions->student($student)->personId;
        $drawAt = $this->lotteryWaitlist($s, $student);
        $advising->schedule(time: $advising->time('2026-08-12T09:00', '2026-08-12T09:30'));
        $this->checkIns($s)->record(
            $student,
            $advising->pursuit,
            'staff',
            EntityId::generate(),
            '2026-08-10',
            '2026-08-20',
            'Fictional advisor next step text.',
            'Fictional private advising note.',
        );
        $fees = $s->fees();
        $fees->savePolicy('transcript', 0, 2500, 'USD', true);
        $unpaid = $fees->prepare($person, 'transcript', ['student_id' => $student->value], 'staff');
        $s->access->actor = $advising->owner;
        $s->access->staff = false;
        $facts = $this->facts($s);

        $result = $this->service($campus)->forOwner($person);

        self::assertSame($facts, $this->facts($s));
        $steps = array_map(
            static fn(array $item): array => [$item['area'], $item['code'], $item['priority'], $item['due']],
            $result['items'],
        );
        self::assertContains(['advising', 'advising_checkin', NextSteps::DEADLINE, ['on' => '2026-08-20']], $steps);
        $appointment = ['at' => '2026-08-12T16:00:00Z'];
        self::assertContains(['advising', 'advising_appointment', NextSteps::INFO, $appointment], $steps);
        self::assertContains(['waitlists', 'waitlist_lottery', NextSteps::INFO, ['at' => $drawAt]], $steps);
        self::assertContains(['fees', 'fee_transcript_unpaid', NextSteps::ACTION, null], $steps);
        self::assertNotContains('waitlist_place', array_column($result['items'], 'code'));
        $byCode = array_column($result['items'], null, 'code');
        self::assertSame('Fictional Advisor', $byCode['advising_appointment']['params']['advisor']);
        self::assertSame('/portal/student/progress/', $byCode['advising_checkin']['link']);
        $fee = $byCode['fee_transcript_unpaid']['params'];
        self::assertSame(['program', 'amount_minor', 'currency'], array_keys($fee));
        self::assertSame(2500, $fee['amount_minor']);
        self::assertSame(
            '/portal/student/transcripts/?fee=' . $unpaid['fee_id'],
            $byCode['fee_transcript_unpaid']['link'],
        );
        $json = json_encode($result, JSON_THROW_ON_ERROR);
        $hidden = ['Fictional advisor next step text.', 'Fictional private advising note.',
            'Fictional meeting instructions.', $advising->host->value, $advising->pursuit->value];
        foreach ($hidden as $text) {
            self::assertStringNotContainsString($text, $json);
        }
        self::assertNoReasonKeys($result);
    }

    public function testASettledUnsubmittedFeeAsksForTheRequestAndAnAppliedFeeIsGone(): void
    {
        $s = new SisFixture();
        $campus = new CampusFixture($s);
        $owner = $s->access->actor;
        $student = $s->student();
        $fees = $s->fees();
        $fees->savePolicy('transcript', 0, 2500, 'USD', true);
        $target = ['student_id' => $student->id->value];
        $paid = new EntityId($fees->prepare($student->personId, 'transcript', $target, 'staff')['fee_id']);
        $this->payFee($s, $paid);
        $s->access->actor = $owner;
        $s->access->staff = false;

        $ready = $this->service($campus)->forOwner($student->personId);
        $campus->service->requestTranscript($paid, $student->id, 'pickup', '');
        $used = $this->service($campus)->forOwner($student->personId);

        $fee = array_values(array_filter($ready['items'], static fn(array $item): bool => $item['area'] === 'fees'));
        self::assertSame(['fee_transcript_ready'], array_column($fee, 'code'));
        self::assertArrayNotHasKey('amount_minor', $fee[0]['params']);
        self::assertSame([], array_filter($used['items'], static fn(array $item): bool => $item['area'] === 'fees'));
    }

    public function testFailingAdvisingAndFeeSourcesAreEachReportedOnceWithoutHidingOthers(): void
    {
        $s = new SisFixture();
        $campus = new CampusFixture($s);
        $student = $s->student();
        $s->service->register($student->id, $s->section()->id, true);
        $fees = $this->createStub(ServiceFeeRepository::class);
        $fees->method('page')->willThrowException(new HistoryReadLimitException());
        $programs = $this->createStub(StudentRecordRepository::class);
        $programs->method('assignments')->willThrowException(new CorruptHistoryException());

        $failing = self::rebuilt($s->fees(), 'records', $fees);
        $result = $this->service($campus, fees: $failing, progress: new StudentProgressService(
            $campus->repository,
            $programs,
            $this->createStub(DegreeProgressReader::class),
            $s->access,
        ))->forOwner();

        self::assertSame(
            [['balance_due', 'accounts'], ['unavailable', 'fees'], ['unavailable', 'advising']],
            array_map(static fn(array $item): array => [$item['code'], $item['area']], $result['items']),
        );
        $denied = $this->createStub(ServiceFeeRepository::class);
        $denied->method('page')->willThrowException(new AccessDeniedException());
        $this->expectException(AccessDeniedException::class);
        $this->service($campus, fees: self::rebuilt($s->fees(), 'records', $denied))->forOwner();
    }

    /** The same service with one constructor dependency replaced, for a source that fails on purpose. */
    private static function rebuilt(object $service, string $name, object $replacement): object
    {
        $class = new \ReflectionClass($service);
        $arguments = [];
        foreach ($class->getConstructor()->getParameters() as $parameter) {
            $arguments[] = $parameter->getName() === $name
            ? $replacement
            : $class->getProperty($parameter->getName())->getValue($service);
        }
        return $class->newInstanceArgs($arguments);
    }

    public function testNextStepLinksStayOnTheOwnersPortalPages(): void
    {
        $outside = ['https://example.test/', '/portal/student/../admin/', '/sis/fees/', '/portal/apply/?fee=x'];
        foreach ($outside as $link) {
            try {
                NextSteps::item('fees', 'fee_transcript_ready', NextSteps::ACTION, [], null, $link);
                self::fail('A next step accepted a link outside the owner portal.');
            } catch (\InvalidArgumentException) {
                self::assertTrue(true);
            }
        }
        $link = '/portal/apply/?fee=' . EntityId::generate()->value;
        $item = NextSteps::item('fees', 'fee_application_ready', NextSteps::ACTION, [], null, $link);
        self::assertSame($link, $item['link']);
        $verify = NextSteps::item('profile', 'email_verify', NextSteps::ACTION, [], null, '/portal/verify-email/');
        self::assertSame('/portal/verify-email/', $verify['link']);
        foreach (['/portal/verify-email/x/', '/portal/verify-email/?next=/sis/'] as $outside) {
            try {
                NextSteps::item('profile', 'email_verify', NextSteps::ACTION, [], null, $outside);
                self::fail('A next step accepted a changed verification link.');
            } catch (\InvalidArgumentException) {
                self::assertTrue(true);
            }
        }
    }

    private function service(
        CampusFixture $campus,
        ?AdmissionCaseworkService $casework = null,
        ?RegistrationRepository $holds = null,
        ?ServiceFeeService $fees = null,
        ?StudentProgressService $progress = null,
        ?OwnerEmailState $email = null,
        ?ProfileUpdateRequestRepository $requests = null,
        ?CampusService $transcripts = null,
        ?AdmissionDocumentService $documents = null,
        ?\Domain\Tuition\Service\PaymentPlanService $plans = null,
        ?\Domain\Tuition\Repository\RefundRepository $refunds = null,
        ?\Domain\Finance\Repository\TaxFormRequestRepository $taxForms = null,
        ?\Domain\Portal\Repository\PaymentRepository $payments = null,
        ?\Domain\Portal\Service\AidNextSteps $aid = null,
    ): NextStepsService {
        $s = $campus->sis;
        $names = new \Domain\Portal\Service\TermNames(
            new \Infrastructure\Persistence\Repository\SqlAcademicCalendarRepository($s->sql),
        );
        return new NextStepsService(
            $campus->repository,
            $s->access,
            $s->clock,
            new ApplicationNextSteps(
                $campus->repository,
                $casework ?? self::casework($s),
                $names,
                $documents ?? $this->documents(
                    $s,
                    new PrivateAdmissionDocumentStorage($s->dropCipher, '/nonexistent/etsis-next-steps'),
                    new AdmissionDocumentPolicy(true, 365, true),
                ),
            ),
            new HoldNextSteps(
                $holds ?? $s->registration,
                $s->restrictionLedger(),
                new \Infrastructure\Persistence\Repository\SqlOfficeRepository($s->sql),
            ),
            new WaitlistNextSteps($s->waitlists()),
            new RegistrationNextSteps($campus->repository, $s->admissions, $s->windowPolicies(), $names),
            new BalanceNextSteps($campus->service),
            new AgreementNextSteps($s->agreements()),
            new FeeNextSteps($fees ?? $s->fees()),
            new AdvisingNextSteps(
                $progress ?? new StudentProgressService(
                    $campus->repository,
                    new SqlStudentRecordRepository($s->sql),
                    $this->createStub(DegreeProgressReader::class),
                    $s->access,
                ),
                $this->appointments($s),
                $this->checkIns($s),
            ),
            new TranscriptNextSteps($transcripts ?? $campus->service),
            new ProfileNextSteps(
                $requests ?? new SqlProfileUpdateRequestRepository($s->sql, $campus->cipher),
                $email ?? $this->verifiedEmail(),
            ),
            new PaymentPlanNextSteps(
                $campus->repository,
                new \Infrastructure\Persistence\Repository\SqlPaymentPlanRepository($s->sql),
                $plans ?? $s->paymentPlans(),
                $names,
            ),
            new PaymentNextSteps($campus->repository, $payments ?? $campus->payments, $campus->checkout),
            new RefundNextSteps($refunds ?? new \Infrastructure\Persistence\Repository\SqlRefundRepository($s->sql)),
            new TaxFormNextSteps(
                $taxForms ?? new \Infrastructure\Persistence\Repository\SqlTaxFormRequestRepository(
                    $s->sql,
                    $s->dropCipher,
                ),
            ),
            $aid ?? new \Domain\Portal\Service\AidNextSteps(
                new \Infrastructure\Persistence\Repository\SqlAidRepository($s->sql),
                // No offer exists in these fixtures, so the package read is never reached.
                new \ReflectionClass(\Domain\Aid\Service\AidService::class)->newInstanceWithoutConstructor(),
                new \Infrastructure\Persistence\Repository\SqlSapOutcomeRepository($s->sql),
            ),
        );
    }

    private function verifiedEmail(): OwnerEmailState
    {
        $email = $this->createStub(OwnerEmailState::class);
        $email->method('status')->willReturn(['verified' => true, 'required' => true,
            'destination_hint' => 'f…@example.invalid', 'delivery_enabled' => true, 'state' => 'verified',
            'version' => 1, 'can_request' => false]);
        return $email;
    }

    private function profileRequests(CampusFixture $c): ProfileUpdateRequestService
    {
        $s = $c->sis;
        $people = new \Infrastructure\Persistence\Repository\SqlPersonAccountRepository(
            $s->sql,
            $s->admissions,
            new \Infrastructure\Identity\RandomInstitutionalIdGenerator(),
        );
        return new ProfileUpdateRequestService(
            new SqlProfileUpdateRequestRepository($s->sql, $c->cipher),
            new PersonProfileAccess($people, $s->admissions, new SqlAccessRepository($s->sql), $s->access),
            new SqlPersonProfileRepository($s->sql),
            $s->profileLedger(),
            $s->transactions,
            $s->audit,
            $s->clock,
            $s->accountSecurityNotices(),
        );
    }

    private function documentHolds(SisFixture $s): \Domain\Admissions\Service\AdmissionDocumentHoldService
    {
        return new \Domain\Admissions\Service\AdmissionDocumentHoldService(
            new \Infrastructure\Persistence\Repository\SqlAdmissionDocumentHoldRepository($s->sql),
            $s->admissions,
            new SqlAccessRepository($s->sql),
            $s->dropCipher,
            $s->access,
            $s->transactions,
            $s->audit,
            $s->clock,
            new \Domain\Shared\Service\ReviewProof($s->dropCipher, $s->clock),
            new \Infrastructure\Persistence\SqlActorDirectory($s->sql),
        );
    }

    private function documents(
        SisFixture $s,
        PrivateAdmissionDocumentStorage $storage,
        AdmissionDocumentPolicy $policy,
    ): AdmissionDocumentService {
        $repository = new SqlAdmissionDocumentRepository($s->sql);
        return new AdmissionDocumentService(
            $repository,
            $s->admissions,
            $storage,
            $policy,
            $s->dropCipher,
            $s->access,
            $s->transactions,
            $s->audit,
            $s->clock,
            new SqlAccessRepository($s->sql),
            $s->decisionLedger(),
            $this->documentHolds($s),
            new \Domain\Admissions\Service\AdmissionRetentionService(
                new \Infrastructure\Persistence\Repository\SqlAdmissionRetentionRepository($s->sql),
                $repository,
                $s->admissions,
                new \Domain\Admissions\Service\AdmissionDocumentContent($s->dropCipher, $storage),
                $policy,
                $s->dropCipher,
                new SqlAccessRepository($s->sql),
                $s->access,
                $s->transactions,
                $s->audit,
                $s->clock,
                new \Domain\Shared\Service\ReviewProof($s->dropCipher, $s->clock),
                new \Infrastructure\Persistence\SqlActorDirectory($s->sql),
            ),
        );
    }

    private function appointments(SisFixture $s): AdvisingAppointmentService
    {
        require_once dirname(__DIR__) . '/Support/AdvisingAppointmentsFixture.php';
        $records = new SqlAdvisingAppointmentRepository(
            $s->sql,
            $s->dropCipher,
            $s->transactions,
        );
        $fixture = (new \ReflectionClass(AdvisingAppointmentsFixture::class))->newInstanceWithoutConstructor();
        $fixture->sis = $s;
        $fixture->records = $records;
        return $fixture->service();
    }

    private function checkIns(SisFixture $s): AdvisingCheckInService
    {
        return new AdvisingCheckInService(
            new SqlAdvisingCheckInRepository($s->sql, $s->dropCipher, $s->transactions),
            $s->admissions,
            new SqlStudentRecordRepository($s->sql),
            new SqlPersonProfileRepository($s->sql),
            $s->programStatusLedger(),
            $s->primaryProgramLedger(),
            $s->advisors(),
            $s->access,
            new SqlAccessRepository($s->sql),
            $s->transactions,
            $s->audit,
            $s->clock,
            new AdvisingCheckInNotifications(
                new SqlAdvisingUpdatesRepository($s->sql),
                $s->admissions,
            ),
        );
    }

    /** A full one-seat section with a ranked lottery drawn later; the student waits for the draw. */
    private function lotteryWaitlist(SisFixture $s, EntityId $student): string
    {
        $drawAt = $s->clock->now()->modify('+2 hours')->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z');
        $section = $s->section(capacity: 1);
        $s->service->register($s->student($s->user())->id, $section->id, true);
        $waitlists = $s->waitlists();
        $policy = new WaitlistPolicy(true, 50, WaitlistPolicy::TIMED_OFFER, 48, WaitlistPolicy::RANKED, [
            ['label' => 'Fictional majors', 'program_ids' => [EntityId::generate()->value]],
        ], WaitlistPolicy::WITHIN_LOTTERY, $drawAt);
        $r = $waitlists->reviewPolicy(
            $section->id,
            $policy->describe(),
            $waitlists->policy($section->id)['version'],
            'Fictional approval.',
        );
        $waitlists->confirmPolicy(
            $section->id,
            new EntityId($r['operation_id']),
            $r['policy'],
            $r['version'],
            $r['reason'],
            $r['review_token'],
        );
        $r = $s->waitlists()->review($student, $section->id, 'requested', true, null);
        $s->waitlists()->confirm(
            $student,
            $section->id,
            new EntityId($r['operation_id']),
            $r['action'],
            true,
            $r['revision'],
            $r['review_token'],
            $r['reason'],
        );
        return $drawAt;
    }

    private function payFee(SisFixture $s, EntityId $fee): void
    {
        $fees = $s->fees();
        $r = $fees->review(
            $fee,
            'payment',
            ['minor' => 2500, 'method' => 'cash', 'reference' => 'Fictional receipt'],
            'Fictional cash received.',
        );
        $fees->confirm(
            $fee,
            new EntityId($r['operation_id']),
            $r['action'],
            $r['details'],
            $r['reason'],
            $r['revision'],
            $r['review_token'],
        );
    }

    private static function casework(SisFixture $s): AdmissionCaseworkService
    {
        return new AdmissionCaseworkService(
            new \Infrastructure\Persistence\Repository\SqlAdmissionCaseworkRepository($s->sql, $s->dropCipher),
            $s->admissions,
            new \Infrastructure\Persistence\Repository\SqlPersonAccountRepository(
                $s->sql,
                $s->admissions,
                new \Infrastructure\Identity\RandomInstitutionalIdGenerator(),
            ),
            $s->access,
            new \Infrastructure\Persistence\SqlActorDirectory($s->sql),
            $s->transactions,
            $s->audit,
            $s->clock,
            new SqlAccessRepository($s->sql),
            new \Infrastructure\Persistence\Repository\SqlAdmissionUpdatesRepository($s->sql),
            $s->admissionPolicy(),
            $s->decisionLedger(),
            $s->feeClearance(),
            $s->withdrawalRepository(),
            $s->applicationRevisions(),
            new \Infrastructure\Persistence\Repository\SqlAdmissionChangeRequestRepository($s->sql, $s->dropCipher),
            new \Infrastructure\Persistence\Repository\SqlApplicationAnswerCorrectionRepository($s->sql, $s->dropCipher),
        );
    }

    private function checklist(string $key, string $label, string $due, bool $visible = true): array
    {
        return ['key' => $key, 'label' => $label, 'instructions' => 'Fictional instructions.',
            'needed' => true, 'visible' => $visible, 'status' => 'pending', 'due_on' => $due];
    }

    /** A full one-seat section offers its seat to the student after another student drops. */
    private function offeredSeat(SisFixture $s, EntityId $student): array
    {
        $section = $s->section(capacity: 1);
        $filler = $s->student($s->user());
        $s->service->register($filler->id, $section->id, true);
        $waitlists = $s->waitlists();
        $policy = new WaitlistPolicy(true, 50, WaitlistPolicy::TIMED_OFFER, 48);
        $version = $waitlists->policy($section->id)['version'];
        $r = $waitlists->reviewPolicy($section->id, $policy->describe(), $version, 'Fictional approval.');
        $waitlists->confirmPolicy(
            $section->id,
            new EntityId($r['operation_id']),
            $r['policy'],
            $r['version'],
            $r['reason'],
            $r['review_token'],
        );
        $other = $s->student($s->user());
        foreach ([$student, $other->id] as $learner) {
            $r = $s->waitlists()->review($learner, $section->id, 'requested', true, null);
            $s->waitlists()->confirm(
                $learner,
                $section->id,
                new EntityId($r['operation_id']),
                $r['action'],
                true,
                $r['revision'],
                $r['review_token'],
                $r['reason'],
            );
        }
        $drop = $s->drops->review($filler->id, $section->id);
        $s->drops->commit(
            $filler->id,
            $section->id,
            new EntityId($drop['enrollment_id']),
            $drop['version'],
            new EntityId($drop['operation_id']),
            $drop['revision'],
            $drop['effective_on'],
        );
        self::assertSame(1, $s->waitlistOffers()->sweep(10)['offered']);
        return [$section, $other];
    }

    private function hold(SisFixture $s, EntityId $person): void
    {
        new \Infrastructure\Persistence\Repository\SqlRestrictionRepository($s->sql)->add(new Restriction(
            EntityId::generate(),
            $person,
            'NEXTHOLD',
            100,
            new DateRange(new DateTimeImmutable('2026-01-01')),
            true,
        ));
    }

    /** Everything a read could disturb: the event journal, the audit trail and owner-facing projections. */
    private function facts(SisFixture $s): array
    {
        $facts = [EventStoreFixture::historyDigest($s->sql)];
        foreach (['sis_audit', 'sis_student_accounts', 'sis_admission_cases', 'sis_applications'] as $table) {
            $facts[$table] = $s->sql->rows($table);
        }
        return $facts;
    }

    private static function assertNoReasonKeys(array $value): void
    {
        foreach ($value as $key => $child) {
            self::assertNotSame('reason', $key);
            if (is_array($child)) {
                self::assertNoReasonKeys($child);
            }
        }
    }
}
