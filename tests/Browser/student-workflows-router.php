<?php

declare(strict_types=1);

// Dedicated loopback test entry point. Never included by the application or the view-only browser router.
$fixtureRoot = getenv('ETSIS_STUDENT_BROWSER_ROOT');
if (
    PHP_SAPI !== 'cli-server' || !is_string($fixtureRoot)
    || !is_dir($fixtureRoot) || ($_SERVER['REMOTE_ADDR'] ?? '') !== '127.0.0.1'
) {
    http_response_code(404);
    return;
}
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$root = dirname(__DIR__, 2);
if ($path === '/fixture/health/') {
    echo 'ready';
    return;
}
if (is_string($path) && str_starts_with($path, '/assets/')) {
    return false;
}
// Match the production theme-asset rewrite on PHP's development server.
if (is_string($path) && preg_match('~^/themes/([a-zA-Z0-9_-]+)/(?!public/)(.+)$~D', $path, $parts)) {
    $assetRoot = realpath($root . '/public/themes/' . $parts[1] . '/public');
    $asset = $assetRoot === false ? false : realpath($assetRoot . '/' . rawurldecode($parts[2]));
    $extension = $asset === false ? '' : strtolower(pathinfo($asset, PATHINFO_EXTENSION));
    $types = ['css' => 'text/css', 'js' => 'application/javascript', 'svg' => 'image/svg+xml',
        'ico' => 'image/x-icon', 'png' => 'image/png', 'jpg' => 'image/jpeg',
        'woff' => 'font/woff', 'woff2' => 'font/woff2'];
    if (
        $asset === false || !is_file($asset) || !str_starts_with($asset, $assetRoot . '/')
        || !isset($types[$extension])
    ) {
        http_response_code(404);
        return;
    }
    header('Content-Type: ' . $types[$extension]);
    readfile($asset);
    return;
}

require $root . '/vendor/autoload.php';
require_once $root . '/tests/Support/SisFixture.php';

use Codefy\Framework\Auth\Gate;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Communications\DefuseMessageCipher;
use Qubus\Config\Collection;
use Qubus\Expressive\Connection\Pdo\Sqlite;

