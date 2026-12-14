<?php

declare(strict_types=1);

namespace Tests\Integration;

use Codefy\Framework\Support\Password;
use Domain\Admissions\Service\ApplicationFormService;
use Domain\DegreeAudit\Service\PublishedRequirementsReader;
use Domain\DegreeAudit\Service\RecordedProgressReader;
use Domain\DegreeAudit\Service\StudentRequirementsService;
use Domain\DegreeAudit\ValueObject\CourseGroupDefinitionV2;
use Domain\DegreeAudit\ValueObject\PursuitStart;
use Domain\Finance\ValueObject\AccountId;
use Domain\Finance\ValueObject\Money;
use Domain\Finance\Enum\PaymentMethod;
use Domain\Finance\Service\AccountEntryReviewService;
use Domain\Finance\ValueObject\PaymentDetails;
use Domain\Graduation\Service\GraduationService;
use Domain\Registration\Section;
use Domain\Shared\Service\ReviewProof;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\ValidationException;
use Domain\Shared\ValueObject\EntityId;
use Domain\User\Service\PublicAccountRegistration;
use Domain\User\Service\PublicRegistrationPolicyProvider;
use Domain\User\ValueObject\PublicRegistrationPolicy;
use Infrastructure\Identity\RandomInstitutionalIdGenerator;
use Infrastructure\Persistence\Repository\SqlApplicationFormRepository;
use Infrastructure\Persistence\Repository\SqlCatalogYearRepository;
use Infrastructure\Persistence\Repository\SqlDegreeProgressRecordRepository;
use Infrastructure\Persistence\Repository\SqlGraduationRepository;
use Infrastructure\Persistence\Repository\SqlPersonAccountRepository;
use Infrastructure\Persistence\Repository\SqlPersonProfileRepository;
use Infrastructure\Persistence\Repository\SqlRequirementsRepository;
use Infrastructure\Persistence\Repository\SqlStudentRecordRepository;
use Infrastructure\Persistence\Repository\SqlStudentRequirementsRepository;
use PHPUnit\Framework\TestCase;