try {
    if ($path === '/fixture/start/' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $session = bin2hex(random_bytes(16));
        $directory = $fixtureRoot . '/' . $session;
        mkdir($directory, 0700);
        mkdir($directory . '/config', 0700);
        mkdir($directory . '/storage/framework/cache', 0700, true);
        mkdir($directory . '/storage/app', 0700, true);
        foreach (glob($root . '/config/*.php') as $file) {
            copy($file, $directory . '/config/' . basename($file));
        }
        foreach (['bootstrap', 'database', 'resources', 'public'] as $name) {
            symlink($root . '/' . $name, $directory . '/' . $name);
        }
        foreach (
            [
            'APP_BASE_PATH' => $directory, 'APP_ENV' => 'testing',
            'DB_CONNECTION' => 'sqlite', 'DB_DSN' => 'sqlite::memory:',
            ] as $name => $value
        ) {
            $_ENV[$name] = $_SERVER[$name] = $value;
        }
        $connection = new Sqlite(['driver' => 'pdo_sqlite', 'dsn' => 'sqlite:' . $directory . '/student.sqlite']);
        $appKey = Defuse\Crypto\Key::createNewRandomKey()->saveToAsciiSafeString();
        $cipherConfig = Collection::factory([]);
        $cipherConfig->setConfigKey('app', ['crypto_key' => $appKey]);
        $sis = new SisFixture($connection, cipher: new DefuseMessageCipher($cipherConfig));
        if (($_GET['campus_news'] ?? '') === '1') {
            require_once $root . '/tests/Support/CampusFixture.php';
            $campus = new CampusFixture($sis);
            $post = $campus->content->save(
                null,
                'news',
                'fictional-student-news',
                'Fictional campus reminder',
                str_repeat('Student services. ', 20) . 'Fictional office hours have changed.',
                'campus',
                null,
            );
            $campus->publish($post, true, 0);
        }
        $academic = [];
        if (($_GET['transcript_routing'] ?? '') === '1') {
            require_once $root . '/tests/Support/StudentTranscriptRoutingJourneySetup.php';
            $academic = Tests\Support\StudentTranscriptRoutingJourneySetup::references($sis);
        }
        if (($_GET['payment_receipts'] ?? '') === '1') {
            require_once $root . '/tests/Support/StudentPaymentReceiptJourneySetup.php';
            $academic = Tests\Support\StudentPaymentReceiptJourneySetup::references($sis);
        }
        if (($_GET['payer_links'] ?? '') === '1') {
            require_once $root . '/tests/Support/StudentPayerJourneySetup.php';
            $academic = Tests\Support\StudentPayerJourneySetup::references($sis);
        }
        if (($_GET['institutional_grants'] ?? '') === '1') {
            require_once $root . '/tests/Support/StudentGrantJourneySetup.php';
            $academic = Tests\Support\StudentGrantJourneySetup::references($sis);
        }
        if (($_GET['invoice_journey'] ?? '') === '1') {
            require_once $root . '/tests/Support/StudentInvoiceJourneySetup.php';
            $academic = Tests\Support\StudentInvoiceJourneySetup::references(
                $sis,
                ($_GET['credit_fee'] ?? '') === '1',
            );
        }
        if (($_GET['invoice_refund'] ?? '') === '1') {
            require_once $root . '/tests/Support/StudentInvoiceRefundJourneySetup.php';
            $academic = Tests\Support\StudentInvoiceRefundJourneySetup::references($sis);
        }
        if (($_GET['withdrawal_finance'] ?? '') === '1') {
            require_once $root . '/tests/Support/StudentWithdrawalFinanceJourneySetup.php';
            $academic = Tests\Support\StudentWithdrawalFinanceJourneySetup::references($sis);
        }
        if (($_GET['prerequisite_exceptions'] ?? '') === '1') {
            require_once $root . '/tests/Support/StudentPrerequisiteExceptionJourneySetup.php';
            $academic = Tests\Support\StudentPrerequisiteExceptionJourneySetup::references(
                $sis,
                ($_GET['equivalent_credit'] ?? '') === '1'
            );
        }
        if (($_GET['history_checks'] ?? '') === '1') {
            require_once $root . '/tests/Support/StudentHistoryCheckJourneySetup.php';
            $academic = Tests\Support\StudentHistoryCheckJourneySetup::references($sis);
        }
        if (($_GET['graduate_approvals'] ?? '') === '1') {
            require_once $root . '/tests/Support/StudentGraduateApprovalJourneySetup.php';
            $academic = Tests\Support\StudentGraduateApprovalJourneySetup::references(
                $sis,
                ($_GET['selectable'] ?? '') === '1'
            );
        }
        if (($_GET['graduate_policy'] ?? '') === '1') {
            require_once $root . '/tests/Support/StudentGraduatePolicyJourneySetup.php';
            $academic = Tests\Support\StudentGraduatePolicyJourneySetup::references($sis);
        }
        if (($_GET['prerequisite_drafts'] ?? '') === '1') {
            require_once $root . '/tests/Support/StudentPrerequisiteDraftJourneySetup.php';
            $academic = Tests\Support\StudentPrerequisiteDraftJourneySetup::references($sis);
        }
        if (($_GET['subjects'] ?? '') === '1') {
            require_once $root . '/tests/Support/StudentSubjectJourneySetup.php';
            $academic = Tests\Support\StudentSubjectJourneySetup::references($sis);
        }
        if (($_GET['contact_time'] ?? '') === '1') {
            require_once $root . '/tests/Support/StudentContactTimeJourneySetup.php';
            $academic = Tests\Support\StudentContactTimeJourneySetup::references($sis);
        }
        if (($_GET['program_eligibility'] ?? '') === '1') {
            require_once $root . '/tests/Support/StudentSectionProgramJourneySetup.php';
            $academic = Tests\Support\StudentSectionProgramJourneySetup::references($sis);
        }
        if (($_GET['credit_drafts'] ?? '') === '1') {
            require_once $root . '/tests/Support/StudentCreditDraftJourneySetup.php';
            $academic = Tests\Support\StudentCreditDraftJourneySetup::references($sis);
        }
        if (($_GET['auditing'] ?? '') === '1') {
            require_once $root . '/tests/Support/StudentCourseAuditingJourneySetup.php';
            $academic = Tests\Support\StudentCourseAuditingJourneySetup::references($sis);
        }
        if (($_GET['ceus'] ?? '') === '1') {
            require_once $root . '/tests/Support/StudentCeuJourneySetup.php';
            $academic = Tests\Support\StudentCeuJourneySetup::references($sis);
        }
        if (($_GET['target_intake'] ?? '') === '1') {
            require_once $root . '/tests/Support/AcademicCalendarFixture.php';
            require_once $root . '/tests/Support/StudentTargetIntakeJourneySetup.php';
            $academic = Tests\Support\StudentTargetIntakeJourneySetup::references(
                $sis,
                ($_GET['deferred'] ?? '') === '1'
            );
        }
        if (
            ($_GET['academic'] ?? '') === '1' || ($_GET['graduation'] ?? '') === '1'
            || ($_GET['progress_registration'] ?? '') === '1'
            || ($_GET['timetable'] ?? '') === '1'
            || ($_GET['transfer'] ?? '') === '1'
            || ($_GET['standing'] ?? '') === '1'
            || ($_GET['final_grading'] ?? '') === '1'
            || ($_GET['degree_exceptions'] ?? '') === '1'
            || ($_GET['fees'] ?? '') === '1'
            || ($_GET['academic_sources'] ?? '') === '1'
            || ($_GET['group_graduation'] ?? '') === '1'
        ) {
            require_once $root . '/tests/Support/ReusableGroupFixture.php';
            require_once $root . '/tests/Support/ProgramPublicationFixture.php';
            require_once $root . '/tests/Support/StudentJourneyAcademicSetup.php';
            $academic = Tests\Support\StudentJourneyAcademicSetup::create(
                $sis,
                ($_GET['degree_exceptions'] ?? '') === '1',
                ($_GET['substitute_grade_floor'] ?? '') === '1' ? 3500 : null,
                receiving: ($_GET['internal_transfer'] ?? '') === '1',
                groupRules: ($_GET['group_rules'] ?? '') === '1',
            );
        }
        if (($_GET['timetable'] ?? '') === '1') {
            require_once $root . '/tests/Support/StudentJourneyStaffSetup.php';
            require_once $root . '/tests/Support/StudentTimetableJourneySetup.php';
            $academic = Tests\Support\StudentTimetableJourneySetup::create(
                $sis,
                $academic,
                ($_GET['later_meeting'] ?? '') === '1'
            );
        }
        if (($_GET['standing'] ?? '') === '1') {
            require_once $root . '/tests/Support/StudentLoadStandingJourneySetup.php';
            Tests\Support\StudentLoadStandingJourneySetup::references($sis);
        }
        if (($_GET['final_grading'] ?? '') === '1') {
            require_once $root . '/tests/Support/StudentFinalGradeJourneySetup.php';
            $sis->clock->time = new DateTimeImmutable('2027-08-20T10:00:00-07:00');
        }
        if (($_GET['degree_exceptions'] ?? '') === '1') {
            require_once $root . '/tests/Support/StudentDegreeExceptionJourneySetup.php';
            $sis->clock->time = new DateTimeImmutable('2027-08-20T10:00:00-07:00');
            if (($_GET['substitutions'] ?? '') === '1') {
                $academic = Tests\Support\StudentDegreeExceptionJourneySetup::references($sis) + $academic;
            }
        }
        if (($_GET['academic_sources'] ?? '') === '1') {
            require_once $root . '/tests/Support/StudentAcademicSourceJourneySetup.php';
            $academic = Tests\Support\StudentAcademicSourceJourneySetup::references($sis) + $academic;
        }
        $authentication = ($_GET['authentication'] ?? '') === '1';
        if ($authentication) {
            require_once $root . '/tests/Support/StudentJourneyStaffSetup.php';
            require_once $root . '/tests/Support/StudentAuthenticationJourneySetup.php';
            $person = Tests\Support\StudentAuthenticationJourneySetup::create($sis);
            $owner = $person->ownerUserId;
        } elseif (
            ($_GET['withdrawal_finance'] ?? '') === '1' || ($_GET['invoice_refund'] ?? '') === '1'
            || ($_GET['invoice_journey'] ?? '') === '1'
            || ($_GET['institutional_grants'] ?? '') === '1'
            || ($_GET['payer_links'] ?? '') === '1'
            || ($_GET['payment_receipts'] ?? '') === '1'
            || ($_GET['transcript_routing'] ?? '') === '1'
        ) {
            $person = Tests\Support\StudentWithdrawalFinanceJourneySetup::owner($sis);
            $owner = $person->ownerUserId;
        } elseif (($_GET['group_graduation'] ?? '') === '1') {
            require_once $root . '/tests/Support/StudentGroupGraduationJourneySetup.php';
            $person = Tests\Support\StudentGroupGraduationJourneySetup::owner($sis);
            $owner = $person->ownerUserId;
        } elseif (($_GET['academic_sources'] ?? '') === '1') {
            $person = Tests\Support\StudentAcademicSourceJourneySetup::owner($sis);
            $owner = $person->ownerUserId;
        } elseif (($_GET['fees'] ?? '') === '1') {
            require_once $root . '/tests/Support/StudentServiceFeeJourneySetup.php';
            $person = Tests\Support\StudentServiceFeeJourneySetup::owner($sis);
            $owner = $person->ownerUserId;
        } elseif (($_GET['prerequisite_exceptions'] ?? '') === '1') {
            $person = Tests\Support\StudentPrerequisiteExceptionJourneySetup::owner($sis);
            $owner = $person->ownerUserId;
        } elseif (($_GET['history_checks'] ?? '') === '1') {
            $person = Tests\Support\StudentHistoryCheckJourneySetup::owner($sis);
            $owner = $person->ownerUserId;
        } elseif (($_GET['graduate_approvals'] ?? '') === '1') {
            $person = Tests\Support\StudentGraduateApprovalJourneySetup::owner($sis);
            $owner = $person->ownerUserId;
        } elseif (($_GET['graduate_policy'] ?? '') === '1') {
            $person = Tests\Support\StudentGraduatePolicyJourneySetup::owner($sis);
            $owner = $person->ownerUserId;
        } elseif (($_GET['prerequisite_drafts'] ?? '') === '1') {
            $person = Tests\Support\StudentPrerequisiteDraftJourneySetup::owner($sis);
            $owner = $person->ownerUserId;
        } elseif (($_GET['subjects'] ?? '') === '1') {
            $person = Tests\Support\StudentSubjectJourneySetup::owner($sis);
            $owner = $person->ownerUserId;
        } elseif (($_GET['contact_time'] ?? '') === '1') {
            $person = Tests\Support\StudentContactTimeJourneySetup::owner($sis);
            $owner = $person->ownerUserId;
        } elseif (($_GET['program_eligibility'] ?? '') === '1') {
            $person = Tests\Support\StudentSectionProgramJourneySetup::owner($sis);
            $owner = $person->ownerUserId;
        } elseif (($_GET['credit_drafts'] ?? '') === '1') {
            $person = Tests\Support\StudentCreditDraftJourneySetup::owner($sis);
            $owner = $person->ownerUserId;
        } elseif (($_GET['auditing'] ?? '') === '1') {
            $person = Tests\Support\StudentCourseAuditingJourneySetup::owner($sis);
            $owner = $person->ownerUserId;
        } elseif (($_GET['ceus'] ?? '') === '1') {
            $person = Tests\Support\StudentCeuJourneySetup::owner($sis);
            $owner = $person->ownerUserId;
        } elseif (($_GET['degree_exceptions'] ?? '') === '1') {
            $person = Tests\Support\StudentDegreeExceptionJourneySetup::owner($sis);
            $owner = $person->ownerUserId;
        } elseif (($_GET['final_grading'] ?? '') === '1') {
            $person = Tests\Support\StudentFinalGradeJourneySetup::owner($sis);
            $owner = $person->ownerUserId;
        } elseif (($_GET['standing'] ?? '') === '1') {
            $person = Tests\Support\StudentLoadStandingJourneySetup::owner($sis);
            $owner = $person->ownerUserId;
        } elseif (($_GET['admission_evidence'] ?? '') === '1') {
            require_once $root . '/tests/Support/StudentAdmissionEvidenceJourneySetup.php';
            $person = Tests\Support\StudentAdmissionEvidenceJourneySetup::owner($sis);
            $owner = $person->ownerUserId;
        } elseif (($_GET['target_intake'] ?? '') === '1') {
            $person = Tests\Support\StudentTargetIntakeJourneySetup::owner($sis);
            $owner = $person->ownerUserId;
        } elseif (($_GET['admission_return'] ?? '') === '1') {
            require_once $root . '/tests/Support/StudentAdmissionReturnJourneySetup.php';
            $person = Tests\Support\StudentAdmissionReturnJourneySetup::owner($sis);
            $owner = $person->ownerUserId;
        } elseif (($_GET['enrollment_agreement'] ?? '') === '1') {
            require_once $root . '/tests/Support/StudentEnrollmentAgreementJourneySetup.php';
            $person = Tests\Support\StudentEnrollmentAgreementJourneySetup::owner($sis);
            $owner = $person->ownerUserId;
        } elseif (($_GET['identity'] ?? '') === '1') {
            require_once $root . '/tests/Support/StudentIdentityJourneySetup.php';
            $person = Tests\Support\StudentIdentityJourneySetup::owner($sis);
            $owner = $person->ownerUserId;
        } else {
            $owner = $sis->user();
            $person = $sis->admissionsService()->createPerson($owner, 'Fictional', 'Browser Student');
        }
        $staff = $sis->access->actor;
        $student = null;
        $applicant = ($_GET['applicant'] ?? '') === '1';
        $returningApplicant = ($_GET['returning_applicant'] ?? '') === '1';
        if ($applicant || $returningApplicant) {
            if (($_GET['earlier_programs'] ?? '') === '1') {
                for ($index = 1; $index <= 101; ++$index) {
                    $sis->sql->insert('sis_programs', [
                        'id' => str_pad((string) $index, 26, '0', STR_PAD_LEFT),
                        'code' => 'FICT.' . $index,
                        'title' => 'Fictional program ' . $index,
                    ]);
                }
            }
            $forms = new Domain\Admissions\Service\ApplicationFormService(
                new Infrastructure\Persistence\Repository\SqlApplicationFormRepository($sis->sql),
                $sis->admissionsService(),
                $sis->access,
                $sis->transactions,
                $sis->audit,
                $sis->submissionService()
            );
            $level = isset($academic['application_level']) ? new EntityId($academic['application_level']) : null;
            $form = $forms->save(null, $level === null ? $sis->program : null, 'Fictional browser application', [
                ['key' => 'statement', 'label' => 'Your study plans', 'type' => 'textarea', 'required' => true],
            ], null, $level);
            $forms->publish($form->id, 0);
            if (isset($academic['target_program']) && ($_GET['separate_target_form'] ?? '') === '1') {
                $targetForm = $forms->save(
                    null,
                    new EntityId($academic['target_program']),
                    'Fictional target application',
                    [['key' => 'portfolio', 'label' => 'Your portfolio plans', 'type' => 'textarea', 'required' => true]],
                    null
                );
                $forms->publish($targetForm->id, 0);
            }
            if (($_GET['application_paging'] ?? '') === '1') {
                $sis->access->actor = $owner;
                $earlier = EntityId::generate();
                $forms->submit(
                    $earlier,
                    $form->id,
                    $person->id,
                    $sis->term,
                    ['statement' => 'Fictional earlier study plans.'],
                );
                $sis->access->actor = $staff;
                $academic['earlier_submission'] = $earlier->value;
                for ($i = 0; $i < 50; $i++) {
                    $sis->legacyApplication($person->id, $sis->program, $sis->term);
                }
                $other = $sis->legacyPerson($sis->user(), 'Fictional', 'Unrelated applicant');
                $foreign = $sis->legacyApplication($other->id, $sis->program, $sis->term);
                $academic['other_application'] = $foreign->id->value;
            }
        }
        if ($applicant) {
            $policy = $sis->admissionPolicy()->offers();
            $sis->admissionPolicyService()->save('offers', true, $policy['revision']);
        } else {
            $application = $sis->admissionsService()->apply(
                $person->id,
                $sis->program,
                $sis->term,
                EntityId::generate()
            );
            $decision = $sis->decisionService()->review($application->id, true, 'Fictional admission approval.');
            $sis->decisionService()->commit($application->id, $decision['review_token']);
            $student = $sis->matriculate($application->id);
        }
        $registrationModes = ['waitlist', 'withdrawal', 'withdrawal-marks', 'batch', 'early-return'];
        if (in_array($_GET['registration'] ?? '', $registrationModes, true)) {
            require_once $root . '/tests/Support/StudentJourneyStaffSetup.php';
            require_once $root . '/tests/Support/StudentRegistrationJourneySetup.php';
            $academic = Tests\Support\StudentRegistrationJourneySetup::create(
                $sis,
                $_GET['registration'],
                withdrawal: ($_GET['allow_withdrawal'] ?? '') === '1',
                planWaitlist: ($_GET['plan_waitlist'] ?? '') === '1',
                selectable: ($_GET['selectable'] ?? '') === '1',
            );
            if (($_GET['later_terms'] ?? '') === '1') {
                for ($year = 2028; $year < 2129; ++$year) {
                    $sis->sql->insert('sis_terms', [
                        'id' => EntityId::generate()->value,
                        'code' => $year . 'FA',
                        'starts_on' => $year . '-08-01',
                        'ends_on' => $year . '-12-20',
                        'add_drop_ends_on' => $year . '-08-15',
                    ]);
                }
            }
            if (($_GET['registered_pages'] ?? '') === '1') {
                $academic['earlier_enrollment'] = Tests\Support\StudentRegistrationJourneySetup::pagedRegistrations(
                    $sis,
                    $student->id,
                    new EntityId($academic['section']),
                    active: ($_GET['coursework_pages'] ?? '') === '1',
                )->value;
            }
        }
        if (($_GET['grade_correction'] ?? '') === '1') {
            require_once $root . '/tests/Support/StudentJourneyStaffSetup.php';
            require_once $root . '/tests/Support/StudentGradeCorrectionJourneySetup.php';
            $academic = Tests\Support\StudentGradeCorrectionJourneySetup::create($sis, $student->id);
            if (($_GET['legacy_directory'] ?? '') === '1') {
                $dates = new Domain\Shared\ValueObject\DateRange(
                    new DateTimeImmutable('2026-08-01'),
                    new DateTimeImmutable('2026-08-09')
                );
                $legacy = new Domain\Student\Restriction(EntityId::generate(), $student->personId, 'FERPA', 0, $dates);
                new Infrastructure\Persistence\Repository\SqlRestrictionRepository($sis->sql)->add($legacy);
                $sis->restrictions()->create(
                    new Domain\Student\Restriction(EntityId::generate(), $student->personId, 'NOTICE', 0, $dates),
                    'Fictional independent decision.'
                );
            }
        }
        if (($_GET['transcript_calculation'] ?? '') === '1' || ($_GET['transcript_pursuit'] ?? '') === '1') {
            require_once $root . '/tests/Support/StudentJourneyStaffSetup.php';
            require_once $root . '/tests/Support/StudentTranscriptCalculationJourneySetup.php';
            $academic = Tests\Support\StudentTranscriptCalculationJourneySetup::create(
                $sis,
                $student->id,
                ($_GET['transcript_pursuit'] ?? '') === '1'
            );
        }
        if (($_GET['graduation'] ?? '') === '1') {
            require_once $root . '/tests/Support/StudentJourneyStaffSetup.php';
            require_once $root . '/tests/Support/StudentGraduationJourneySetup.php';
            $academic = Tests\Support\StudentGraduationJourneySetup::create(
                $sis,
                $student->id,
                $academic,
                receiving: ($_GET['internal_transfer'] ?? '') === '1',
            );
        }
        if (($_GET['progress_registration'] ?? '') === '1' || ($_GET['transfer'] ?? '') === '1') {
            require_once $root . '/tests/Support/StudentProgressRegistrationJourneySetup.php';
            $academic = Tests\Support\StudentProgressRegistrationJourneySetup::create($sis, $student->id, $academic);
        }
        if (($_GET['staff_drop_plan'] ?? '') === '1') {
            require_once $root . '/tests/Support/StudentJourneyStaffSetup.php';
            Tests\Support\StudentJourneyStaffSetup::grant($sis, [
                'admin:dashboard', 'sis:student:read', 'sis:registration:manage',
            ]);
        }
        if (($_GET['transfer'] ?? '') === '1') {
            require_once $root . '/tests/Support/StudentJourneyStaffSetup.php';
            require_once $root . '/tests/Support/StudentTransferJourneySetup.php';
            $academic = Tests\Support\StudentTransferJourneySetup::create(
                $sis,
                $academic,
                ($_GET['transfer_lifecycle'] ?? '') === '1'
            );
        }
        if (($_GET['enrollment_agreement'] ?? '') === '1') {
            require_once $root . '/tests/Support/StudentJourneyStaffSetup.php';
            $academic = Tests\Support\StudentEnrollmentAgreementJourneySetup::create($sis) + $academic;
        }
        if (($_GET['payment_plan'] ?? '') === '1') {
            require_once $root . '/tests/Support/StudentJourneyStaffSetup.php';
            require_once $root . '/tests/Support/StudentPaymentPlanJourneySetup.php';
            $academic = Tests\Support\StudentPaymentPlanJourneySetup::create($sis) + $academic;
        }
        if (($_GET['program_transition'] ?? '') === '1') {
            require_once $root . '/tests/Support/StudentJourneyStaffSetup.php';
            require_once $root . '/tests/Support/StudentProgramTransitionJourneySetup.php';
            $academic = Tests\Support\StudentProgramTransitionJourneySetup::create($sis, $student->id) + $academic;
        }
        if (($_GET['target_intake'] ?? '') === '1') {
            require_once $root . '/tests/Support/StudentJourneyStaffSetup.php';
            $academic = Tests\Support\StudentTargetIntakeJourneySetup::create($sis) + $academic;
        }
        if (($_GET['admission_evidence'] ?? '') === '1') {
            require_once $root . '/tests/Support/StudentJourneyStaffSetup.php';
            $academic = Tests\Support\StudentAdmissionEvidenceJourneySetup::create(
                $sis,
                ($_GET['admission_student_read'] ?? '') === '1'
            ) + $academic;
            if (($_GET['checklist_authoring'] ?? '') === '1') {
                $checklistPermission = $sis->sql->rows('sis_access_permissions', ['name' => 'sis:forms:manage'], 1)[0];
                new Infrastructure\Persistence\Repository\SqlAccessRepository($sis->sql)->assign(
                    Domain\Access\Enum\GrantKind::UserPermission,
                    $sis->access->actor,
                    new EntityId($checklistPermission['id']),
                    true
                );
            }
        }
        if (
            ($_GET['withdrawal_finance'] ?? '') === '1' || ($_GET['payer_links'] ?? '') === '1'
            || ($_GET['payment_receipts'] ?? '') === '1'
        ) {
            require_once $root . '/tests/Support/StudentJourneyStaffSetup.php';
            $academic = Tests\Support\StudentWithdrawalFinanceJourneySetup::create($sis) + $academic;
        }
        if (($_GET['invoice_refund'] ?? '') === '1' || ($_GET['invoice_journey'] ?? '') === '1') {
            require_once $root . '/tests/Support/StudentJourneyStaffSetup.php';
            $academic = Tests\Support\StudentInvoiceRefundJourneySetup::create($sis) + $academic;
        }
        if (($_GET['transcript_routing'] ?? '') === '1') {
            require_once $root . '/tests/Support/StudentJourneyStaffSetup.php';
            $academic = Tests\Support\StudentTranscriptRoutingJourneySetup::create($sis) + $academic;
        }
        if (($_GET['institutional_grants'] ?? '') === '1') {
            require_once $root . '/tests/Support/StudentJourneyStaffSetup.php';
            $academic = Tests\Support\StudentGrantJourneySetup::create($sis) + $academic;
        }
        if (($_GET['group_graduation'] ?? '') === '1') {
            require_once $root . '/tests/Support/StudentJourneyStaffSetup.php';
            $academic = Tests\Support\StudentGroupGraduationJourneySetup::create(
                $sis,
                ($_GET['conferral_paging'] ?? '') === '1'
            ) + $academic;
        }
        if (($_GET['academic_sources'] ?? '') === '1') {
            require_once $root . '/tests/Support/StudentJourneyStaffSetup.php';
            $academic = Tests\Support\StudentAcademicSourceJourneySetup::create($sis) + $academic;
        }
        if (($_GET['fees'] ?? '') === '1') {
            require_once $root . '/tests/Support/StudentJourneyStaffSetup.php';
            if ($applicant || $returningApplicant) {
                $sis->fees()->savePolicy('application', 0, 2500, 'USD', true);
            }
            $academic = Tests\Support\StudentServiceFeeJourneySetup::create(
                $sis,
                ($_GET['assisted_intake'] ?? '') === '1',
            ) + $academic;
        }
        if (($_GET['auditing'] ?? '') === '1') {
            require_once $root . '/tests/Support/StudentJourneyStaffSetup.php';
            $academic = Tests\Support\StudentCourseAuditingJourneySetup::create($sis) + $academic;
        }
        if (($_GET['contact_time'] ?? '') === '1') {
            require_once $root . '/tests/Support/StudentJourneyStaffSetup.php';
            $academic = Tests\Support\StudentContactTimeJourneySetup::create($sis, $academic) + $academic;
        }
        if (($_GET['subjects'] ?? '') === '1') {
            require_once $root . '/tests/Support/StudentJourneyStaffSetup.php';
            $academic = Tests\Support\StudentSubjectJourneySetup::create($sis) + $academic;
        }
        if (($_GET['prerequisite_drafts'] ?? '') === '1') {
            require_once $root . '/tests/Support/StudentJourneyStaffSetup.php';
            $academic = Tests\Support\StudentPrerequisiteDraftJourneySetup::create($sis) + $academic;
        }
        if (($_GET['graduate_policy'] ?? '') === '1') {
            require_once $root . '/tests/Support/StudentJourneyStaffSetup.php';
            $academic = Tests\Support\StudentGraduatePolicyJourneySetup::create(
                $sis,
                $student->id,
                $academic
            ) + $academic;
        }
        if (($_GET['graduate_approvals'] ?? '') === '1') {
            require_once $root . '/tests/Support/StudentJourneyStaffSetup.php';
            $academic = Tests\Support\StudentGraduateApprovalJourneySetup::create(
                $sis,
                $student->id,
                $academic
            ) + $academic;
        }
        if (($_GET['history_checks'] ?? '') === '1') {
            require_once $root . '/tests/Support/StudentJourneyStaffSetup.php';
            $academic = Tests\Support\StudentHistoryCheckJourneySetup::create($sis) + $academic;
        }
        if (($_GET['prerequisite_exceptions'] ?? '') === '1') {
            require_once $root . '/tests/Support/StudentJourneyStaffSetup.php';
            $academic = Tests\Support\StudentPrerequisiteExceptionJourneySetup::create(
                $sis,
                $student->id,
                $academic['prior_section'] ?? null
            ) + $academic;
            unset($academic['prior_section']);
        }
        if (($_GET['program_eligibility'] ?? '') === '1') {
            require_once $root . '/tests/Support/StudentJourneyStaffSetup.php';
            $academic = Tests\Support\StudentSectionProgramJourneySetup::create($sis) + $academic;
        }
        if (($_GET['credit_drafts'] ?? '') === '1') {
            require_once $root . '/tests/Support/StudentJourneyStaffSetup.php';
            $academic = Tests\Support\StudentCreditDraftJourneySetup::create($sis) + $academic;
        }
        if (($_GET['ceus'] ?? '') === '1') {
            require_once $root . '/tests/Support/StudentJourneyStaffSetup.php';
            $academic = Tests\Support\StudentCeuJourneySetup::create($sis) + $academic;
            if (($_GET['ceu_drafts'] ?? '') === '1') {
                $permission = $sis->sql->rows('sis_access_permissions', ['name' => 'sis:catalog:manage'], 1)[0];
                new Infrastructure\Persistence\Repository\SqlAccessRepository($sis->sql)->assign(
                    Domain\Access\Enum\GrantKind::UserPermission,
                    $sis->access->actor,
                    new EntityId($permission['id']),
                    true
                );
            }
        }
        if (($_GET['degree_exceptions'] ?? '') === '1') {
            require_once $root . '/tests/Support/StudentJourneyStaffSetup.php';
            $academic = Tests\Support\StudentDegreeExceptionJourneySetup::create(
                $sis,
                trialAccess: ($_GET['degree_trials'] ?? '') === '1'
            ) + $academic;
        }
        if (($_GET['final_grading'] ?? '') === '1') {
            require_once $root . '/tests/Support/StudentJourneyStaffSetup.php';
            $academic = Tests\Support\StudentFinalGradeJourneySetup::create($sis) + $academic;
            if (($_GET['comparison_policy'] ?? '') === '1') {
                foreach (['sis:gradebook:calculation-policy', 'sis:gradebook:calculation-policy:publish'] as $name) {
                    $permission = $sis->sql->rows('sis_access_permissions', ['name' => $name], 1)[0];
                    new Infrastructure\Persistence\Repository\SqlAccessRepository($sis->sql)->assign(
                        Domain\Access\Enum\GrantKind::UserPermission,
                        $sis->access->actor,
                        new EntityId($permission['id']),
                        true
                    );
                }
            }
        }
        if (($_GET['standing'] ?? '') === '1') {
            require_once $root . '/tests/Support/StudentJourneyStaffSetup.php';
            $academic = Tests\Support\StudentLoadStandingJourneySetup::create($sis) + $academic;
        }
        if (($_GET['admission_return'] ?? '') === '1') {
            require_once $root . '/tests/Support/StudentJourneyStaffSetup.php';
            require_once $root . '/tests/Support/StudentAdmissionReturnJourneySetup.php';
            $academic = Tests\Support\StudentAdmissionReturnJourneySetup::create($sis) + $academic;
            if (($_GET['assisted_intake'] ?? '') === '1') {
                $people = $sis->sql->rows('sis_access_permissions', ['name' => 'sis:person:manage'], 1)[0];
                new Infrastructure\Persistence\Repository\SqlAccessRepository($sis->sql)->assign(
                    Domain\Access\Enum\GrantKind::UserPermission,
                    $sis->access->actor,
                    new EntityId($people['id']),
                    true
                );
            }
            if (($_GET['withdrawal_policy'] ?? '') === '1') {
                $policyPermission = $sis->sql->rows(
                    'sis_access_permissions',
                    ['name' => 'sis:admissions:policy'],
                    1
                )[0];
                new Infrastructure\Persistence\Repository\SqlAccessRepository($sis->sql)->assign(
                    Domain\Access\Enum\GrantKind::UserPermission,
                    $sis->access->actor,
                    new EntityId($policyPermission['id']),
                    true
                );
            }
        }
        if (($_GET['identity'] ?? '') === '1') {
            require_once $root . '/tests/Support/StudentJourneyStaffSetup.php';
            require_once $root . '/tests/Support/StudentIdentityJourneySetup.php';
            $academic = Tests\Support\StudentIdentityJourneySetup::create(
                $sis,
                links: ($_GET['identity_links'] ?? '') === '1',
            ) + $academic;
        }
        if (($_GET['education'] ?? '') === '1') {
            require_once $root . '/tests/Support/StudentJourneyStaffSetup.php';
            require_once $root . '/tests/Support/StudentEducationJourneySetup.php';
            $academic = Tests\Support\StudentEducationJourneySetup::create($sis) + $academic;
        }
        if (($_GET['profile_updates'] ?? '') === '1') {
            require_once $root . '/tests/Support/StudentJourneyStaffSetup.php';
            require_once $root . '/tests/Support/StudentProfileJourneySetup.php';
            $academic = Tests\Support\StudentProfileJourneySetup::create($sis) + $academic;
        }
        if (($_GET['answer_corrections'] ?? '') === '1') {
            require_once $root . '/tests/Support/StudentJourneyStaffSetup.php';
            require_once $root . '/tests/Support/StudentApplicationCorrectionJourneySetup.php';
            $academic = Tests\Support\StudentApplicationCorrectionJourneySetup::create($sis) + $academic;
        }
        if (($_GET['hiatus'] ?? '') === '1') {
            require_once $root . '/tests/Support/StudentJourneyStaffSetup.php';
            require_once $root . '/tests/Support/StudentHiatusJourneySetup.php';
            $academic = Tests\Support\StudentHiatusJourneySetup::create(
                $sis,
                reports: ($_GET['student_reports'] ?? '') === '1',
            ) + $academic;
        }
        if (($_GET['specialization_recovery'] ?? '') === '1') {
            require_once $root . '/tests/Support/StudentSpecializationJourneySetup.php';
            $academic = Tests\Support\StudentSpecializationJourneySetup::create($sis) + $academic;
        }
        if (($_GET['specialization_requirements'] ?? '') === '1') {
            require_once $root . '/tests/Support/StudentSpecializationRequirementJourneySetup.php';
            $academic = Tests\Support\StudentSpecializationRequirementJourneySetup::create($sis) + $academic;
        }
        if (($_GET['degree_assignment_recovery'] ?? '') === '1') {
            require_once $root . '/tests/Support/StudentSpecializationRequirementJourneySetup.php';
            $references = Tests\Support\StudentSpecializationRequirementJourneySetup::create($sis, degree: true);
            $academic = $references + $academic;
        }
        if (($_GET['academic_read_recovery'] ?? '') === '1') {
            require_once $root . '/tests/Support/StudentAcademicReadJourneySetup.php';
            $academic = Tests\Support\StudentAcademicReadJourneySetup::create(
                $sis,
                placement: $_GET['course_placement'] ?? ''
            ) + $academic;
        }
        if (($_GET['cohort_recovery'] ?? '') === '1') {
            require_once $root . '/tests/Support/StudentCohortJourneySetup.php';
            $academic = Tests\Support\StudentCohortJourneySetup::create($sis) + $academic;
        }
        if (($_GET['program_decisions'] ?? '') === '1') {
            require_once $root . '/tests/Support/StudentProgramDecisionJourneySetup.php';
            $academic = Tests\Support\StudentProgramDecisionJourneySetup::create($sis) + $academic;
        }
        if (($_GET['hold_follow_up'] ?? '') === '1') {
            require_once $root . '/tests/Support/StudentHoldFollowUpJourneySetup.php';
            $academic = Tests\Support\StudentHoldFollowUpJourneySetup::create($sis) + $academic;
        }
        if (($_GET['hold_handoff'] ?? '') === '1') {
            require_once $root . '/tests/Support/StudentHoldHandoffJourneySetup.php';
            $academic = Tests\Support\StudentHoldHandoffJourneySetup::create($sis) + $academic;
        }
        if (($_GET['initial_routing'] ?? '') === '1') {
            require_once $root . '/tests/Support/StudentHoldRoutingJourneySetup.php';
            $academic = Tests\Support\StudentHoldRoutingJourneySetup::create($sis) + $academic;
        }
        if (($_GET['advising'] ?? '') === '1') {
            require_once $root . '/tests/Support/StudentJourneyStaffSetup.php';
            require_once $root . '/tests/Support/StudentAdvisingJourneySetup.php';
            $academic = Tests\Support\StudentAdvisingJourneySetup::create(
                $sis,
                $student->id,
                retainedLoad: ($_GET['advisor_retained_load'] ?? '') === '1',
                directoryPrivacy: ($_GET['advisor_directory_privacy'] ?? '') === '1',
            ) + $academic;
        }
        if (($_GET['tax_forms'] ?? '') === '1') {
            require_once $root . '/tests/Support/StudentJourneyStaffSetup.php';
            Tests\Support\StudentJourneyStaffSetup::grant($sis, [
                'admin:dashboard',
                'sis:finance:read',
                'sis:student:read',
                'sis:finance:tax-forms',
            ]);
        }
        if (($_GET['attendance_budget'] ?? '') === '1') {
            require_once $root . '/tests/Support/StudentJourneyStaffSetup.php';
            Tests\Support\StudentJourneyStaffSetup::grant($sis, [
                'admin:dashboard',
                'sis:aid:costs:read',
                'sis:aid:costs:manage',
                'sis:aid:costs:assign',
                'sis:finance:read',
                'sis:student:read',
            ]);
        }
        if (($_GET['sap_delivery'] ?? '') === '1') {
            $officer = $sis->registrationService()->register(
                EntityId::generate(),
                'Fictional',
                'SAP Notice Officer',
                'sap_notice_officer@example.invalid',
                'sap_notice_officer',
                Codefy\Framework\Support\Password::hash('Fictional notice officer password only.')
            );
            $sis->access->actor = $officer->ownerUserId;
            $academic['checked_authority'] = true;
        }
        if (($_GET['sap_assessment'] ?? '') === '1' || ($_GET['sap_outcome'] ?? '') === '1') {
            require_once $root . '/tests/Support/StudentJourneyStaffSetup.php';
            Tests\Support\StudentJourneyStaffSetup::grant($sis, [
                'sis:aid:sap:read',
                'sis:aid:sap:manage',
                'sis:aid:sap:evaluate',
                'sis:aid:sap:decide',
                'sis:aid:sap:appeal',
                ...($_GET['sap_delivery'] ?? '') === '1' ? ['admin:dashboard', 'sis:aid:sap:notify'] : [],
                'sis:student:read',
            ]);
        }
        if (($_GET['sap_outcome'] ?? '') === '1') {
            $next = EntityId::generate();
            $sis->sql->insert('sis_terms', [
                'id' => $next->value,
                'code' => 'FICT.SPRING',
                'starts_on' => '2027-01-05',
                'ends_on' => '2027-05-20',
                'add_drop_ends_on' => '2027-01-20',
            ]);
            $academic['target_term'] = $next->value;
        }
        if (($_GET['booking_updates'] ?? '') === '1') {
            require_once $root . '/tests/Support/StudentJourneyStaffSetup.php';
            Tests\Support\StudentJourneyStaffSetup::grant($sis, ['sis:scheduling:manage']);
            $academic['booking_room'] = $sis->room('FICTIONAL.BOOKINGS', 20)->value;
            $academic['checked_authority'] = true;
        }
        $section = isset($academic['section'])
        ? $sis->registration->section(new EntityId($academic['section'])) : $sis->section(fee: 10000);
        if (($_GET['ceus'] ?? '') === '1' && ($_GET['ceu_drafts'] ?? '') === '1') {
            $academic['ceu_course'] = $section->courseId->value;
        }
        if (($_GET['registration_change'] ?? '') === '1') {
            $replacement = new \Domain\Registration\Section(
                EntityId::generate(),
                $section->courseId,
                $section->termId,
                null,
                $section->code . '-ALT',
                20,
                true,
                true,
                new \Domain\Finance\ValueObject\Money(15000, 'USD'),
            );
            $sis->registration->addSection($replacement);
            $academic['replacement_section'] = $replacement->id->value;
            $academic['replacement_section_code'] = $replacement->code;
        }
        if (isset($_GET['module_example'])) {
            require_once $root . '/tests/Support/StudentJourneyStaffSetup.php';
            Tests\Support\StudentJourneyStaffSetup::grant($sis, ['admin:dashboard', 'sis:student:read']);
            $academic['module_example'] = $_GET['module_example'] === '1';
        }
        $config = EventStoreFixture::config($connection->queryBuilder());
        $staff = $sis->access->actor;
        $key = $config->getConfigKey('event_history.keys.v1');
        // Both protected fixtures use the same generated fictional key across HTTP requests.
        $state = [
            'owner' => $owner->value, 'staff' => $staff->value, 'outsider' => $sis->user()->value,
            'person' => $person->id->value, 'authentication' => $authentication,
            'photo_fixture' => ($_GET['photo_fixture'] ?? '') === '1',
            'student' => $student?->id->value, 'section' => $section->id->value,
            'program' => $sis->program->value, 'term' => $sis->term->value,
            'course_code' => $sis->registration->course($section->courseId)->code,
            'history_key' => $key, 'app_key' => $appKey,
            'now' => $sis->clock->now()->format(DATE_ATOM),
        ] + $academic;
        file_put_contents($directory . '/state.json', json_encode($state, JSON_THROW_ON_ERROR));
        chmod($directory . '/state.json', 0600);
        setcookie('etsis_student_fixture', $session, ['path' => '/', 'httponly' => true, 'samesite' => 'Strict']);
        header('Content-Type: application/json');
        header('Cache-Control: private, no-store');
        echo json_encode(
            array_intersect_key($state, array_flip([
                'student', 'section', 'earlier_enrollment', 'credit_course', 'ceu_course', 'course_code',
                'program', 'term', 'degree',
                'requirements_version', 'eligibility_other', 'eligibility_campus', 'contact_faculty',
                'subject_id', 'subject_course', 'subject_version',
                'graduate_source_section', 'graduate_level', 'undergraduate_level',
                'graduate_course_version', 'graduate_program_release',
                'prereq_course', 'prereq_initial_version', 'prereq_a', 'prereq_b', 'prereq_c', 'exception_pursuit',
                'occupant_student', 'later_student', 'grade_request', 'person', 'calculation_profile',
                'calculation_level',
                'prior_pursuit', 'current_pursuit', 'prior_credit', 'pursuit', 'target_pursuit', 'primary_pursuit',
                'required_course', 'planning_section', 'target_program', 'target_term', 'deferred_term',
                'replacement_section', 'replacement_section_code', 'timetable_date', 'agreement_next_term',
                'equivalency', 'institution', 'course_version', 'next_program', 'cohort_a', 'cohort_b',
                'specialization_a', 'specialization_b', 'specialization_catalog', 'specialization_template',
                'specialization_requirements_1', 'specialization_requirements_2', 'prior_credits', 'advisor_person',
                'degree_template', 'degree_requirements_1', 'degree_requirements_2', 'academic_read_sections',
                'placement_section', 'degree_course', 'degree_course_version', 'placement_version',
                'next_section', 'next_course_code', 'follow_sections', 'substitute_section',
                'substitute_course', 'substitute_version', 'substitute_code',
                'replacement_course', 'replacement_version', 'replacement_code', 'posting_term',
                'hold_colleague', 'hold_office', 'hold_staff',
                'handoff_library', 'handoff_bursar', 'handoff_receiver',
                'second_graduate_student', 'conferral_candidates', 'tuition_schedule', 'next_course_code',
                'grant_liability', 'second_grant_liability',
                'transcript_colleague', 'transcript_colleague_person', 'transcript_hold_office', 'booking_room',
                'other_application', 'earlier_submission',
            ])),
            JSON_THROW_ON_ERROR
        );
        return;
    }
    $session = $_COOKIE['etsis_student_fixture'] ?? '';
    if (!is_string($session) || preg_match('/^[a-f0-9]{32}$/D', $session) !== 1) {
        http_response_code(404);
        return;
    }
    $directory = $fixtureRoot . '/' . $session;
    $state = json_decode(file_get_contents($directory . '/state.json'), true, 16, JSON_THROW_ON_ERROR);
    if ($path === '/fixture/advance/' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $phase = $_GET['phase'] ?? '';
        $state['now'] = match ($phase) {
            'withdrawal' => '2026-08-20T10:00:00-07:00',
            'sap_outcome' => '2026-12-21T10:00:00-08:00',
            'sap_progress' => '2027-05-21T10:00:00-07:00',
            'course_age_boundary' => '2027-08-08T10:00:00-07:00',
            'course_age_expired' => '2027-08-09T10:00:00-07:00',
            'load_before_midnight' => '2027-08-20T23:58:00-07:00',
            'load_after_midnight' => '2027-08-21T00:01:00-07:00',
            'receipt_activity' => ($state['payment_receipts'] ?? false)
            ? (new DateTimeImmutable($state['now']))->modify('+2 hours')->format(DATE_ATOM) : $state['now'],
            default => '2027-12-20T10:00:00-08:00',
        };
        file_put_contents($directory . '/state.json', json_encode($state, JSON_THROW_ON_ERROR));
        header('Cache-Control: private, no-store');
        echo '{}';
        return;
    }
    foreach (
        [
        'APP_BASE_PATH' => $directory, 'APP_ENV' => 'testing', 'APP_TIMEZONE' => 'UTC',
        'DB_CONNECTION' => 'sqlite', 'DB_DSN' => 'sqlite::memory:',
        'APP_BASE_URL' => 'http://127.0.0.1:8128',
        ] as $name => $value
    ) {
        $_ENV[$name] = $_SERVER[$name] = $value;
    }
    ini_set('session.save_path', $directory);
    $_SERVER['DOCUMENT_ROOT'] = $directory . '/public';
    $_SERVER['SCRIPT_NAME'] = '/index.php';
    $_SERVER['PHP_SELF'] = '/index.php';
    $connection = new Sqlite(['driver' => 'pdo_sqlite', 'dsn' => 'sqlite:' . $directory . '/student.sqlite']);
    $config = Collection::factory([]);
    $config->setConfigKey('event_history', ['active_key_id' => 'v1', 'keys' => ['v1' => $state['history_key']]]);
    $config->setConfigKey('app', ['crypto_key' => $state['app_key']]);
    EventStoreFixture::shareConfig($connection->queryBuilder(), $config);
    $staffRequest = ($_SERVER['HTTP_X_FICTIONAL_STAFF'] ?? '') === '1';
    $actor = $staffRequest ? $state['staff'] : $state['owner'];
    if (($_SERVER['HTTP_X_FICTIONAL_HOLD_COLLEAGUE'] ?? '') === '1' && isset($state['hold_colleague'])) {
        $actor = $state['hold_colleague'];
        $staffRequest = true;
    }
    if (($_SERVER['HTTP_X_FICTIONAL_HOLD_RECEIVER'] ?? '') === '1' && isset($state['handoff_receiver'])) {
        $actor = $state['handoff_receiver'];
        $staffRequest = true;
    }
    if (($_SERVER['HTTP_X_FICTIONAL_CONTACT_FACULTY'] ?? '') === '1' && isset($state['contact_faculty'])) {
        $actor = $state['contact_faculty'];
        $staffRequest = true;
    }
    if (($_SERVER['HTTP_X_FICTIONAL_SECOND_GRADUATE'] ?? '') === '1' && isset($state['second_graduate_owner'])) {
        $actor = $state['second_graduate_owner'];
        $staffRequest = false;
    }
    $candidate = $_SERVER['HTTP_X_FICTIONAL_CEREMONY_CANDIDATE'] ?? '';
    if (
        is_string($candidate) && preg_match('/^[1-9]$/D', $candidate) === 1
        && isset($state['conferral_candidates'][(int) $candidate - 1])
    ) {
        $actor = $state['conferral_candidates'][(int) $candidate - 1]['owner'];
        $staffRequest = false;
    }
    if (($_SERVER['HTTP_X_FICTIONAL_TRANSCRIPT_COLLEAGUE'] ?? '') === '1' && isset($state['transcript_colleague'])) {
        $actor = $state['transcript_colleague'];
        $staffRequest = true;
    }
    if (($_SERVER['HTTP_X_FICTIONAL_GRADE_APPROVER'] ?? '') === '1' && isset($state['grade_approver'])) {
        $actor = $state['grade_approver'];
        $staffRequest = true;
    }
    if (($_SERVER['HTTP_X_FICTIONAL_ADVISOR'] ?? '') === '1' && isset($state['advisor_user'])) {
        $actor = $state['advisor_user'];
        $staffRequest = false;
    }
    if (($_SERVER['HTTP_X_FICTIONAL_OUTSIDER'] ?? '') === '1') {
        $actor = $state['outsider'];
        $staffRequest = false;
    }
    $httpSis = new SisFixture(
        $connection,
        initialize: false,
        actor: new EntityId($actor),
        cipher: new DefuseMessageCipher($config),
    );
    $httpSis->clock->time = new DateTimeImmutable($state['now']);
    if (isset($state['timetable_timezone'])) {
        $httpSis->clock->time = $httpSis->clock->time->setTimezone(new DateTimeZone($state['timetable_timezone']));
    }
    $httpSis->term = new EntityId($state['term']);
    $httpSis->access->staff = $staffRequest;
    if ($path === '/fixture/transcript-routing-authority/' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        if (($state['transcript_routing'] ?? false) !== true) {
            throw new LogicException('The fictional transcript routing fixture is unavailable.');
        }
        $permission = $httpSis->sql->rows('sis_access_permissions', [
            'name' => ($_GET['read'] ?? '') === '1' ? 'sis:student:read' : 'sis:transcript:manage',
        ], 1)[0];
        new Infrastructure\Persistence\Repository\SqlAccessRepository($httpSis->sql)->assign(
            Domain\Access\Enum\GrantKind::UserPermission,
            new EntityId(($_GET['candidate'] ?? '') === '1' ? $state['transcript_colleague'] : $state['staff']),
            new EntityId($permission['id']),
            ($_GET['restore'] ?? '') === '1',
        );
        header('Cache-Control: private, no-store');
        echo '{}';
        return;
    }
    if ($path === '/fixture/account-authority/' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $permission = $httpSis->sql->rows('sis_access_permissions', [
            'name' => ($_GET['ledger'] ?? '') === '1' ? 'sis:finance:ledger'
                : (($_GET['read'] ?? '') === '1' ? 'sis:finance:read' : 'sis:finance:post'),
        ], 1)[0];
        new Infrastructure\Persistence\Repository\SqlAccessRepository($httpSis->sql)->assign(
            Domain\Access\Enum\GrantKind::UserPermission,
            new EntityId($state['staff']),
            new EntityId($permission['id']),
            ($_GET['restore'] ?? '') === '1'
        );
        header('Cache-Control: private, no-store');
        echo '{}';
        return;
    }
    if ($path === '/fixture/grant-authority/' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $name = match ($_GET['kind'] ?? 'disburse') {
            'read' => 'sis:aid:read', 'manage' => 'sis:aid:manage', 'award' => 'sis:aid:award',
            default => 'sis:aid:disburse',
        };
        $permission = $httpSis->sql->rows('sis_access_permissions', ['name' => $name], 1)[0];
        new Infrastructure\Persistence\Repository\SqlAccessRepository($httpSis->sql)->assign(
            Domain\Access\Enum\GrantKind::UserPermission,
            new EntityId($state['staff']),
            new EntityId($permission['id']),
            ($_GET['restore'] ?? '') === '1',
        );
        header('Cache-Control: private, no-store');
        echo '{}';
        return;
    }
    if ($path === '/fixture/graduation-authority/' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $permission = $httpSis->sql->rows('sis_access_permissions', [
            'name' => ($_GET['review'] ?? '') === '1' ? 'sis:graduation:review' : 'sis:graduation:confer',
        ], 1)[0];
        new Infrastructure\Persistence\Repository\SqlAccessRepository($httpSis->sql)->assign(
            Domain\Access\Enum\GrantKind::UserPermission,
            new EntityId($state['staff']),
            new EntityId($permission['id']),
            ($_GET['restore'] ?? '') === '1'
        );
        header('Cache-Control: private, no-store');
        echo '{}';
        return;
    }
    if ($path === '/fixture/academic-source-authority/' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $name = match ($_GET['kind'] ?? 'course') {
            'placement' => 'sis:academic:placement:amend',
            'amend' => 'sis:gradebook:amend',
            default => 'sis:academic:course:amend',
        };
        $permission = $httpSis->sql->rows('sis_access_permissions', ['name' => $name], 1)[0];
        new Infrastructure\Persistence\Repository\SqlAccessRepository($httpSis->sql)->assign(
            Domain\Access\Enum\GrantKind::UserPermission,
            new EntityId($state['staff']),
            new EntityId($permission['id']),
            ($_GET['restore'] ?? '') === '1'
        );
        header('Cache-Control: private, no-store');
        echo '{}';
        return;
    }
    if ($path === '/fixture/fee-authority/' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $permission = $httpSis->sql->rows('sis_access_permissions', [
            'name' => match (true) {
                ($_GET['person'] ?? '') === '1' => 'sis:person:manage',
                ($_GET['configure'] ?? '') === '1' => 'sis:fees:configure',
                default => 'sis:fees:manage',
            },
        ], 1)[0];
        new Infrastructure\Persistence\Repository\SqlAccessRepository($httpSis->sql)->assign(
            Domain\Access\Enum\GrantKind::UserPermission,
            new EntityId($state['staff']),
            new EntityId($permission['id']),
            ($_GET['restore'] ?? '') === '1'
        );
        header('Cache-Control: private, no-store');
        echo '{}';
        return;
    }
    if (
        in_array($path, ['/fixture/transfer-authority/', '/fixture/coursework-attribution-authority/'], true)
        && $_SERVER['REQUEST_METHOD'] === 'POST'
    ) {
        $duty = $path === '/fixture/transfer-authority/' ? 'sis:transfer:manage' : 'sis:academic-work:scope';
        $permission = $httpSis->sql->rows('sis_access_permissions', ['name' => $duty], 1)[0];
        new Infrastructure\Persistence\Repository\SqlAccessRepository($httpSis->sql)->assign(
            Domain\Access\Enum\GrantKind::UserPermission,
            new EntityId($state['staff']),
            new EntityId($permission['id']),
            ($_GET['restore'] ?? '') === '1'
        );
        header('Cache-Control: private, no-store');
        echo '{}';
        return;
    }
    if (
        ($state['routing_fixture'] ?? false) && $path === '/fixture/earlier-unassigned-hold/'
        && $_SERVER['REQUEST_METHOD'] === 'POST'
    ) {
        if (!isset($state['routing_earlier_hold'])) {
            // Controlled earlier current facts only: no fabricated placement, actor, office or protected event.
            $hold = new Domain\Student\Restriction(
                EntityId::generate(),
                new EntityId($state['person']),
                'FICTIONAL.EARLIER',
                99,
                new Domain\Shared\ValueObject\DateRange(new DateTimeImmutable('2026-08-01')),
                true
            );
            new Infrastructure\Persistence\Repository\SqlRestrictionRepository($httpSis->sql)->add($hold);
            $state['routing_earlier_hold'] = $hold->id->value;
            file_put_contents($directory . '/state.json', json_encode($state, JSON_THROW_ON_ERROR));
        }
        header('Cache-Control: private, no-store');
        echo json_encode(['id' => $state['routing_earlier_hold']], JSON_THROW_ON_ERROR);
        return;
    }
    if (
        ($state['routing_fixture'] ?? false) && $path === '/fixture/initial-routing-authority/'
        && $_SERVER['REQUEST_METHOD'] === 'POST'
    ) {
        $permission = $httpSis->sql->rows('sis_access_permissions', ['name' => 'admin:access:manage'], 1)[0];
        new Infrastructure\Persistence\Repository\SqlAccessRepository($httpSis->sql)->assign(
            Domain\Access\Enum\GrantKind::UserPermission,
            new EntityId($state['staff']),
            new EntityId($permission['id']),
            ($_GET['restore'] ?? '') === '1'
        );
        header('Cache-Control: private, no-store');
        echo '{}';
        return;
    }
    if ($path === '/fixture/hold-handoff-authority/' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        if (($_GET['receiving'] ?? '') === '1') {
            $httpSis->sql->update('sis_office_delegations', [
                'active' => ($_GET['restore'] ?? '') === '1' ? 1 : 0,
            ], ['id' => $state['handoff_library_delegation']]);
        } else {
            $permission = $httpSis->sql->rows('sis_access_permissions', ['name' => 'sis:restrictions:handoff'], 1)[0];
            new Infrastructure\Persistence\Repository\SqlAccessRepository($httpSis->sql)->assign(
                Domain\Access\Enum\GrantKind::UserPermission,
                new EntityId($state['staff']),
                new EntityId($permission['id']),
                ($_GET['restore'] ?? '') === '1'
            );
        }
        header('Cache-Control: private, no-store');
        echo '{}';
        return;
    }
    if ($path === '/fixture/hold-follow-up-authority/' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $duty = ($_GET['read'] ?? '') === '1' ? 'sis:student:read' : 'sis:restrictions:manage';
        $permission = $httpSis->sql->rows('sis_access_permissions', ['name' => $duty], 1)[0];
        new Infrastructure\Persistence\Repository\SqlAccessRepository($httpSis->sql)->assign(
            Domain\Access\Enum\GrantKind::UserPermission,
            new EntityId($state[($_GET['colleague'] ?? '') === '1' ? 'hold_colleague' : 'staff']),
            new EntityId($permission['id']),
            ($_GET['restore'] ?? '') === '1'
        );
        header('Cache-Control: private, no-store');
        echo '{}';
        return;
    }
    if ($path === '/fixture/admission-policy-authority/' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $permission = $httpSis->sql->rows('sis_access_permissions', [
            'name' => ($_GET['read'] ?? '') === '1' ? 'sis:admissions:manage' : 'sis:admissions:policy',
        ], 1)[0];
        new Infrastructure\Persistence\Repository\SqlAccessRepository($httpSis->sql)->assign(
            Domain\Access\Enum\GrantKind::UserPermission,
            new EntityId($state['staff']),
            new EntityId($permission['id']),
            ($_GET['restore'] ?? '') === '1'
        );
        header('Cache-Control: private, no-store');
        echo '{}';
        return;
    }
    if ($path === '/fixture/graduate-approval-authority/' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $advisor = ($_GET['advisor'] ?? '') === '1';
        $permission = $httpSis->sql->rows('sis_access_permissions', [
            'name' => $advisor ? 'sis:registration:graduate-advisor-approve' : 'sis:registration:graduate-override',
        ], 1)[0];
        new Infrastructure\Persistence\Repository\SqlAccessRepository($httpSis->sql)->assign(
            Domain\Access\Enum\GrantKind::UserPermission,
            new EntityId($state[$advisor ? 'advisor_user' : 'staff']),
            new EntityId($permission['id']),
            ($_GET['restore'] ?? '') === '1'
        );
        header('Cache-Control: private, no-store');
        echo '{}';
        return;
    }
    if ($path === '/fixture/graduate-policy-authority/' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $permission = $httpSis->sql->rows(
            'sis_access_permissions',
            ['name' => 'sis:registration:graduate-policy:publish'],
            1
        )[0];
        new Infrastructure\Persistence\Repository\SqlAccessRepository($httpSis->sql)->assign(
            Domain\Access\Enum\GrantKind::UserPermission,
            new EntityId($state['staff']),
            new EntityId($permission['id']),
            ($_GET['restore'] ?? '') === '1'
        );
        header('Cache-Control: private, no-store');
        echo '{}';
        return;
    }
    if (
        in_array($path, ['/fixture/transcript-calculation-authority/', '/fixture/transcript-layout-authority/'], true)
        && $_SERVER['REQUEST_METHOD'] === 'POST'
    ) {
        $name = $path === '/fixture/transcript-layout-authority/' ? 'sis:transcript:layouts' : 'sis:transcript:policy';
        $permission = $httpSis->sql->rows('sis_access_permissions', ['name' => $name], 1)[0];
        new Infrastructure\Persistence\Repository\SqlAccessRepository($httpSis->sql)->assign(
            Domain\Access\Enum\GrantKind::UserPermission,
            new EntityId($state['staff']),
            new EntityId($permission['id']),
            ($_GET['restore'] ?? '') === '1'
        );
        header('Cache-Control: private, no-store');
        echo '{}';
        return;
    }
    if (
        in_array(
            $path,
            [
                '/fixture/course-auditing-authority/', '/fixture/credit-draft-authority/',
                '/fixture/ceu-draft-authority/', '/fixture/program-eligibility-authority/',
                '/fixture/contact-time-authority/', '/fixture/prerequisite-draft-authority/',
                '/fixture/subject-authority/', '/fixture/grading-scale-authority/',
            ],
            true
        )
        && $_SERVER['REQUEST_METHOD'] === 'POST'
    ) {
        $permission = $httpSis->sql->rows('sis_access_permissions', ['name' => 'sis:catalog:manage'], 1)[0];
        new Infrastructure\Persistence\Repository\SqlAccessRepository($httpSis->sql)->assign(
            Domain\Access\Enum\GrantKind::UserPermission,
            new EntityId($state['staff']),
            new EntityId($permission['id']),
            ($_GET['restore'] ?? '') === '1'
        );
        header('Cache-Control: private, no-store');
        echo '{}';
        return;
    }
    if ($path === '/fixture/unassigned-marks/' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $task = $httpSis->sql->rows('sis_assignments', ['section_id' => $state['section']], 1)[0];
        $httpSis->sql->execute('CREATE TABLE sis_scores_unassigned AS SELECT id, assignment_id, student_id, '
            . 'earned_hundredths, version, excused FROM sis_scores WHERE 1=0');
        $httpSis->sql->execute('CREATE TABLE sis_attendance_unassigned AS SELECT id, section_id, student_id, '
            . 'held_on, status, version FROM sis_attendance WHERE 1=0');
        $reference = EntityId::generate()->value;
        $httpSis->sql->insert('sis_scores_unassigned', [
            'id' => $reference, 'student_id' => $state['student'], 'assignment_id' => $task['id'],
            'earned_hundredths' => 6750, 'version' => 3, 'excused' => 0,
        ]);
        $httpSis->sql->insert('sis_attendance_unassigned', [
            'id' => EntityId::generate()->value, 'student_id' => $state['student'], 'section_id' => $state['section'],
            'held_on' => '2026-08-11', 'status' => 'absent', 'version' => 2,
        ]);
        header('Cache-Control: private, no-store');
        echo json_encode(['reference' => $reference], JSON_THROW_ON_ERROR);
        return;
    }
    if ($path === '/fixture/ceu-authority/' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $permission = $httpSis->sql->rows('sis_access_permissions', [
            'name' => ($_GET['closed'] ?? '') === '1' ? 'sis:gradebook:closed' : 'sis:academic:ceus:amend',
        ], 1)[0];
        new Infrastructure\Persistence\Repository\SqlAccessRepository($httpSis->sql)->assign(
            Domain\Access\Enum\GrantKind::UserPermission,
            new EntityId($state['staff']),
            new EntityId($permission['id']),
            ($_GET['restore'] ?? '') === '1'
        );
        header('Cache-Control: private, no-store');
        echo '{}';
        return;
    }
    if ($path === '/fixture/degree-exception-authority/' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $permission = $httpSis->sql->rows('sis_access_permissions', ['name' => 'sis:degree-audit:adjust'], 1)[0];
        new Infrastructure\Persistence\Repository\SqlAccessRepository($httpSis->sql)->assign(
            Domain\Access\Enum\GrantKind::UserPermission,
            new EntityId($state['staff']),
            new EntityId($permission['id']),
            ($_GET['restore'] ?? '') === '1'
        );
        header('Cache-Control: private, no-store');
        echo '{}';
        return;
    }
    if ($path === '/fixture/waitlist-authority/' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $permission = $httpSis->sql->rows('sis_access_permissions', [
            'name' => ($_GET['kind'] ?? '') === 'policy' ? 'sis:registration:policy' : 'sis:registration:waitlist',
        ], 1)[0];
        new Infrastructure\Persistence\Repository\SqlAccessRepository($httpSis->sql)->assign(
            Domain\Access\Enum\GrantKind::UserPermission,
            new EntityId($state['staff']),
            new EntityId($permission['id']),
            ($_GET['restore'] ?? '') === '1'
        );
        header('Cache-Control: private, no-store');
        echo '{}';
        return;
    }
    if ($path === '/fixture/waitlist-bypass-authority/' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $permission = $httpSis->sql->rows(
            'sis_access_permissions',
            ['name' => 'sis:registration:waitlist:bypass'],
            1
        )[0];
        new Infrastructure\Persistence\Repository\SqlAccessRepository($httpSis->sql)->assign(
            Domain\Access\Enum\GrantKind::UserPermission,
            new EntityId($state['staff']),
            new EntityId($permission['id']),
            ($_GET['restore'] ?? '') === '1'
        );
        header('Cache-Control: private, no-store');
        echo '{}';
        return;
    }
    if ($path === '/fixture/grade-certification-authority/' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $name = ($_GET['archive'] ?? '') === '1' ? 'sis:audit:read' : 'sis:gradebook:certify';
        $permission = $httpSis->sql->rows('sis_access_permissions', ['name' => $name], 1)[0];
        new Infrastructure\Persistence\Repository\SqlAccessRepository($httpSis->sql)->assign(
            Domain\Access\Enum\GrantKind::UserPermission,
            new EntityId($state['staff']),
            new EntityId($permission['id']),
            ($_GET['restore'] ?? '') === '1'
        );
        header('Cache-Control: private, no-store');
        echo '{}';
        return;
    }
    if ($path === '/fixture/grade-comparison-authority/' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $permission = $httpSis->sql->rows(
            'sis_access_permissions',
            ['name' => 'sis:gradebook:calculation-policy:publish'],
            1
        )[0];
        new Infrastructure\Persistence\Repository\SqlAccessRepository($httpSis->sql)->assign(
            Domain\Access\Enum\GrantKind::UserPermission,
            new EntityId($state['staff']),
            new EntityId($permission['id']),
            ($_GET['restore'] ?? '') === '1'
        );
        header('Cache-Control: private, no-store');
        echo '{}';
        return;
    }
    if ($path === '/fixture/final-grade-authority/' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $permission = $httpSis->sql->rows('sis_access_permissions', ['name' => 'sis:gradebook:approve'], 1)[0];
        new Infrastructure\Persistence\Repository\SqlAccessRepository($httpSis->sql)->assign(
            Domain\Access\Enum\GrantKind::UserPermission,
            new EntityId($state['grade_approver']),
            new EntityId($permission['id']),
            ($_GET['restore'] ?? '') === '1'
        );
        header('Cache-Control: private, no-store');
        echo '{}';
        return;
    }
    if (
        in_array(
            $path,
            ['/fixture/advisor-assignment-authority/', '/fixture/advisor-assignment-history-authority/'],
            true,
        )
        && $_SERVER['REQUEST_METHOD'] === 'POST'
    ) {
        $permission = $httpSis->sql->rows('sis_access_permissions', [
            'name' => $path === '/fixture/advisor-assignment-authority/' ? 'sis:advising:manage' : 'sis:audit:read',
        ], 1)[0];
        new Infrastructure\Persistence\Repository\SqlAccessRepository($httpSis->sql)->assign(
            Domain\Access\Enum\GrantKind::UserPermission,
            new EntityId($state['staff']),
            new EntityId($permission['id']),
            ($_GET['restore'] ?? '') === '1',
        );
        header('Cache-Control: private, no-store');
        echo '{}';
        return;
    }
    if ($path === '/fixture/booking-policy-authority/' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $permission = $httpSis->sql->rows('sis_access_permissions', [
            'name' => 'sis:advising:policy',
        ], 1)[0];
        new Infrastructure\Persistence\Repository\SqlAccessRepository($httpSis->sql)->assign(
            Domain\Access\Enum\GrantKind::UserPermission,
            new EntityId($state['staff']),
            new EntityId($permission['id']),
            ($_GET['restore'] ?? '') === '1',
        );
        header('Cache-Control: private, no-store');
        echo '{}';
        return;
    }
    if ($path === '/fixture/availability-authority/' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $permission = $httpSis->sql->rows('sis_access_permissions', [
            'name' => 'sis:advising:appointments:manage',
        ], 1)[0];
        new Infrastructure\Persistence\Repository\SqlAccessRepository($httpSis->sql)->assign(
            Domain\Access\Enum\GrantKind::UserPermission,
            new EntityId($state['staff']),
            new EntityId($permission['id']),
            ($_GET['restore'] ?? '') === '1',
        );
        header('Cache-Control: private, no-store');
        echo '{}';
        return;
    }
    if ($path === '/fixture/appointment-correction-authority/' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $permission = $httpSis->sql->rows('sis_access_permissions', [
            'name' => 'sis:advising:appointments:correct',
        ], 1)[0];
        new Infrastructure\Persistence\Repository\SqlAccessRepository($httpSis->sql)->assign(
            Domain\Access\Enum\GrantKind::UserPermission,
            new EntityId($state['staff']),
            new EntityId($permission['id']),
            ($_GET['restore'] ?? '') === '1',
        );
        header('Cache-Control: private, no-store');
        echo '{}';
        return;
    }
    if ($path === '/fixture/load-policy-authority/' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $name = ($_GET['history'] ?? '') === '1' ? 'sis:audit:read' : 'sis:load:policy';
        $permission = $httpSis->sql->rows('sis_access_permissions', ['name' => $name], 1)[0];
        new Infrastructure\Persistence\Repository\SqlAccessRepository($httpSis->sql)->assign(
            Domain\Access\Enum\GrantKind::UserPermission,
            new EntityId($state['staff']),
            new EntityId($permission['id']),
            ($_GET['restore'] ?? '') === '1'
        );
        header('Cache-Control: private, no-store');
        echo '{}';
        return;
    }
    if ($path === '/fixture/standing-policy-authority/' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $permission = $httpSis->sql->rows('sis_access_permissions', ['name' => 'sis:standing:configure'], 1)[0];
        new Infrastructure\Persistence\Repository\SqlAccessRepository($httpSis->sql)->assign(
            Domain\Access\Enum\GrantKind::UserPermission,
            new EntityId($state['staff']),
            new EntityId($permission['id']),
            ($_GET['restore'] ?? '') === '1'
        );
        header('Cache-Control: private, no-store');
        echo '{}';
        return;
    }
    if ($path === '/fixture/standing-authority/' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $name = ($_GET['standing'] ?? '') === '1' ? 'sis:standing:manage'
        : (($_GET['credits'] ?? '') === '1' ? 'sis:registration:credits:amend' : 'sis:load:determine');
        $permission = $httpSis->sql->rows('sis_access_permissions', ['name' => $name], 1)[0];
        new Infrastructure\Persistence\Repository\SqlAccessRepository($httpSis->sql)->assign(
            Domain\Access\Enum\GrantKind::UserPermission,
            new EntityId($state['staff']),
            new EntityId($permission['id']),
            ($_GET['restore'] ?? '') === '1'
        );
        header('Cache-Control: private, no-store');
        echo '{}';
        return;
    }
    if ($path === '/fixture/admission-evidence-authority/' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $name = ($_GET['manage'] ?? '') === '1' ? 'sis:admissions:manage' : 'sis:admissions:correct';
        $permission = $httpSis->sql->rows('sis_access_permissions', ['name' => $name], 1)[0];
        new Infrastructure\Persistence\Repository\SqlAccessRepository($httpSis->sql)->assign(
            Domain\Access\Enum\GrantKind::UserPermission,
            new EntityId($state['staff']),
            new EntityId($permission['id']),
            ($_GET['restore'] ?? '') === '1'
        );
        header('Cache-Control: private, no-store');
        echo '{}';
        return;
    }
    if ($path === '/fixture/invitation/' && $_SERVER['REQUEST_METHOD'] === 'GET' && $state['authentication']) {
        $setup = $httpSis->sql->one('sis_account_setup', ['person_id' => $state['person']]);
        $notice = json_decode($httpSis->dropCipher->open($setup['encrypted_notice']), true, 4, JSON_THROW_ON_ERROR);
        if (preg_match('/#([a-f0-9]{64})/', $notice['link'] ?? $notice['body'], $match) !== 1) {
            throw new RuntimeException('The fictional setup invitation is unavailable.');
        }
        header('Cache-Control: private, no-store');
        header('Referrer-Policy: no-referrer');
        header('Location: /portal/password-setup/#' . $match[1], true, 302);
        return;
    }
    if ($path === '/fixture/target-intake-authority/' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $name = ($_GET['defer'] ?? '') === '1' ? 'sis:admissions:defer' : 'sis:admissions:correct';
        $permission = $httpSis->sql->rows('sis_access_permissions', ['name' => $name], 1)[0];
        new Infrastructure\Persistence\Repository\SqlAccessRepository($httpSis->sql)->assign(
            Domain\Access\Enum\GrantKind::UserPermission,
            new EntityId($state['staff']),
            new EntityId($permission['id']),
            ($_GET['restore'] ?? '') === '1'
        );
        header('Cache-Control: private, no-store');
        echo '{}';
        return;
    }
    if ($path === '/fixture/target-calendar-change/' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $httpSis->sql->update('sis_terms', ['ends_on' => '2029-12-14'], ['id' => $state['deferred_term']]);
        header('Cache-Control: private, no-store');
        echo '{}';
        return;
    }
    if ($path === '/fixture/admission-return-authority/' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $name = ($_GET['matriculation'] ?? '') === '1'
        ? 'sis:admissions:manage'
        : (($_GET['offers'] ?? '') === '1' ? 'sis:admissions:offers' : 'sis:admissions:withdraw');
        $permission = $httpSis->sql->rows('sis_access_permissions', ['name' => $name], 1)[0];
        new Infrastructure\Persistence\Repository\SqlAccessRepository($httpSis->sql)->assign(
            Domain\Access\Enum\GrantKind::UserPermission,
            new EntityId($state['staff']),
            new EntityId($permission['id']),
            ($_GET['restore'] ?? '') === '1'
        );
        header('Cache-Control: private, no-store');
        echo '{}';
        return;
    }
    if ($path === '/fixture/identity-account-authority/' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $permission = $httpSis->sql->rows('sis_access_permissions', ['name' => 'admin:edit:user'], 1)[0];
        new Infrastructure\Persistence\Repository\SqlAccessRepository($httpSis->sql)->assign(
            Domain\Access\Enum\GrantKind::UserPermission,
            new EntityId($state['staff']),
            new EntityId($permission['id']),
            ($_GET['restore'] ?? '') === '1'
        );
        header('Cache-Control: private, no-store');
        echo '{}';
        return;
    }
    if ($path === '/fixture/education-authority/' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $permission = $httpSis->sql->rows('sis_access_permissions', ['name' => 'sis:admissions:manage'], 1)[0];
        new Infrastructure\Persistence\Repository\SqlAccessRepository($httpSis->sql)->assign(
            Domain\Access\Enum\GrantKind::UserPermission,
            new EntityId($state['staff']),
            new EntityId($permission['id']),
            ($_GET['restore'] ?? '') === '1'
        );
        header('Cache-Control: private, no-store');
        echo '{}';
        return;
    }
    if ($path === '/fixture/profile-authority/' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $permission = $httpSis->sql->rows('sis_access_permissions', ['name' => 'sis:person:manage'], 1)[0];
        new Infrastructure\Persistence\Repository\SqlAccessRepository($httpSis->sql)->assign(
            Domain\Access\Enum\GrantKind::UserPermission,
            new EntityId($state['staff']),
            new EntityId($permission['id']),
            ($_GET['restore'] ?? '') === '1'
        );
        header('Cache-Control: private, no-store');
        echo '{}';
        return;
    }
    if ($path === '/fixture/amendment-authority/' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $permission = $httpSis->sql->rows('sis_access_permissions', ['name' => 'sis:admissions:amend'], 1)[0];
        new Infrastructure\Persistence\Repository\SqlAccessRepository($httpSis->sql)->assign(
            Domain\Access\Enum\GrantKind::UserPermission,
            new EntityId($state['staff']),
            new EntityId($permission['id']),
            ($_GET['restore'] ?? '') === '1'
        );
        header('Cache-Control: private, no-store');
        echo '{}';
        return;
    }
    if ($path === '/fixture/specialization-authority/' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $duty = ($_GET['read'] ?? '') === '1' ? 'sis:student:read' : 'sis:degree-audit:assign';
        $permission = $httpSis->sql->rows('sis_access_permissions', ['name' => $duty], 1)[0];
        new Infrastructure\Persistence\Repository\SqlAccessRepository($httpSis->sql)->assign(
            Domain\Access\Enum\GrantKind::UserPermission,
            new EntityId($state['staff']),
            new EntityId($permission['id']),
            ($_GET['restore'] ?? '') === '1'
        );
        header('Cache-Control: private, no-store');
        echo '{}';
        return;
    }
    if ($path === '/fixture/hiatus-authority/' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $permission = $httpSis->sql->rows('sis_access_permissions', ['name' => 'sis:registration:manage'], 1)[0];
        new Infrastructure\Persistence\Repository\SqlAccessRepository($httpSis->sql)->assign(
            Domain\Access\Enum\GrantKind::UserPermission,
            new EntityId($state['staff']),
            new EntityId($permission['id']),
            ($_GET['restore'] ?? '') === '1'
        );
        header('Cache-Control: private, no-store');
        echo '{}';
        return;
    }
    if ($path === '/fixture/registered-credit-authority/' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $permission = $httpSis->sql->rows('sis_access_permissions', ['name' => 'sis:registration:credits:amend'], 1)[0];
        new Infrastructure\Persistence\Repository\SqlAccessRepository($httpSis->sql)->assign(
            Domain\Access\Enum\GrantKind::UserPermission,
            new EntityId($state['staff']),
            new EntityId($permission['id']),
            ($_GET['restore'] ?? '') === '1'
        );
        header('Cache-Control: private, no-store');
        echo '{}';
        return;
    }
    if ($path === '/fixture/prerequisite-exception-authority/' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $permission = $httpSis->sql->rows(
            'sis_access_permissions',
            ['name' => 'sis:registration:prerequisite-exception'],
            1
        )[0];
        new Infrastructure\Persistence\Repository\SqlAccessRepository($httpSis->sql)->assign(
            Domain\Access\Enum\GrantKind::UserPermission,
            new EntityId($state['staff']),
            new EntityId($permission['id']),
            ($_GET['restore'] ?? '') === '1'
        );
        header('Cache-Control: private, no-store');
        echo '{}';
        return;
    }
    if ($path === '/fixture/history-check-authority/' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $permission = $httpSis->sql->rows(
            'sis_access_permissions',
            ['name' => ($_GET['duty'] ?? '') === 'audit' ? 'sis:audit:read' : 'sis:history:verify'],
            1
        )[0];
        new Infrastructure\Persistence\Repository\SqlAccessRepository($httpSis->sql)->assign(
            Domain\Access\Enum\GrantKind::UserPermission,
            new EntityId($state['staff']),
            new EntityId($permission['id']),
            ($_GET['restore'] ?? '') === '1'
        );
        header('Cache-Control: private, no-store');
        echo '{}';
        return;
    }
    if ($path === '/fixture/registration-history-authority/' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $duty = ($_GET['finance'] ?? '') === '1' ? 'sis:finance:read' : 'sis:registration:manage';
        $permission = $httpSis->sql->rows('sis_access_permissions', ['name' => $duty], 1)[0];
        new Infrastructure\Persistence\Repository\SqlAccessRepository($httpSis->sql)->assign(
            Domain\Access\Enum\GrantKind::UserPermission,
            new EntityId($state['staff']),
            new EntityId($permission['id']),
            ($_GET['restore'] ?? '') === '1'
        );
        header('Cache-Control: private, no-store');
        echo '{}';
        return;
    }
    if ($path === '/fixture/reinstatement-authority/' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $permission = $httpSis->sql->rows('sis_access_permissions', ['name' => 'sis:registration:reinstate'], 1)[0];
        new Infrastructure\Persistence\Repository\SqlAccessRepository($httpSis->sql)->assign(
            Domain\Access\Enum\GrantKind::UserPermission,
            new EntityId($state['staff']),
            new EntityId($permission['id']),
            ($_GET['restore'] ?? '') === '1'
        );
        header('Cache-Control: private, no-store');
        echo '{}';
        return;
    }
    if ($path === '/fixture/facts/' && $_SERVER['REQUEST_METHOD'] === 'GET') {
        $student = $state['student'] ?? ($httpSis->sql->rows('sis_students', [], 1)[0]['id'] ?? null);
        $account = $student === null ? null : (
            $httpSis->sql->rows('sis_student_accounts', ['student_id' => $student], 1)[0] ?? null
        );
        $enrollment = $student === null ? null : $httpSis->registration->enrollment(
            new EntityId($student),
            new EntityId($state['section'])
        );
        $credit = $enrollment === null ? null : (
            $httpSis->sql->rows('sis_academic_credits', ['source_id' => $enrollment->id->value], 1)[0] ?? null
        );
        $accountState = $account === null ? null : $httpSis->accounts->get(
            new Domain\Finance\ValueObject\AccountId($account['id'])
        );
        $acceptedOffering = null;
        if ((isset($state['contact_faculty']) || isset($state['eligibility_other'])) && $enrollment !== null) {
            $acceptedOffering = new Infrastructure\Persistence\Repository\SqlSectionVersionRepository($httpSis->sql)
                ->enrollmentVersion($enrollment->id)?->value;
        }
        header('Cache-Control: private, no-store');
        header('Content-Type: application/json');
        echo json_encode([
            ...(isset($state['contact_faculty']) ? ['contact_offering_id' => $acceptedOffering] : []),
            ...(isset($state['eligibility_other']) ? ['accepted_offering_id' => $acceptedOffering] : []),
            'enrollment_id' => $enrollment?->id->value,
            'enrollment_status' => $enrollment?->status->value,
            'credit_id' => $credit['id'] ?? null,
            ...(isset($state['placement_version']) ? [
                'academic_digest' => hash('sha256', json_encode([
                    $httpSis->sql->rows('sis_academic_credits', ['student_id' => $student]),
                    $httpSis->registration->enrollment(
                        new EntityId($student),
                        new EntityId($state['placement_section']),
                    ),
                ], JSON_THROW_ON_ERROR)),
            ] : []),
            'student_credits' => $student === null ? 0 : count(
                $httpSis->sql->rows('sis_academic_credits', ['student_id' => $student])
            ),
            'credits' => count($httpSis->sql->rows('sis_academic_credits')),
            'persons' => count($httpSis->sql->rows('sis_persons')),
            'students' => count($httpSis->sql->rows('sis_students')),
            'events' => EventStoreFixture::eventCount($httpSis->sql, true),
            'history_digest' => EventStoreFixture::historyDigest($httpSis->sql, true),
            'definition_digest' => hash('sha256', json_encode([
                $httpSis->sql->rows('sis_standing_definitions'),
                $httpSis->sql->rows('sis_standing_definition_saves'),
            ], JSON_THROW_ON_ERROR)),
            'account_id' => $account['id'] ?? null,
            'balance_minor' => $accountState?->balance()->minor,
            'financial_digest' => $accountState === null ? null : hash(
                'sha256',
                json_encode([$accountState->playhead(), $accountState->entries()], JSON_THROW_ON_ERROR)
            ),
        ], JSON_THROW_ON_ERROR);
        return;
    }
    $app = Codefy\Framework\Helpers\get_fresh_bootstrap();
    if (isset($state['module_example'])) {
        $app->configContainer->array('modules.packages');
        $app->configContainer->setConfigKey('modules', ['enabled' => $state['module_example'] ? ['example'] : []]);
    }
    $app->make(Application\Console\Kernel::class)->bootstrap();
    $app->configContainer->setConfigKey('app', ['crypto_key' => $state['app_key']]);
    if ($state['photo_fixture'] ?? false) {
        require_once $root . '/tests/Support/PhotoFixture.php';
        $image = Tests\Support\PhotoFixture::image();
        $provider = new class ($image) implements Domain\Person\Service\GravatarReader {
            public function __construct(private readonly string $fixture)
            {
            }
            public function image(#[\SensitiveParameter] string $email): string
            {
                return $this->fixture;
            }
        };
        $scanner = new class ($image) implements Domain\Admissions\Service\AdmissionDocumentScanner {
            public function __construct(private readonly string $fixture)
            {
            }
            public function scan(#[\SensitiveParameter] string $bytes): string
            {
                return $bytes === $this->fixture ? 'clean' : 'infected';
            }
        };
        $app->delegate(Domain\Person\Service\GravatarReader::class, static fn() => $provider);
        $app->delegate(Domain\Admissions\Service\AdmissionDocumentScanner::class, static fn() => $scanner);
        if ($app->make(Domain\Person\Service\GravatarReader::class) !== $provider) {
            throw new LogicException('The private photo fixture requires its local provider.');
        }
        $app->delegate(Domain\Person\Service\PhotoPolicy::class, static fn() =>
            new Domain\Person\Service\PhotoPolicy(true, true, 30, true));
    }
    if ($state['payer_links'] ?? false) {
        require_once $root . '/tests/Support/FictionalGatewayPolicy.php';
        $payerPolicy = new Tests\Support\FictionalGatewayPolicy();
        $payerPolicy->active = false;
        $app->delegate(Domain\Payments\Service\GatewayPolicy::class, static fn() => $payerPolicy);
    }
    if ($state['payment_receipts'] ?? false) {
        require_once $root . '/tests/Support/FictionalGatewayClient.php';
        require_once $root . '/tests/Support/FictionalGatewayPolicy.php';
        require_once $root . '/tests/Support/FictionalReceiptMail.php';
        $receiptClient = new Tests\Support\FictionalGatewayClient();
        $receiptPolicy = new Tests\Support\FictionalGatewayPolicy();
        $receiptMail = new Tests\Support\FictionalReceiptMail(
            $directory . '/fictional-mail-hashes.json',
            ($_GET['mail'] ?? '') !== 'accepted',
        );
        $app->delegate(Domain\Payments\Service\GatewayClient::class, static fn() => $receiptClient);
        $app->delegate(Domain\Payments\Service\GatewayPolicy::class, static fn() => $receiptPolicy);
        $app->delegate(Domain\Communications\Service\MailTransport::class, static fn() => $receiptMail);
    }
    $app->configContainer->setConfigKey('transcript', [
        'issuer_name' => 'Fictional University', 'issuer_address' => 'Fictional campus',
    ]);
    $httpUseConfiguredDocumentStorage = ($state['admission_evidence'] ?? false) === true;
    if ($httpUseConfiguredDocumentStorage) {
        require_once $root . '/tests/Support/StudentAdmissionEvidenceJourneySetup.php';
        $app->configContainer->setConfigKey('admission_documents', [
            'enabled' => true, 'scanner_reviewed' => true, 'retention_days' => 1,
            'storage' => ['default' => 'local', 'stores' => []],
        ]);
        $app->delegate(Domain\Admissions\Service\AdmissionDocumentScanner::class, static fn() =>
            new class implements Domain\Admissions\Service\AdmissionDocumentScanner {
                public function scan(#[\SensitiveParameter] string $bytes): string
                {
                    return $bytes === Tests\Support\StudentAdmissionEvidenceJourneySetup::PDF ? 'clean' : 'infected';
                }
            });
    }
    require $root . '/tests/Support/SisHttpFixture.php';
    if ($path === '/fixture/payment-workers/' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        if (($state['payment_receipts'] ?? false) !== true) {
            throw new LogicException('The fictional payment workers are unavailable.');
        }
        header('Cache-Control: private, no-store');
        header('Content-Type: application/json');
        $result = ($_GET['kind'] ?? '') === 'mail'
        ? $app->make(Domain\Payments\Service\PaymentReceiptWorker::class)->run()
        : $app->make(Domain\Payments\Service\CaptureWorker::class)->run();
        $result['mail_hashes'] = is_file($directory . '/fictional-mail-hashes.json')
        ? json_decode(
            file_get_contents($directory . '/fictional-mail-hashes.json'),
            true,
            flags: JSON_THROW_ON_ERROR
        ) : [];
        echo json_encode($result, JSON_THROW_ON_ERROR);
        return;
    }
    if ($path === '/fixture/admission-evidence-worker/' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        if (($state['admission_evidence'] ?? false) !== true) {
            throw new LogicException('The fictional document worker is unavailable.');
        }
        header('Cache-Control: private, no-store');
        header('Content-Type: application/json');
        echo json_encode(
            $app->make(Domain\Admissions\Service\AdmissionDocumentWorker::class)->run(),
            JSON_THROW_ON_ERROR
        );
        return;
    }
    if ($state['authentication']) {
        $app->delegate(Domain\Communications\Service\MailTransport::class, static fn() =>
            new class implements Domain\Communications\Service\MailTransport {
                public function assertReady(): void
                {
                    throw new LogicException('The browser fixture cannot contact mail providers.');
                }
                public function send(
                    EntityId $delivery,
                    #[\SensitiveParameter] string $recipient,
                    #[\SensitiveParameter] string $subject,
                    #[\SensitiveParameter] string $body
                ): void {
                    throw new LogicException('The browser fixture cannot send mail.');
                }
            });
        $app->delegate(Domain\Shared\Security\StudentAccess::class, static fn() =>
            new Infrastructure\Security\GateStudentAccess($app->make(Gate::class)));
        $app->router->baseMiddleware = $app->configContainer->getConfigKey('app.base_middlewares');
    } else {
        $app->router->baseMiddleware = [
            'sis.privacy', 'sis.json', 'firewall', 'csrf.token', 'csrf.protection', 'bind.request', 'php.debugbar',
        ];
        $app->delegate(Gate::class, static fn() => new class ($sis) implements Gate {
            public function __construct(private SisFixture $sis)
            {
            }
            public function can(string $permissionName, array $ruleParams = []): bool
            {
                return new Infrastructure\Persistence\Repository\SqlAccessRepository($this->sis->sql)->allows(
                    $this->sis->access->actor->value,
                    $permissionName
                );
            }
            public function current(): object|bool|null
            {
                return (object) ['user_id' => $this->sis->access->actor->value];
            }
            public function guest(): bool
            {
                return false;
            }
            public function isLoggedIn(): bool
            {
                return true;
            }
        });
        if ($state['checked_authority'] ?? false) {
            $app->delegate(Domain\Shared\Security\StudentAccess::class, static fn() =>
                new Infrastructure\Security\GateStudentAccess($app->make(Gate::class)));
        }
    }
    $request = new Qubus\Http\ServerRequest(
        $_SERVER,
        Laminas\Diactoros\normalizeUploadedFiles($_FILES),
        'http://127.0.0.1:8128' . $_SERVER['REQUEST_URI'],
        $_SERVER['REQUEST_METHOD'],
        'php://input',
        getallheaders(),
    )->withQueryParams($_GET)->withParsedBody($_POST)->withCookieParams($_COOKIE);
    $response = $app->router->match($request);
    http_response_code($response->getStatusCode());
    foreach ($response->getHeaders() as $name => $values) {
        foreach ($values as $value) {
            header($name . ': ' . $value, false);
        }
    }
    echo $response->getBody();
} catch (Throwable) {
    // A fixture error must fail the test without dumping keys, requests or student payloads.
    http_response_code(500);
    header('Content-Type: application/json');
    echo '{"error":"The isolated student fixture failed."}';
}