/** Connected student commands; reference setup is fictional, and no student transition is inserted directly. */
final class StudentLifecycleJourneyTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        require_once dirname(__DIR__) . '/Support/ReusableGroupFixture.php';
        require_once dirname(__DIR__) . '/Support/ProgramPublicationFixture.php';
        require_once dirname(__DIR__) . '/Support/DegreeProgressFixture.php';
        require_once dirname(__DIR__) . '/Support/TranscriptFixture.php';
    }

    private function journey(): array
    {
        $s = new \SisFixture();
        $s->clock->time = new \DateTimeImmutable('2027-08-10T10:00:00-07:00');
        $staff = $s->access->actor;
        $s->gradeScale([['code' => 'A', 'min_score_milli' => 0, 'max_score_milli' => 100000,
            'points_milli' => 4000, 'passes' => true, 'counts_gpa' => true]]);
        $catalog = new \ReusableGroupFixture($s);
        $term = new EntityId(
            $s->sql->rows('sis_term_calendar', ['academic_year_id' => $catalog->year->value], 1)[0]['id'],
        );
        $s->term = $term;
        $window = new \Domain\Registration\RegistrationWindow(new \Domain\Shared\ValueObject\DateRange(
            new \DateTimeImmutable('2027-08-01T00:00:00-07:00'),
            new \DateTimeImmutable('2027-08-29T23:59:00-07:00')
        ), 5);
        $windowReview = $s->windowPolicies()->review($term, $window, 0, 'Fictional published registration period.');
        $s->windowPolicies()->publish($term, $windowReview['review_token']);
        $group = CourseGroupDefinitionV2::blank('Fictional introductory requirement')->definition;
        $group['courses'] = [$catalog->groupDefinition['courses'][0]];
        $group['min_credits_milli'] = 3000;
        $group['rules'] = [['id' => EntityId::generate()->value, 'mode' => 'all', 'minimum_courses' => 1,
            'course_ids' => [$group['courses'][0]['course_id']]]];
        $row = $catalog->groups->view($catalog->group);
        $catalog->groups->save($catalog->group, $row['revision'], new CourseGroupDefinitionV2($group));
        $groupVersion = $catalog->publishGroup();
        $catalog->definition['groups'] = [['group_id' => $catalog->group->value, 'version_id' => $groupVersion->value]];
        $catalog->definition['min_credits_milli'] = 3000;
        $catalog->definition['min_resident_milli'] = 3000;
        $program = new \ProgramPublicationFixture($s);
        $componentPolicy = new \Domain\Catalog\Service\SpecializationPolicyService(
            new \Infrastructure\Persistence\Repository\SqlSpecializationPolicyRepository($s->sql),
            new \Infrastructure\Persistence\Repository\SqlProgramSpecializationRepository($s->sql),
            new \Infrastructure\Persistence\Repository\SqlCatalogRevisionRepository($s->sql),
            $s->access,
            $s->transactions,
            $s->audit,
        );
        $componentPolicy->saveInstitution(0, 2, 1);
        $componentPolicy->saveProgram($s->program, 0, 0, 2, 'multiple_components');
        $published = $program->service->review($s->program, $catalog->year, 'Fictional program approval.');
        $program->service->publish($s->program, $published['review_token']);
        $catalog->saveDegree();
        $degreeVersion = new EntityId($catalog->publishDegree()['operation_id']);

        $s->registrationService();
        $accounts = new SqlPersonAccountRepository($s->sql, $s->admissions, new RandomInstitutionalIdGenerator());
        $policy = new class implements PublicRegistrationPolicyProvider {
            public function current(): PublicRegistrationPolicy
            {
                return PublicRegistrationPolicy::from(['enabled' => true]);
            }
        };
        $signup = new PublicAccountRegistration($s->registrationService(), $accounts, $policy, $s->transactions);
        $signup->register(
            'Fictional',
            'Journey',
            'student-journey@example.invalid',
            'p_' . strtr(substr(hash('sha256', EntityId::generate()->value), 0, 18), '0123456789', 'abcdefghij'),
            Password::hash('Fictional student journey password!')
        );
        $owner = new EntityId($s->sql->one('users', ['email' => 'student-journey@example.invalid'])['user_id']);
        $person = $accounts->findByUser($owner);
        self::assertNotNull($person);
        self::assertCount(1, $s->sql->rows('sis_persons'));
        self::assertSame([], $s->sql->rows('sis_students'));
        $identity = [$s->sql->rows('users'), $s->sql->rows('sis_persons')];
        $forms = new ApplicationFormService(
            new SqlApplicationFormRepository($s->sql),
            $s->admissionsService(),
            $s->access,
            $s->transactions,
            $s->audit,
            $s->submissionService()
        );
        $form = $forms->save(
            null,
            $s->program,
            'Fictional student application',
            [['key' => 'statement', 'label' => 'Statement', 'type' => 'textarea', 'required' => true]],
            null
        );
        $forms->publish($form->id, 0);
        $s->access->actor = $owner;
        $s->access->staff = false;
        $submission = EntityId::generate();
        $application = $forms->submit(
            $submission,
            $form->id,
            $person->id,
            $term,
            ['statement' => 'Fictional private applicant statement.']
        );
        self::assertSame('submitted', $s->admissions->application($application)->status->value);
        self::assertSame([], $s->sql->rows('sis_students'));

        $s->access->actor = $staff;
        $s->access->staff = true;
        $accept = $s->decisionService()->review($application, true, 'Fictional reviewed admission.');
        $s->decisionService()->commit($application, $accept['review_token']);
        $currentPolicy = $s->admissionPolicy()->offers();
        $s->admissionPolicyService()->save('offers', true, $currentPolicy['revision']);
        $offer = $s->offerService()->review($application, ['action' => 'issue', 'title' => 'Fictional admission offer',
            'message' => 'Fictional reviewed admission terms.', 'respond_by' => '',
            'reason' => 'Fictional approved offer.'], false);
        $s->offerService()->commit($application, $offer['review_token'], false);
        $beforeResponse = $s->sql->rows('sis_history_events');
        try {
            $s->matriculationService()->review($application, 'Fictional premature matriculation.');
            self::fail('A pending required owner response was bypassed.');
        } catch (ValidationException) {
            self::assertSame([], $s->sql->rows('sis_students'));
            self::assertSame($beforeResponse, $s->sql->rows('sis_history_events'));
        }
        $s->access->actor = $owner;
        $s->access->staff = false;
        $response = $s->offerService()->review($application, ['action' => 'accept'], true);
        $s->offerService()->commit($application, $response['review_token'], true);
        $s->access->actor = $staff;
        $s->access->staff = true;
        $student = $s->matriculate($application);
        $pursuit = new EntityId(
            $s->sql->rows('sis_student_programs', ['student_id' => $student->id->value], 1)[0]['id'],
        );
        self::assertSame($person->id->value, $student->personId->value);
        self::assertCount(1, $s->sql->rows('sis_students'));
        self::assertSame($identity, [$s->sql->rows('users'), $s->sql->rows('sis_persons')]);

        $requirements = new StudentRequirementsService(
            new SqlStudentRequirementsRepository($s->sql),
            new SqlStudentRecordRepository($s->sql),
            $s->admissions,
            new SqlCatalogYearRepository($s->sql),
            new SqlRequirementsRepository($s->sql),
            new PublishedRequirementsReader($catalog->history),
            $catalog->history,
            $s->access,
            $s->transactions,
            $s->audit,
            $s->dropCipher,
            $s->clock,
            $s->programStatusLedger()
        );
        $selection = $requirements->review(
            $student->id,
            $pursuit,
            $catalog->degree,
            $degreeVersion,
            new PursuitStart('2027-08-10'),
            'Fictional assigned published requirements.'
        );
        $requirements->assign($student->id, $pursuit, $selection['review_token']);
        $section = new Section(
            EntityId::generate(),
            new EntityId($group['courses'][0]['course_id']),
            $term,
            $staff,
            'JOURNEY.101',
            20,
            true,
            true,
            new Money(10000, 'USD')
        );
        $s->registration->addSection($section);
        $binding = $catalog->catalog->bindings()->review(
            $section->id,
            new EntityId($group['courses'][0]['version_id']),
            'Fictional retained course offering.'
        );
        $catalog->catalog->bindings()->commit($section->id, $binding['review_token']);
        return ['s' => $s, 'staff' => $staff, 'owner' => $owner, 'person' => $person, 'student' => $student,
            'application' => $application, 'pursuit' => $pursuit, 'requirements' => $requirements,
            'catalog' => $catalog, 'section' => $section, 'identity' => $identity];
    }

    public function testOneProspectCanBecomeAStudentRegisterCompleteWorkAndReceiveACredential(): void
    {
        $j = $this->journey();
        $s = $j['s'];
        $s->access->actor = $j['owner'];
        $s->access->staff = false;
        $enrollment = $s->service->register($j['student']->id, $j['section']->id);
        self::assertSame(
            $enrollment->id->value,
            $s->service->register($j['student']->id, $j['section']->id)->id->value
        );
        self::assertCount(1, $s->sql->rows('sis_enrollments'));
        $locator = $s->sql->one('sis_student_accounts', ['student_id' => $j['student']->id->value]);
        self::assertSame(10000, $s->accounts->get(new AccountId($locator['id']))->balance()->minor);
        $campus = new \CampusFixture($s);
        $this->payAccount($campus, new AccountId($locator['id']));
        $s->access->actor = $j['staff'];
        $s->access->staff = true;
        $s->clock->time = new \DateTimeImmutable('2027-12-20T10:00:00-08:00');
        $grades = array_column($s->academicCredits()->choices(
            $j['student']->id,
            $j['section']->id,
            $enrollment->id
        )['items'], 'id', 'code');
        $grade = $s->academicCredits()->review(
            $j['student']->id,
            $j['section']->id,
            $enrollment->id,
            new EntityId($grades['A']),
            0
        );
        $s->academicCredits()->commit($j['student']->id, $j['section']->id, $grade['review_token']);
        $date = $s->academicDates()->review(
            $j['student']->id,
            $j['section']->id,
            $enrollment->id,
            '2027-12-15',
            1,
            'Fictional verified course completion.'
        );
        $s->academicDates()->commit($j['student']->id, $j['section']->id, $date['review_token']);
        $progress = \DegreeProgressFixture::service($s, $j['catalog']->history, $j['requirements'], $s->dropCipher);
        $graduation = new GraduationService(
            $s->graduationReader(),
            new SqlGraduationRepository($s->sql, $s->graduationReporting()),
            $j['catalog']->history,
            $progress,
            new SqlStudentRecordRepository($s->sql),
            $s->programStatusLedger(),
            $s->specializations($j['catalog']->history),
            $s->admissions,
            $s->access,
            $s->transactions,
            $s->audit,
            new ReviewProof($s->dropCipher, $s->clock),
            $s->clock,
            $s->profileLedger(),
            new SqlPersonProfileRepository($s->sql),
            new \Domain\Graduation\Service\GraduationNotifications(
                new \Infrastructure\Persistence\Repository\SqlGraduationUpdatesRepository($s->sql),
                $s->admissions,
                new SqlStudentRecordRepository($s->sql),
                $s->clock,
            ),
            new RecordedProgressReader(
                new SqlDegreeProgressRecordRepository($s->sql),
                $j['catalog']->history,
            ),
        );
        $eligibility = $graduation->review(
            $j['student']->id,
            $j['pursuit'],
            'eligibility',
            ['proposal' => ['title' => 'Fictional introductory certificate', 'awarded_on' => '2027-12-20',
                'term_id' => $s->term->value, 'honors' => ''], 'attested' => true, 'history_acknowledged' => true],
            'Fictional reviewed student completion.'
        );
        self::assertTrue($eligibility['summary']['eligible']);
        $this->confirmGraduation($graduation, $j, $eligibility);
        $award = $graduation->review($j['student']->id, $j['pursuit'], 'confer', [], 'Fictional authorized conferral.');
        $this->confirmGraduation($graduation, $j, $award);
        self::assertSame('closed', $s->sql->one('sis_student_programs', ['id' => $j['pursuit']->value])['status']);
        self::assertTrue($s->admissions->student($j['student']->id)->active);
        self::assertSame($j['identity'], [$s->sql->rows('users'), $s->sql->rows('sis_persons')]);
        self::assertCount(1, $s->sql->rows('sis_students'));
        self::assertCount(1, $s->sql->rows('sis_academic_credits'));
        self::assertStringNotContainsString(
            'Fictional private applicant statement.',
            json_encode($s->sql->rows('sis_history_events'))
        );
        $events = $s->sql->rows('sis_history_events');
        $this->confirmGraduation($graduation, $j, $award);
        self::assertSame($events, $s->sql->rows('sis_history_events'));
        $s->access->actor = $j['owner'];
        $s->access->staff = false;
        $ownerProgress = $progress->student($j['student']->id, $j['pursuit']);
        self::assertSame('review', $ownerProgress['status']);
        self::assertSame(4000, $ownerProgress['gpa']['cumulative']['milli']);
        $this->fulfillTranscript($j, $campus);
        $s->access->actor = $s->user();
        $this->expectException(AccessDeniedException::class);
        $progress->student($j['student']->id, $j['pursuit']);
    }

    public function testTheSameAdmittedStudentCanDropReaddAndRetryWithoutDuplicateCharges(): void
    {
        $j = $this->journey();
        $s = $j['s'];
        $s->access->actor = $j['owner'];
        $s->access->staff = false;
        $first = $s->service->register($j['student']->id, $j['section']->id);
        $locator = $s->sql->one('sis_student_accounts', ['student_id' => $j['student']->id->value]);
        $account = new AccountId($locator['id']);
        $review = $s->drops->review($j['student']->id, $j['section']->id);
        $drop = fn(): array => $s->drops->commit(
            $j['student']->id,
            $j['section']->id,
            new EntityId($review['enrollment_id']),
            $review['version'],
            new EntityId($review['operation_id']),
            $review['revision'],
            $review['effective_on']
        );
        $receipt = $drop();
        self::assertTrue($receipt['academic_records_removed']);
        self::assertFalse($receipt['cash_refund_issued']);
        self::assertSame(0, $s->accounts->get($account)->balance()->minor);
        self::assertSame([], $s->sql->rows('sis_academic_credits'));
        $second = $s->service->register($j['student']->id, $j['section']->id);
        self::assertNotSame($first->id->value, $second->id->value);
        self::assertSame(10000, $s->accounts->get($account)->balance()->minor);
        self::assertTrue($s->accounts->get($account)->entry($first->id)['reversed']);
        self::assertFalse($s->accounts->get($account)->entry($second->id)['reversed']);
        $events = $s->sql->rows('sis_history_events');
        self::assertSame($receipt, $drop());
        self::assertSame($events, $s->sql->rows('sis_history_events'));
        self::assertSame(
            $second->id->value,
            $s->registration->enrollment($j['student']->id, $j['section']->id)->id->value
        );
        self::assertCount(1, $s->sql->rows('sis_enrollments'));
        self::assertCount(1, $s->sql->rows('sis_academic_credits'));
        self::assertSame($j['identity'], [$s->sql->rows('users'), $s->sql->rows('sis_persons')]);
    }

    public function testPaidDropRetainsCreditUntilAnActualRefundAndOriginalRetryCannotUndoReadding(): void
    {
        $j = $this->journey();
        $s = $j['s'];
        $s->access->actor = $j['owner'];
        $s->access->staff = false;
        $first = $s->service->register($j['student']->id, $j['section']->id);
        $account = new AccountId($s->sql->one('sis_student_accounts', [
            'student_id' => $j['student']->id->value,
        ])['id']);
        $campus = new \CampusFixture($s);
        $payment = $this->payAccount($campus, $account);
        $originalPayment = $s->accounts->get($account)->entry($payment);
        $originalEvents = $s->sql->rows('sis_history_events');
        $review = $s->drops->review($j['student']->id, $j['section']->id);
        $receipt = $s->drops->commit(
            $j['student']->id,
            $j['section']->id,
            new EntityId($review['enrollment_id']),
            $review['version'],
            new EntityId($review['operation_id']),
            $review['revision'],
            $review['effective_on']
        );
        self::assertFalse($receipt['cash_refund_issued']);
        self::assertSame(-10000, $s->accounts->get($account)->balance()->minor);
        self::assertSame([], $s->sql->rows('sis_academic_credits'));
        self::assertSame($originalPayment, $s->accounts->get($account)->entry($payment));
        $refunds = new AccountEntryReviewService(
            $s->accounts,
            $s->access,
            $s->transactions,
            $s->financialCommands(),
            $s->audit,
            $s->dropCipher,
            $s->clock
        );
        try {
            $refunds->reviewRefund(
                $account,
                $payment,
                new Money(2500, 'USD'),
                $s->accounts->get($account)->playhead(),
                'Fictional completed partial refund.'
            );
            self::fail('A student recorded their own cash refund.');
        } catch (AccessDeniedException) {
            self::assertSame(-10000, $s->accounts->get($account)->balance()->minor);
        }
        $s->access->actor = $j['staff'];
        $s->access->staff = true;
        $refund = $refunds->reviewRefund(
            $account,
            $payment,
            new Money(2500, 'USD'),
            $s->accounts->get($account)->playhead(),
            'Fictional completed partial refund.',
            new PaymentDetails(PaymentMethod::Check, 'FICT-JOURNEY-REFUND')
        );
        $returned = $refunds->commitRefund($account, $payment, $refund['review_token']);
        self::assertSame(-7500, $s->accounts->get($account)->balance()->minor);
        self::assertSame($payment->value, $s->accounts->get($account)
            ->entry(new EntityId($returned['operation_id']))['refund_allocations'][0]['payment_operation_id']);
        $s->access->actor = $j['owner'];
        $s->access->staff = false;
        $second = $s->service->register($j['student']->id, $j['section']->id);
        self::assertNotSame($first->id->value, $second->id->value);
        self::assertSame(2500, $campus->service->statement($account)['balance_minor']);
        $s->access->actor = $j['staff'];
        $s->access->staff = true;
        $events = $s->sql->rows('sis_history_events');
        self::assertSame($returned, $refunds->commitRefund($account, $payment, $refund['review_token']));
        self::assertSame($events, $s->sql->rows('sis_history_events'));
        try {
            $refunds->reviewRefund(
                $account,
                $payment,
                new Money(7500, 'USD'),
                $s->accounts->get($account)->playhead(),
                'Fictional attempted refund without credit.'
            );
            self::fail('A later charge did not protect the remaining payment.');
        } catch (ValidationException) {
            self::assertSame($events, $s->sql->rows('sis_history_events'));
        }
        self::assertSame(array_replace($originalPayment, [
            'linked_refund_minor' => 2500,
            'linked_refund_count' => 1,
            'remaining_refundable_minor' => 7500,
        ]), $s->accounts->get($account)->entry($payment));
        self::assertSame($originalEvents, array_slice($s->sql->rows('sis_history_events'), 0, count($originalEvents)));
        self::assertCount(1, $s->sql->rows('sis_enrollments'));
        self::assertCount(1, $s->sql->rows('sis_academic_credits'));
        self::assertSame($j['identity'], [$s->sql->rows('users'), $s->sql->rows('sis_persons')]);
    }

    private function payAccount(\CampusFixture $campus, AccountId $account): EntityId
    {
        $s = $campus->sis;
        $id = EntityId::generate();
        $balance = $campus->service->statement($account)['balance_minor'];
        $campus->checkout->checkout($id, new EntityId($account->toNative()));
        self::assertSame($balance, $campus->service->statement($account)['balance_minor']);
        $this->confirmPayment($campus, $id);
        self::assertSame(0, $campus->service->statement($account)['balance_minor']);
        self::assertSame($balance, $s->accounts->get($account)->entry($id)['minor']);
        return $id;
    }

    private function confirmPayment(\CampusFixture $campus, EntityId $id): void
    {
        $s = $campus->sis;
        $payment = $campus->payments->find($id);
        $campus->gateway->confirmation = ['payment' => $id->value, 'session' => $payment['session_id'],
            'minor' => (int) $payment['amount_minor'], 'currency' => $payment['currency']];
        $campus->confirmation->receive('{}', 'fictional-valid-signature');
        $campus->worker()->run();
        self::assertSame('paid', $campus->payments->find($id)['status']);
        $events = $s->sql->rows('sis_history_events');
        $campus->confirmation->receive('{}', 'fictional-valid-signature');
        $campus->worker()->run();
        self::assertSame($events, $s->sql->rows('sis_history_events'));
    }

    private function fulfillTranscript(array $j, \CampusFixture $campus): void
    {
        $s = $j['s'];
        $s->access->actor = $j['staff'];
        $s->access->staff = true;
        $s->fees()->savePolicy('transcript', 0, 2500, 'USD', true);
        $s->access->actor = $j['owner'];
        $s->access->staff = false;
        $quote = $s->fees()->prepare($j['person']->id, 'transcript', [
            'student_id' => $j['student']->id->value,
        ], 'owner');
        $fee = new EntityId($quote['fee_id']);
        $request = EntityId::generate();
        try {
            $campus->service->requestTranscript($request, $j['student']->id, 'pickup', '');
            self::fail('An unpaid transcript request was accepted.');
        } catch (ValidationException) {
            self::assertSame([], $s->sql->rows('sis_transcript_requests'));
        }
        $checkout = new \Domain\ServiceFee\Service\ServiceFeeCheckout(
            $s->fees(),
            new \Infrastructure\Persistence\Repository\SqlServiceFeeRepository($s->sql, $s->financeRecoveryCopies()),
            $campus->payments,
            $campus->gateway,
            new \Domain\Portal\Service\HostedCheckout(
                $campus->payments,
                $campus->gateway,
                $campus->cipher,
                $s->transactions,
                $s->clock,
                $campus->captureLedger()
            ),
            $s->admissions,
            $s->access,
            $s->transactions,
            $s->audit,
            $s->clock,
            $s->feeLedger()
        );
        $checkout->checkout($fee);
        $payments = $s->sql->rows('sis_portal_payments', ['fee_id' => $fee->value]);
        self::assertCount(1, $payments);
        self::assertNull($payments[0]['account_id']);
        $this->confirmPayment($campus, new EntityId($payments[0]['id']));
        self::assertTrue($s->fees()->show($fee, 'owner')['cleared']);
        $campus->service->requestTranscript($request, $j['student']->id, 'pickup', '');
        $s->access->actor = $j['staff'];
        $s->access->staff = true;
        $transcripts = new \TranscriptFixture($campus);
        $service = $transcripts->service();
        $review = $service->review($request);
        $document = new EntityId($review['operation_id']);
        $prepared = $service->prepare($request, $document, $review['revision'], true, $review['review_token']);
        $payload = (new \Domain\Transcript\Service\TranscriptArtifactReader($campus->cipher))
            ->prepared($transcripts->repository->document($document));
        self::assertSame(4000, $payload['document']['totals']['gpa_milli']);
        self::assertCount(1, $payload['document']['credentials']);
        self::assertSame(
            'Fictional introductory certificate',
            $payload['document']['credentials'][0]['proposal']['title']
        );
        $pdf = $service->pdf($request, $document);
        self::assertStringStartsWith('%PDF-', $pdf);
        self::assertSame($prepared['pdf_hash'], hash('sha256', $pdf));
        self::assertSame([], $s->sql->rows('sis_transcript_deliveries'));
        $at = $s->clock->now()->modify('-1 minute');
        $delivery = $service->reviewDelivery($request, $document, 1, $at, 'Fictional verified pickup.');
        $operation = new EntityId($delivery['operation_id']);
        $delivered = $service->deliver(
            $request,
            $document,
            $operation,
            1,
            $at,
            'Fictional verified pickup.',
            $delivery['review_token']
        );
        self::assertSame('fulfilled', $transcripts->repository->request($request)['status']);
        self::assertSame($delivered, $service->deliver(
            $request,
            $document,
            $operation,
            1,
            $at,
            'Fictional verified pickup.',
            $delivery['review_token']
        ));
        $refund = $s->fees()->review($fee, 'refund', [
            'payment_id' => $payments[0]['id'],
            'minor' => 2500,
            'reference' => 'Fictional completed transcript-fee refund',
        ], 'Fictional institution-authorized completed refund.');
        $refunded = $s->fees()->confirm(
            $fee,
            new EntityId($refund['operation_id']),
            $refund['action'],
            $refund['details'],
            $refund['reason'],
            $refund['revision'],
            $refund['review_token']
        );
        self::assertSame(0, $s->fees()->show($fee, 'staff')['net_minor']);
        self::assertSame('fulfilled', $transcripts->repository->request($request)['status']);
        self::assertSame($pdf, $service->pdf($request, $document));
        $s->fees()->savePolicy('transcript', 1, 5000, 'USD', true);
        $s->access->actor = $j['owner'];
        $s->access->staff = false;
        $events = $s->sql->rows('sis_history_events');
        $campus->service->requestTranscript($request, $j['student']->id, 'pickup', '');
        self::assertSame($events, $s->sql->rows('sis_history_events'));
        self::assertCount(1, $s->sql->rows('sis_transcript_requests'));
        self::assertCount(1, $s->sql->rows('sis_students'));
        self::assertSame($j['identity'], [$s->sql->rows('users'), $s->sql->rows('sis_persons')]);
        $nextFee = $s->fees()->prepare($j['person']->id, 'transcript', [
            'student_id' => $j['student']->id->value,
        ], 'owner');
        self::assertNotSame($fee->value, $nextFee['fee_id']);
        self::assertSame(5000, $nextFee['policy']['minor']);
        self::assertFalse($nextFee['cleared']);
        try {
            $campus->service->requestTranscript(EntityId::generate(), $j['student']->id, 'pickup', '');
            self::fail('An earlier clearance paid for a second transcript.');
        } catch (ValidationException) {
            self::assertCount(1, $s->sql->rows('sis_transcript_requests'));
        }
        try {
            $service->pdf($request, $document);
            self::fail('An owner bypassed staff transcript artifact authority.');
        } catch (AccessDeniedException) {
            self::assertCount(1, $s->sql->rows('sis_transcript_deliveries'));
        }
        $s->access->actor = $j['staff'];
        $s->access->staff = true;
        self::assertSame($pdf, $service->pdf($request, $document));
        self::assertSame($prepared, $service->prepare(
            $request,
            $document,
            $review['revision'],
            true,
            $review['review_token']
        ));
        $events = $s->sql->rows('sis_history_events');
        self::assertSame($refunded, $s->fees()->confirm(
            $fee,
            new EntityId($refund['operation_id']),
            $refund['action'],
            $refund['details'],
            $refund['reason'],
            $refund['revision'],
            $refund['review_token']
        ));
        self::assertSame($events, $s->sql->rows('sis_history_events'));
        $s->access->actor = $j['owner'];
        $s->access->staff = false;
    }

    private function confirmGraduation(GraduationService $service, array $j, array $review): array
    {
        return $service->confirm(
            $j['student']->id,
            $j['pursuit'],
            new EntityId($review['operation_id']),
            $review['action'],
            $review['request'],
            $review['revision'],
            $review['reason'],
            $review['review_token']
        );
    }
}
