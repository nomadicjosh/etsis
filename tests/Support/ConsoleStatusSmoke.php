<?php

declare(strict_types=1);

// Separate process, fictional configuration, no institutional database or .env.
require dirname(__DIR__, 2) . '/vendor/autoload.php';

$root = dirname(__DIR__, 2);
$fixture = sys_get_temp_dir() . '/etsis-console-' . bin2hex(random_bytes(6));
mkdir($fixture);
mkdir($fixture . '/config');
ini_set('session.save_path', $fixture);
foreach (glob($root . '/config/*.php') as $file) {
    copy($file, $fixture . '/config/' . basename($file));
}
foreach (['bootstrap', 'database', 'resources', 'public'] as $directory) {
    symlink($root . '/' . $directory, $fixture . '/' . $directory);
}
foreach (
    ['APP_BASE_PATH' => $fixture, 'DB_CONNECTION' => 'sqlite', 'DB_DSN' => 'sqlite::memory:',
    'APP_ENV' => 'testing', 'APP_TIMEZONE' => 'UTC',
    'APP_BASE_URL' => 'https://campus.example.invalid'] as $key => $value
) {
    $_ENV[$key] = $_SERVER[$key] = $value;
}
try {
    chdir($root);
    if (($argv[1] ?? '') === 'check-course-route') {
        $_SERVER['DOCUMENT_ROOT'] = $fixture . '/public';
        $_SERVER['SCRIPT_NAME'] = '/index.php';
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_SERVER['REQUEST_URI'] = '/sis/courses/';
        $_SERVER['CONTENT_TYPE'] = 'application/x-www-form-urlencoded';
        $_POST = ['_workspace_json' => json_encode(['code' => 'Math-101', 'title' => 'Algebra',
            'credits_milli' => 3000], JSON_THROW_ON_ERROR)];
    }
    if (
        in_array(
            ($argv[1] ?? ''),
            [
                'check-document-holds',
                'check-document-retention',
                'check-historical-finance',
                'check-primary-position',
                'check-recorded-progress',
                'check-academic-organization',
                'check-group-work-eligibility',
                'check-component-major-links',
                'check-curriculum-reports',
                'check-registered-credits',
                'check-credit-policies',
                'check-ceus',
                'check-earned-ceus',
                'check-withdrawn-ceus',
                'check-website-publications',
                'check-email-verification',
                'check-notification-email',
                'check-registration-open',
                'check-coursework-grade-policy',
                'check-curriculum-components',
                'check-enrollment-reinstatement',
                'check-waitlists',
                'check-workload-policy',
                'check-grade-certification',
                'check-support-history',
                'check-catalog-projections',
                'check-meeting-plan-history',
                'check-curriculum-projections',
                'check-program-campus',
                'check-standing-proposals',
                'check-standing-load',
                'check-person-ssn',
                'check-ssn-history',
                'check-maintenance',
                'check-notification-preferences',
                'check-transcript-updates',
                'check-standing-updates',
                'check-enrollment-updates',
                'check-enrollment-verification',
                'check-graduation',
                'check-service-fees',
                'check-internal-transfers',
                'check-moodle-grades',
                'check-student-ledger',
                'check-student-directory-privacy',
                'check-ledger-opening',
                'check-tuition',
                'check-tuition-refunds',
                'check-payment-plans',
                'check-processor-settlements',
                'check-journal-associations',
                'check-institutional-aid',
                'check-sap-appeals',
                'check-sap-coursework',
                'check-sap-policies',
                'check-sap-applicability',
                'check-sap-academic-years',
                'check-aid-eligibility',
                'check-release-year-eligibility',
                'check-pell-awards',
                'check-pell-posting',
                'check-pell-cash',
                'check-pell-program-return',
                'check-pell-return-bank',
                'check-pell-return-cod',
                'check-pell-check-void',
                'check-pell-settings',
                'check-pell-paid-revision',
                'check-pell-paid-allocation',
                'check-federal-exchanges',
                'check-pell-web-checkpoints',
                'check-pell-web-reconciliation',
                'check-pell-correction-school',
                'check-pell-correction-web',
                'check-pell-origination-rejection',
                'check-sap-outcomes',
                'check-sap-assessments',
                'check-document-storage',
                'check-operations-console',
                'check-online-meetings',
                'check-sms',
                'check-transcript-layouts',
                'check-attendance-costs',
                'check-term-need',
                'check-isir',
                'check-payer-payments',
                'check-payment-gateways',
                'check-person-photos',
                'check-course-auditing',
                'check-admission-notices',
                'check-public-event-feed',
                'check-timetable-export',
                'check-transcript-worklist',
                'check-profile-requests',
                'check-security-notice-review',
                'check-advising-retention',
                'check-portal',
                'check-admission-readiness',
                'check-admission-intake',
                'check-admission-changes',
                'check-drop-policy',
                'check-hiatus-history',
                'check-transcript-reviews',
                'check-registration-schedule',
                'check-gradebook-calculation',
                'check-grade-changes',
                'check-section-classifications',
                'check-program-classifications',
                'check-profile-command',
                'check-login-sessions',
                'check-mapped-imports',
                'check-standing',
                'check-enrollment-load',
                'check-content-publication',
                'check-announcements',
                'check-program-discovery',
                'check-prerequisite-permissions',
                'check-advising',
                'check-graduate-registration',
                'check-graduate-history',
                'check-moodle-resolution',
                'check-course-rules',
                'check-prerequisite-groups',
                'check-degree-trials',
                'check-transfer-corrections',
                'check-transcript-calculations',
                'check-report-exports',
                'check-transfer-completion-report',
                'check-institutional-dates',
                'check-student-contacts',
                'check-report-constants',
            ],
            true,
        )
    ) {
        $_SERVER['DOCUMENT_ROOT'] = $fixture . '/public';
        $_SERVER['SCRIPT_NAME'] = '/index.php';
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_SERVER['REQUEST_URI'] = '/portal/';
        $_SERVER['HTTP_HOST'] = 'campus.example.invalid';
        $_SERVER['HTTPS'] = 'on';
    }
    if (($argv[1] ?? '') === 'check-registration-throttle') {
        $_SERVER['DOCUMENT_ROOT'] = $fixture . '/public';
        $_SERVER['SCRIPT_NAME'] = '/index.php';
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_SERVER['REQUEST_URI'] = '/create/';
        $_SERVER['HTTP_HOST'] = 'campus.example.invalid';
        $_SERVER['HTTPS'] = 'on';
    }
    $app = \Codefy\Framework\Helpers\get_fresh_bootstrap();
    if (($argv[1] ?? '') === 'check-maintenance') {
        require __DIR__ . '/MaintenanceBootChecks.php';
        $status = 0;
    } elseif (($argv[1] ?? '') === 'check-early-webhook') {
        $app->bootstrapWith([\Codefy\Framework\Bootstrap\RegisterProviders::class]);
        $webhook = $app->make(\Application\Http\Controller\PaymentWebhookController::class);
        $response = $webhook->receive('{"amount_total":12345}', '');
        if ($response->getStatusCode() !== 400) {
            throw new RuntimeException('An unsigned early webhook was not rejected.');
        }
        $status = 0;
    } else {
        $kernel = $app->make(Application\Console\Kernel::class);
        if (($argv[1] ?? '') === 'check-course-route') {
            require_once __DIR__ . '/SisFixture.php';
            $sis = new SisFixture();
            $app->delegate(\Qubus\Expressive\Connection::class, static fn () => $sis->connection);
            $app->delegate(\Domain\Shared\Security\StudentAccess::class, static fn () => $sis->access);
            $kernel->bootstrap();
            // Exercise route DI, firewall, CSRF validation, privacy and debug suppression.
            $app->router->baseMiddleware = ['sis.privacy', 'sis.json', 'firewall', 'csrf.protection',
                'bind.request', 'php.debugbar'];
            $request = new \Qubus\Http\ServerRequest([], [], '/sis/courses/', 'POST')
                ->withHeader('Content-Type', 'application/x-www-form-urlencoded')
                ->withHeader('Accept', 'application/json')
                ->withHeader('X-CSRF-Token', 'fictionalcsrftoken')
                ->withAttribute(
                    \Codefy\Framework\Http\Middleware\Csrf\CsrfTokenMiddleware::CSRF_SESSION_ATTRIBUTE,
                    'fictionalcsrftoken'
                )
                ->withBody(new \Laminas\Diactoros\Stream('php://temp', 'w+'));
            $request->getBody()->write(http_build_query($_POST));
            $request->getBody()->rewind();
            $response = $app->router->match($request);
            if ($response->getStatusCode() !== 201) {
                throw new RuntimeException('Course route expected HTTP 201 JSON, received HTTP '
                    . $response->getStatusCode() . ' with ' . $response->getHeaderLine('Content-Type'));
            }
            $body = json_decode((string) $response->getBody(), true, flags: JSON_THROW_ON_ERROR);
            $course = $sis->sql->one('sis_courses', ['id' => $body['id']]);
            if (
                $course['code'] !== 'Math-101' || $course['title'] !== 'Algebra'
                || (int) $course['credits_milli'] !== 3000
            ) {
                throw new RuntimeException('Course details were not persisted.');
            }
            $status = 0;
        } elseif (($argv[1] ?? '') === 'check-registration-throttle') {
            $kernel->bootstrap();
            $app->configContainer->setConfigKey('app', ['crypto_key' => str_repeat('fictional-registration-key-', 2)]);
            $app->configContainer->setConfigKey('throttle', [
                'max_attempts' => 5, 'ttl' => 600,
                'registration' => ['max_attempts' => 1, 'ttl' => 600],
            ]);
            $middleware = new \Qubus\Routing\Route\InjectorMiddlewareResolver($app)
                ->resolve('registration.throttle');
            $calls = 0;
            $handler = new \Qubus\Routing\Handlers\CallableRequestHandler(
                static function () use (&$calls): \Psr\Http\Message\ResponseInterface {
                    $calls++;
                    return new \Laminas\Diactoros\Response\JsonResponse(['ok' => true]);
                },
            );
            $request = new \Qubus\Http\ServerRequest(
                ['REMOTE_ADDR' => '192.0.2.15'],
                [],
                'https://campus.example.invalid/create/',
                'POST',
            )
                ->withHeader('Accept', 'text/html');
            $allowed = $middleware->process($request, $handler);
            $limited = $middleware->process($request, $handler);
            if (
                $allowed->getStatusCode() !== 200 || $limited->getStatusCode() !== 429 || $calls !== 1
                || !str_contains($limited->getHeaderLine('Cache-Control'), 'private, no-store')
                || !str_contains((string) $limited->getBody(), 'Please wait before trying again')
            ) {
                throw new RuntimeException('The registration throttle alias/cache boundary did not resolve correctly.');
            }
            // Actual /create/ routing: CSRF rejects first, then the exhausted counter stops controller resolution.
            $app->router->baseMiddleware = ['sis.privacy', 'csrf.protection', 'bind.request', 'php.debugbar'];
            $routed = $request->withHeader('Accept', 'application/json')->withAttribute(
                \Codefy\Framework\Http\Middleware\Csrf\CsrfTokenMiddleware::CSRF_SESSION_ATTRIBUTE,
                'fictionalcsrftoken',
            );
            if ($app->router->match($routed)->getStatusCode() !== 403) {
                throw new RuntimeException('Public registration bypassed framework CSRF.');
            }
            $routed = $routed->withHeader('X-CSRF-Token', 'fictionalcsrftoken');
            $blocked = $app->router->match($routed);
            if (
                $blocked->getStatusCode() !== 429 || $blocked->hasHeader('phpdebugbar-id')
                || !str_contains($blocked->getHeaderLine('Cache-Control'), 'private, no-store')
            ) {
                throw new RuntimeException('The actual registration route lost its private counter guard.');
            }
            $identifier = hash_hmac(
                'sha256',
                'public-registration:' . inet_pton('192.0.2.15'),
                str_repeat('fictional-registration-key-', 2),
            );
            $app->make(\Application\Http\Security\RegistrationCounterLock::class)->run(
                $identifier,
                static function () use ($app, $routed): void {
                    $busy = $app->router->match($routed);
                    if ($busy->getStatusCode() !== 503 || $busy->getHeaderLine('Retry-After') !== '5') {
                        throw new RuntimeException('The actual registration route did not fail closed on a busy lock.');
                    }
                },
            );
            $status = 0;
        } elseif (($argv[1] ?? '') === 'check-admission-readiness') {
            $kernel->bootstrap();
            require __DIR__ . '/SisHttpFixture.php';
            require __DIR__ . '/AdmissionReadinessBootChecks.php';
            $status = 0;
        } elseif (($argv[1] ?? '') === 'check-prerequisite-groups') {
            $kernel->bootstrap();
            require __DIR__ . '/SisHttpFixture.php';
            require __DIR__ . '/PrerequisiteGroupsBootChecks.php';
            $status = 0;
        } elseif (($argv[1] ?? '') === 'check-program-classifications') {
            $kernel->bootstrap();
            require __DIR__ . '/SisHttpFixture.php';
            require __DIR__ . '/ProgramClassificationBootChecks.php';
            $status = 0;
        } elseif (($argv[1] ?? '') === 'check-prerequisite-permissions') {
            $kernel->bootstrap();
            require __DIR__ . '/SisHttpFixture.php';
            require __DIR__ . '/PrerequisitePermissionBootChecks.php';
            $status = 0;
        } elseif (($argv[1] ?? '') === 'check-announcements') {
            $kernel->bootstrap();
            require __DIR__ . '/SisHttpFixture.php';
            require __DIR__ . '/AnnouncementBootChecks.php';
            $status = 0;
        } elseif (($argv[1] ?? '') === 'check-registration-open') {
            require_once __DIR__ . '/RegistrationOpenFixture.php';
            $registrationOpenFixture = new \Tests\Support\RegistrationOpenFixture();
            $httpSis = $registrationOpenFixture->sis;
            $registrationOpenFixture->publish();
            $kernel->bootstrap();
            require __DIR__ . '/SisHttpFixture.php';
            require __DIR__ . '/RegistrationOpenBootChecks.php';
            $status = 0;
        } elseif (($argv[1] ?? '') === 'check-program-discovery') {
            $kernel->bootstrap();
            require __DIR__ . '/SisHttpFixture.php';
            require __DIR__ . '/ProgramDiscoveryBootChecks.php';
            $status = 0;
        } elseif (($argv[1] ?? '') === 'check-content-publication') {
            $kernel->bootstrap();
            require __DIR__ . '/SisHttpFixture.php';
            require __DIR__ . '/ContentPublicationBootChecks.php';
            $status = 0;
        } elseif (($argv[1] ?? '') === 'check-enrollment-load') {
            $kernel->bootstrap();
            require __DIR__ . '/SisHttpFixture.php';
            require __DIR__ . '/EnrollmentLoadBootChecks.php';
            $status = 0;
        } elseif (($argv[1] ?? '') === 'check-mapped-imports') {
            $kernel->bootstrap();
            require __DIR__ . '/SisHttpFixture.php';
            require __DIR__ . '/MappedImportBootChecks.php';
            $status = 0;
        } elseif (($argv[1] ?? '') === 'check-standing') {
            $kernel->bootstrap();
            require __DIR__ . '/SisHttpFixture.php';
            require __DIR__ . '/StandingBootChecks.php';
            $status = 0;
        } elseif (($argv[1] ?? '') === 'check-notification-email') {
            require_once __DIR__ . '/NotificationEmailFixture.php';
            $notificationFixture = new \Tests\Support\NotificationEmailFixture();
            $httpSis = $notificationFixture->sis;
            $kernel->bootstrap();
            require __DIR__ . '/SisHttpFixture.php';
            require __DIR__ . '/NotificationEmailBootChecks.php';
            $status = 0;
        } elseif (($argv[1] ?? '') === 'check-email-verification') {
            require_once __DIR__ . '/EmailVerificationFixture.php';
            $emailFixture = new \Tests\Support\EmailVerificationFixture();
            $httpSis = $emailFixture->sis;
            $kernel->bootstrap();
            require __DIR__ . '/SisHttpFixture.php';
            require __DIR__ . '/EmailVerificationBootChecks.php';
            $status = 0;
        } elseif (($argv[1] ?? '') === 'check-website-publications') {
            $kernel->bootstrap();
            require __DIR__ . '/SisHttpFixture.php';
            require __DIR__ . '/WebsitePublicationBootChecks.php';
            $status = 0;
        } elseif (in_array(($argv[1] ?? ''), ['check-earned-ceus', 'check-withdrawn-ceus'], true)) {
            $kernel->bootstrap();
            require_once __DIR__ . '/EarnedCeuFixture.php';
            $earnedFixture = new \Tests\Support\EarnedCeuFixture(
                withdrawn: ($argv[1] ?? '') === 'check-withdrawn-ceus',
            );
            $httpSis = $earnedFixture->sis;
            require __DIR__ . '/SisHttpFixture.php';
            require __DIR__ . '/EarnedCeuBootChecks.php';
            $status = 0;
        } elseif (($argv[1] ?? '') === 'check-ceus') {
            $kernel->bootstrap();
            require __DIR__ . '/SisHttpFixture.php';
            require __DIR__ . '/ContinuingEducationBootChecks.php';
            $status = 0;
        } elseif (($argv[1] ?? '') === 'check-credit-policies') {
            $kernel->bootstrap();
            require __DIR__ . '/SisHttpFixture.php';
            require __DIR__ . '/CreditPolicyBootChecks.php';
            $status = 0;
        } elseif (($argv[1] ?? '') === 'check-registered-credits') {
            $kernel->bootstrap();
            require __DIR__ . '/SisHttpFixture.php';
            require __DIR__ . '/RegisteredCreditBootChecks.php';
            $status = 0;
        } elseif (($argv[1] ?? '') === 'check-curriculum-reports') {
            $kernel->bootstrap();
            require __DIR__ . '/SisHttpFixture.php';
            require __DIR__ . '/CurriculumReportBootChecks.php';
            $status = 0;
        } elseif (($argv[1] ?? '') === 'check-component-major-links') {
            $kernel->bootstrap();
            require __DIR__ . '/SisHttpFixture.php';
            require __DIR__ . '/ComponentMajorBootChecks.php';
            $status = 0;
        } elseif (($argv[1] ?? '') === 'check-academic-organization') {
            $kernel->bootstrap();
            require __DIR__ . '/SisHttpFixture.php';
            require __DIR__ . '/AcademicOrganizationBootChecks.php';
            $status = 0;
        } elseif (($argv[1] ?? '') === 'check-curriculum-components') {
            $kernel->bootstrap();
            require __DIR__ . '/SisHttpFixture.php';
            require __DIR__ . '/CurriculumComponentBootChecks.php';
            $status = 0;
        } elseif (($argv[1] ?? '') === 'check-enrollment-reinstatement') {
            $kernel->bootstrap();
            require __DIR__ . '/SisHttpFixture.php';
            require __DIR__ . '/EnrollmentReinstatementBootChecks.php';
            $status = 0;
        } elseif (($argv[1] ?? '') === 'check-waitlists') {
            $kernel->bootstrap();
            require __DIR__ . '/SisHttpFixture.php';
            require __DIR__ . '/WaitlistBootChecks.php';
            $status = 0;
        } elseif (($argv[1] ?? '') === 'check-workload-policy') {
            $kernel->bootstrap();
            require __DIR__ . '/SisHttpFixture.php';
            require __DIR__ . '/WorkloadPolicyBootChecks.php';
            $status = 0;
        } elseif (($argv[1] ?? '') === 'check-admission-intake') {
            $kernel->bootstrap();
            require __DIR__ . '/SisHttpFixture.php';
            require __DIR__ . '/AdmissionDeferralBootChecks.php';
            require __DIR__ . '/AdmissionProgramBootChecks.php';
            require __DIR__ . '/ApplicantApplicationHistoryBootChecks.php';
            $status = 0;
        } elseif (($argv[1] ?? '') === 'check-admission-changes') {
            $kernel->bootstrap();
            require __DIR__ . '/SisHttpFixture.php';
            require __DIR__ . '/AdmissionChangeRequestBootChecks.php';
            $status = 0;
        } elseif (($argv[1] ?? '') === 'check-grade-certification') {
            $kernel->bootstrap();
            require __DIR__ . '/SisHttpFixture.php';
            require __DIR__ . '/GradeCertificationBootChecks.php';
            $status = 0;
        } elseif (($argv[1] ?? '') === 'check-support-history') {
            $kernel->bootstrap();
            require __DIR__ . '/SisHttpFixture.php';
            require __DIR__ . '/HistoryCheckBootChecks.php';
            $status = 0;
        } elseif (($argv[1] ?? '') === 'check-meeting-plan-history') {
            require __DIR__ . '/MeetingPlanHistoryBootChecks.php';
            $status = 0;
        } elseif (($argv[1] ?? '') === 'check-graduate-history') {
            require __DIR__ . '/GraduateHistoryBootChecks.php';
            $status = 0;
        } elseif (($argv[1] ?? '') === 'check-graduate-registration') {
            $kernel->bootstrap();
            require __DIR__ . '/GraduateRegistrationFixture.php';
            $graduateFixture = new \Tests\Support\GraduateRegistrationFixture();
            $httpSis = $graduateFixture->sis;
            require __DIR__ . '/SisHttpFixture.php';
            require __DIR__ . '/GraduateRegistrationBootChecks.php';
            $status = 0;
        } elseif (($argv[1] ?? '') === 'check-transcript-worklist') {
            $kernel->bootstrap();
            require __DIR__ . '/TranscriptWorklistFixture.php';
            $worklistFixture = new \Tests\Support\TranscriptWorklistFixture();
            $httpSis = $worklistFixture->transcripts->sis;
            require __DIR__ . '/SisHttpFixture.php';
            require __DIR__ . '/TranscriptWorklistBootChecks.php';
            $status = 0;
        } elseif (($argv[1] ?? '') === 'check-timetable-export') {
            $kernel->bootstrap();
            require __DIR__ . '/TimetableExportFixture.php';
            $calendarFixture = new \Tests\Support\TimetableExportFixture();
            $httpSis = $calendarFixture->school->sis;
            require __DIR__ . '/SisHttpFixture.php';
            require __DIR__ . '/TimetableExportBootChecks.php';
            $status = 0;
        } elseif (($argv[1] ?? '') === 'check-public-event-feed') {
            $kernel->bootstrap();
            require __DIR__ . '/SisHttpFixture.php';
            require __DIR__ . '/PublicEventFeedBootChecks.php';
            $status = 0;
        } elseif (($argv[1] ?? '') === 'check-admission-notices') {
            $kernel->bootstrap();
            require_once __DIR__ . '/AdmissionCaseworkFixture.php';
            require_once __DIR__ . '/CampusFixture.php';
            $admissionNotices = new \Tests\Support\AdmissionCaseworkFixture();
            $httpSis = $admissionNotices->campus->sis;
            require __DIR__ . '/SisHttpFixture.php';
            $app->delegate(
                \Domain\Communications\Service\MessageCipher::class,
                static fn() => $admissionNotices->campus->cipher
            );
            require __DIR__ . '/AdmissionNoticesBootChecks.php';
            $status = 0;
        } elseif (($argv[1] ?? '') === 'check-person-photos') {
            $kernel->bootstrap();
            require __DIR__ . '/SisHttpFixture.php';
            require __DIR__ . '/PersonPhotosBootChecks.php';
            $status = 0;
        } elseif (($argv[1] ?? '') === 'check-payment-gateways') {
            $kernel->bootstrap();
            require_once __DIR__ . '/PaymentGatewayFixture.php';
            $gatewayFixture = new \Tests\Support\PaymentGatewayFixture(false);
            $httpSis = $gatewayFixture->sis;
            require __DIR__ . '/SisHttpFixture.php';
            $app->delegate(
                \Domain\Payments\Service\GatewayClient::class,
                static fn() => $gatewayFixture->client
            );
            $app->delegate(
                \Domain\Payments\Service\GatewayPolicy::class,
                static fn() => $gatewayFixture->policy
            );
            $app->delegate(
                \Domain\Communications\Service\MessageCipher::class,
                static fn() => $gatewayFixture->campus->cipher
            );
            require __DIR__ . '/PaymentGatewayBootChecks.php';
            $status = 0;
        } elseif (($argv[1] ?? '') === 'check-isir') {
            $kernel->bootstrap();
            require_once __DIR__ . '/IsirFixture.php';
            $isirFixture = new \Tests\Support\IsirFixture();
            $isirFixture->service->receive($isirFixture::source());
            $httpSis = $isirFixture->sis;
            require __DIR__ . '/SisHttpFixture.php';
            require __DIR__ . '/IsirBootChecks.php';
            $status = 0;
        } elseif (($argv[1] ?? '') === 'check-sap-academic-years') {
            $kernel->bootstrap();
            require_once __DIR__ . '/SapAcademicYearsFixture.php';
            $academicYearsFixture = new \Tests\Support\SapAcademicYearsFixture();
            $httpSis = $academicYearsFixture->sap->aid->g->sis;
            require __DIR__ . '/SisHttpFixture.php';
            require __DIR__ . '/SapAcademicYearsBootChecks.php';
            $status = 0;
        } elseif (($argv[1] ?? '') === 'check-sap-applicability') {
            $kernel->bootstrap();
            require_once __DIR__ . '/SapApplicabilityFixture.php';
            $applicabilityFixture = new \Tests\Support\SapApplicabilityFixture();
            $applicabilityCohort = $applicabilityFixture->cohort();
            $applicabilityLoad = $applicabilityFixture->load();
            $httpSis = $applicabilityFixture->f->sap->aid->g->sis;
            require __DIR__ . '/SisHttpFixture.php';
            require __DIR__ . '/SapApplicabilityBootChecks.php';
            $status = 0;
        } elseif (($argv[1] ?? '') === 'check-sap-policies') {
            $kernel->bootstrap();
            require_once __DIR__ . '/SapPolicyFixture.php';
            $policyFixture = new \Tests\Support\SapPolicyFixture();
            $httpSis = $policyFixture->sap->aid->g->sis;
            require __DIR__ . '/SisHttpFixture.php';
            require __DIR__ . '/SapPolicyBootChecks.php';
            $status = 0;
        } elseif (($argv[1] ?? '') === 'check-sap-coursework') {
            $kernel->bootstrap();
            require_once __DIR__ . '/SapCourseworkFixture.php';
            $courseworkFixture = new \Tests\Support\SapCourseworkFixture();
            $httpSis = $courseworkFixture->sap->aid->g->sis;
            require __DIR__ . '/SisHttpFixture.php';
            require __DIR__ . '/SapCourseworkBootChecks.php';
            $status = 0;
        } elseif (($argv[1] ?? '') === 'check-sap-appeals') {
            $kernel->bootstrap();
            require_once __DIR__ . '/SapAppealFixture.php';
            $appealFixture = new \Tests\Support\SapAppealFixture();
            $httpSis = $appealFixture->outcomes->sap->aid->g->sis;
            require __DIR__ . '/SisHttpFixture.php';
            require __DIR__ . '/SapAppealBootChecks.php';
            $status = 0;
        } elseif (($argv[1] ?? '') === 'check-pell-check-void') {
            $kernel->bootstrap();
            require_once __DIR__ . '/PellCashCheckVoidFixture.php';
            $checkVoidFixture = new \Tests\Support\PellCashCheckVoidFixture();
            $httpSis = $checkVoidFixture->recovery->f->posting->p->f->sap->sap->aid->g->sis;
            require __DIR__ . '/SisHttpFixture.php';
            $app->delegate(
                \Domain\Aid\Service\PellInstitutionPolicy::class,
                static fn() => $checkVoidFixture->recovery->f->posting->p->institution
            );
            require __DIR__ . '/PellCashCheckVoidBootChecks.php';
            $status = 0;
        } elseif (($argv[1] ?? '') === 'check-pell-return-cod') {
            $kernel->bootstrap();
            require_once __DIR__ . '/PellReturnCodFixture.php';
            $returnCodFixture = new \Tests\Support\PellReturnCodFixture(false);
            $httpSis = $returnCodFixture->reports->exchange->f->sis;
            require __DIR__ . '/SisHttpFixture.php';
            $app->delegate(
                \Domain\Aid\Service\PellInstitutionPolicy::class,
                static fn() => $returnCodFixture->reports->posting->p->institution
            );
            require __DIR__ . '/PellReturnCodBootChecks.php';
            $returnCodFixture->reports->exchange->close();
            $status = 0;
        } elseif (($argv[1] ?? '') === 'check-pell-return-bank') {
            $kernel->bootstrap();
            require_once __DIR__ . '/PellReturnBankFixture.php';
            $returnBankFixture = new \Tests\Support\PellReturnBankFixture();
            $httpSis = $returnBankFixture->returns->bank->f->posting->p->f->sap->sap->aid->g->sis;
            require __DIR__ . '/SisHttpFixture.php';
            $app->delegate(
                \Domain\Aid\Service\PellInstitutionPolicy::class,
                static fn() => $returnBankFixture->returns->bank->f->posting->p->institution
            );
            require __DIR__ . '/PellReturnBankBootChecks.php';
            $status = 0;
        } elseif (($argv[1] ?? '') === 'check-pell-program-return') {
            $kernel->bootstrap();
            require_once __DIR__ . '/PellCashProgramReturnFixture.php';
            $programReturnFixture = new \Tests\Support\PellCashProgramReturnFixture();
            $httpSis = $programReturnFixture->bank->f->posting->p->f->sap->sap->aid->g->sis;
            require __DIR__ . '/SisHttpFixture.php';
            $app->delegate(
                \Domain\Aid\Service\PellInstitutionPolicy::class,
                static fn() => $programReturnFixture->bank->f->posting->p->institution
            );
            require __DIR__ . '/PellCashProgramReturnBootChecks.php';
            $status = 0;
        } elseif (($argv[1] ?? '') === 'check-pell-cash') {
            $kernel->bootstrap();
            require_once __DIR__ . '/PellCashPaymentFixture.php';
            $pellCashFixture = new \Tests\Support\PellCashPaymentFixture();
            $httpSis = $pellCashFixture->posting->p->f->sap->sap->aid->g->sis;
            require __DIR__ . '/SisHttpFixture.php';
            $app->delegate(
                \Domain\Aid\Service\PellInstitutionPolicy::class,
                static fn() => $pellCashFixture->posting->p->institution
            );
            require __DIR__ . '/PellCashBootChecks.php';
            $status = 0;
        } elseif (($argv[1] ?? '') === 'check-pell-posting') {
            $kernel->bootstrap();
            require_once __DIR__ . '/PellPostingFixture.php';
            $pellPostingFixture = new \Tests\Support\PellPostingFixture();
            $httpSis = $pellPostingFixture->p->f->sap->sap->aid->g->sis;
            require __DIR__ . '/SisHttpFixture.php';
            $app->delegate(
                \Domain\Aid\Service\PellInstitutionPolicy::class,
                static fn() => $pellPostingFixture->p->institution
            );
            require __DIR__ . '/PellPostingBootChecks.php';
            $status = 0;
        } elseif (($argv[1] ?? '') === 'check-pell-origination-rejection') {
            $kernel->bootstrap();
            require_once __DIR__ . '/PellOriginationRejectionFixture.php';
            $rejectionFixture = new \Tests\Support\PellOriginationRejectionFixture('student');
            $federalExchangeFixture = $rejectionFixture->exchange;
            $httpSis = $federalExchangeFixture->f->sis;
            require __DIR__ . '/SisHttpFixture.php';
            $app->delegate(
                \Domain\Aid\Service\PellInstitutionPolicy::class,
                static fn() => $federalExchangeFixture->f->pell->institution
            );
            $app->delegate(
                \Domain\Aid\Service\FederalFileStorage::class,
                static fn() => $federalExchangeFixture->files
            );
            try {
                require __DIR__ . '/PellOriginationRejectionBootChecks.php';
            } finally {
                $federalExchangeFixture->close();
            }
            $status = 0;
        } elseif (in_array(($argv[1] ?? ''), ['check-pell-correction-school', 'check-pell-correction-web'], true)) {
            $kernel->bootstrap();
            require_once __DIR__ . '/PellCorrectionFixture.php';
            $correctionFixture = new \Tests\Support\PellCorrectionFixture($argv[1] === 'check-pell-correction-web');
            $federalExchangeFixture = $correctionFixture->return->reports->exchange;
            $httpSis = $federalExchangeFixture->f->sis;
            require __DIR__ . '/SisHttpFixture.php';
            $app->delegate(
                \Domain\Aid\Service\PellInstitutionPolicy::class,
                static fn() => $federalExchangeFixture->f->pell->institution
            );
            $app->delegate(
                \Domain\Aid\Service\FederalFileStorage::class,
                static fn() => $federalExchangeFixture->files
            );
            try {
                require __DIR__ . '/PellCorrectionBootChecks.php';
            } finally {
                $federalExchangeFixture->close();
            }
            $status = 0;
        } elseif (($argv[1] ?? '') === 'check-pell-web-reconciliation') {
            $kernel->bootstrap();
            require_once __DIR__ . '/PellReturnCodFixture.php';
            require_once __DIR__ . '/PellWebCheckpointFixture.php';
            $returnCodFixture = new \Tests\Support\PellReturnCodFixture(reported: false, zeroNet: true);
            $federalExchangeFixture = $returnCodFixture->reports->exchange;
            $httpSis = $federalExchangeFixture->f->sis;
            require __DIR__ . '/SisHttpFixture.php';
            $app->delegate(
                \Domain\Aid\Service\PellInstitutionPolicy::class,
                static fn() => $federalExchangeFixture->f->pell->institution
            );
            $app->delegate(
                \Domain\Aid\Service\FederalFileStorage::class,
                static fn() => $federalExchangeFixture->files
            );
            try {
                require __DIR__ . '/PellWebReconciliationBootChecks.php';
            } finally {
                $federalExchangeFixture->close();
            }
            $status = 0;
        } elseif (($argv[1] ?? '') === 'check-pell-web-checkpoints') {
            $kernel->bootstrap();
            require_once __DIR__ . '/PellWebCheckpointFixture.php';
            $webCheckpointFixture = new \Tests\Support\PellWebCheckpointFixture(schemaVersion: $argv[2] ?? '5.0d');
            $federalExchangeFixture = $webCheckpointFixture->exchange;
            $httpSis = $federalExchangeFixture->f->sis;
            require __DIR__ . '/SisHttpFixture.php';
            $app->delegate(
                \Domain\Aid\Service\PellInstitutionPolicy::class,
                static fn() => $federalExchangeFixture->f->pell->institution
            );
            $app->delegate(
                \Domain\Aid\Service\FederalFileStorage::class,
                static fn() => $federalExchangeFixture->files
            );
            try {
                require __DIR__ . '/PellWebCheckpointBootChecks.php';
            } finally {
                $federalExchangeFixture->close();
            }
            $status = 0;
        } elseif (($argv[1] ?? '') === 'check-federal-exchanges') {
            $kernel->bootstrap();
            require_once __DIR__ . '/FederalExchangeFixture.php';
            $federalExchangeFixture = new \Tests\Support\FederalExchangeFixture();
            $httpSis = $federalExchangeFixture->f->sis;
            require __DIR__ . '/SisHttpFixture.php';
            $app->delegate(
                \Domain\Aid\Service\PellInstitutionPolicy::class,
                static fn() => $federalExchangeFixture->f->pell->institution
            );
            $app->delegate(
                \Domain\Aid\Service\FederalFileStorage::class,
                static fn() => $federalExchangeFixture->files
            );
            try {
                require __DIR__ . '/FederalExchangeBootChecks.php';
            } finally {
                $federalExchangeFixture->close();
            }
            $status = 0;
        } elseif (in_array(($argv[1] ?? ''), ['check-pell-paid-revision', 'check-pell-paid-allocation'], true)) {
            $kernel->bootstrap();
            require_once __DIR__ . '/PellPaidRevisionFixture.php';
            $paidRevisionFixture = new \Tests\Support\PellPaidRevisionFixture();
            if ($argv[1] === 'check-pell-paid-allocation') {
                $paidRevisionContext = $paidRevisionFixture->context();
                $paidRevisionInput = $paidRevisionFixture->input($paidRevisionContext);
                $paidRevisionFixture->confirm($paidRevisionFixture->review(
                    $paidRevisionInput,
                    $paidRevisionContext['version']
                ), $paidRevisionInput, $paidRevisionContext['version']);
            }
            $httpSis = $paidRevisionFixture->posting->p->f->sap->sap->aid->g->sis;
            require __DIR__ . '/SisHttpFixture.php';
            $app->delegate(
                \Domain\Aid\Service\PellInstitutionPolicy::class,
                static fn() => $paidRevisionFixture->posting->p->institution
            );
            if ($argv[1] === 'check-pell-paid-allocation') {
                require __DIR__ . '/PellPaidAllocationBootChecks.php';
            } else {
                require __DIR__ . '/PellPaidRevisionBootChecks.php';
            }
            $status = 0;
        } elseif (($argv[1] ?? '') === 'check-pell-settings') {
            $kernel->bootstrap();
            require_once __DIR__ . '/PellSettingsFixture.php';
            $pellSettingsFixture = new \Tests\Support\PellSettingsFixture();
            $httpSis = $pellSettingsFixture->sis;
            require __DIR__ . '/SisHttpFixture.php';
            require __DIR__ . '/PellSettingsBootChecks.php';
            $status = 0;
        } elseif (($argv[1] ?? '') === 'check-pell-awards') {
            $kernel->bootstrap();
            require_once __DIR__ . '/PellAwardFixture.php';
            $pellAwardFixture = new \Tests\Support\PellAwardFixture();
            $httpSis = $pellAwardFixture->f->sap->sap->aid->g->sis;
            require __DIR__ . '/SisHttpFixture.php';
            $app->delegate(
                \Domain\Aid\Service\PellInstitutionPolicy::class,
                static fn() => $pellAwardFixture->institution
            );
            require __DIR__ . '/PellAwardBootChecks.php';
            $status = 0;
        } elseif (($argv[1] ?? '') === 'check-release-year-eligibility') {
            $kernel->bootstrap();
            require_once __DIR__ . '/ReleaseYearEligibilityFixture.php';
            $releaseFixture = new \Tests\Support\ReleaseYearEligibilityFixture();
            $httpSis = $releaseFixture->f->sap->sap->aid->g->sis;
            require __DIR__ . '/SisHttpFixture.php';
            require __DIR__ . '/ReleaseYearEligibilityBootChecks.php';
            $status = 0;
        } elseif (($argv[1] ?? '') === 'check-aid-eligibility') {
            $kernel->bootstrap();
            require_once __DIR__ . '/EligibilityFixture.php';
            $eligibilityFixture = new \Tests\Support\EligibilityFixture();
            $httpSis = $eligibilityFixture->sap->sap->aid->g->sis;
            require __DIR__ . '/SisHttpFixture.php';
            require __DIR__ . '/EligibilityBootChecks.php';
            $status = 0;
        } elseif (($argv[1] ?? '') === 'check-sap-outcomes') {
            $kernel->bootstrap();
            require_once __DIR__ . '/SapOutcomeFixture.php';
            $outcomeFixture = new \Tests\Support\SapOutcomeFixture();
            $httpSis = $outcomeFixture->sap->aid->g->sis;
            require __DIR__ . '/SisHttpFixture.php';
            require __DIR__ . '/SapOutcomeBootChecks.php';
            $status = 0;
        } elseif (($argv[1] ?? '') === 'check-sap-assessments') {
            $kernel->bootstrap();
            require_once __DIR__ . '/SapAssessmentFixture.php';
            $sapFixture = new \Tests\Support\SapAssessmentFixture();
            $httpSis = $sapFixture->aid->g->sis;
            require __DIR__ . '/SisHttpFixture.php';
            require __DIR__ . '/SapAssessmentBootChecks.php';
            $status = 0;
        } elseif (($argv[1] ?? '') === 'check-term-need') {
            $kernel->bootstrap();
            require_once __DIR__ . '/TermNeedFixture.php';
            $needFixture = new \Tests\Support\TermNeedFixture();
            $httpSis = $needFixture->cost->aid->g->sis;
            require __DIR__ . '/SisHttpFixture.php';
            require __DIR__ . '/TermNeedBootChecks.php';
            $status = 0;
        } elseif (($argv[1] ?? '') === 'check-document-storage') {
            $kernel->bootstrap();
            require_once __DIR__ . '/CampusFixture.php';
            require_once __DIR__ . '/AdmissionCaseworkFixture.php';
            $cloudDocuments = new \Tests\Support\AdmissionCaseworkFixture();
            $httpSis = $cloudDocuments->campus->sis;
            $httpUseConfiguredDocumentStorage = true;
            require __DIR__ . '/SisHttpFixture.php';
            require __DIR__ . '/S3DocumentBootChecks.php';
            $status = 0;
        } elseif (($argv[1] ?? '') === 'check-sms') {
            $kernel->bootstrap();
            require_once __DIR__ . '/SmsFixture.php';
            $smsFixture = new \Tests\Support\SmsFixture();
            $httpSis = $smsFixture->sis;
            require __DIR__ . '/SisHttpFixture.php';
            require __DIR__ . '/SmsBootChecks.php';
            $status = 0;
        } elseif (($argv[1] ?? '') === 'check-online-meetings') {
            $kernel->bootstrap();
            require_once __DIR__ . '/OnlineMeetingsFixture.php';
            $onlineFixture = new \Tests\Support\OnlineMeetingsFixture();
            $httpSis = $onlineFixture->school->sis;
            require __DIR__ . '/SisHttpFixture.php';
            require __DIR__ . '/OnlineMeetingsBootChecks.php';
            $status = 0;
        } elseif (($argv[1] ?? '') === 'check-operations-console') {
            $kernel->bootstrap();
            require_once __DIR__ . '/ConsoleOperationsFixture.php';
            $operationsFixture = new \Tests\Support\ConsoleOperationsFixture();
            try {
                $httpSis = $operationsFixture->sis;
                $httpUseConfiguredDocumentStorage = true;
                require __DIR__ . '/SisHttpFixture.php';
                require __DIR__ . '/OperationsConsoleBootChecks.php';
                $status = 0;
            } finally {
                $operationsFixture->cleanup();
            }
        } elseif (($argv[1] ?? '') === 'check-transcript-layouts') {
            $kernel->bootstrap();
            require_once __DIR__ . '/TranscriptFixture.php';
            $designTranscripts = new TranscriptFixture();
            $httpSis = $designTranscripts->sis;
            require __DIR__ . '/SisHttpFixture.php';
            require __DIR__ . '/TranscriptDesignBootChecks.php';
            $status = 0;
        } elseif (($argv[1] ?? '') === 'check-attendance-costs') {
            $kernel->bootstrap();
            require_once __DIR__ . '/AttendanceBudgetFixture.php';
            $costFixture = new \Tests\Support\AttendanceBudgetFixture();
            $httpSis = $costFixture->aid->g->sis;
            require __DIR__ . '/SisHttpFixture.php';
            require __DIR__ . '/AttendanceBudgetBootChecks.php';
            $status = 0;
        } elseif (($argv[1] ?? '') === 'check-institutional-aid') {
            $kernel->bootstrap();
            require_once __DIR__ . '/AidFixture.php';
            $aidFixture = new \Tests\Support\AidFixture();
            $httpSis = $aidFixture->g->sis;
            require __DIR__ . '/SisHttpFixture.php';
            require __DIR__ . '/AidBootChecks.php';
            $status = 0;
        } elseif (($argv[1] ?? '') === 'check-journal-associations') {
            $kernel->bootstrap();
            require_once __DIR__ . '/JournalAssociationFixture.php';
            $associationFixture = new \Tests\Support\JournalAssociationFixture();
            $httpSis = $associationFixture->f->g->sis;
            require __DIR__ . '/SisHttpFixture.php';
            $app->delegate(
                \Domain\Payments\Service\SettlementGateway::class,
                static fn() => $associationFixture->f->provider
            );
            $app->delegate(
                \Domain\Payments\Service\GatewayPolicy::class,
                static fn() => $associationFixture->f->g->policy
            );
            $app->delegate(
                \Domain\Communications\Service\MessageCipher::class,
                static fn() => $associationFixture->f->g->campus->cipher
            );
            require __DIR__ . '/JournalAssociationBootChecks.php';
            $status = 0;
        } elseif (($argv[1] ?? '') === 'check-processor-settlements') {
            $kernel->bootstrap();
            require_once __DIR__ . '/ProcessorStatementFixture.php';
            $statementFixture = new \Tests\Support\ProcessorStatementFixture();
            $settlementFixture = $statementFixture->f;
            $httpSis = $settlementFixture->g->sis;
            require __DIR__ . '/SisHttpFixture.php';
            $app->delegate(
                \Domain\Payments\Service\SettlementGateway::class,
                static fn() => $settlementFixture->provider
            );
            $app->delegate(
                \Domain\Payments\Service\ProcessorStatementGateway::class,
                static fn() => $statementFixture->provider
            );
            $app->delegate(
                \Domain\Payments\Service\GatewayPolicy::class,
                static fn() => $settlementFixture->g->policy
            );
            $app->delegate(
                \Domain\Communications\Service\MessageCipher::class,
                static fn() => $settlementFixture->g->campus->cipher
            );
            require __DIR__ . '/ProcessorStatementBootChecks.php';
            $sourceCorrection = $settlementFixture->service->reviewCorrection(
                \Domain\Payments\ValueObject\SettlementSchema::id($settlementFixture->source),
                1,
                '2026-08-10',
                'Fictional reset for independent HTTP acceptance.'
            );
            $settlementFixture->service->confirm($sourceCorrection['review_token']);
            require __DIR__ . '/SettlementBootChecks.php';
            $status = 0;
        } elseif (($argv[1] ?? '') === 'check-payer-payments') {
            $kernel->bootstrap();
            require_once __DIR__ . '/PaymentGatewayFixture.php';
            $payerFixture = new \Tests\Support\PaymentGatewayFixture();
            $httpSis = $payerFixture->sis;
            require __DIR__ . '/SisHttpFixture.php';
            require __DIR__ . '/PayerPaymentBootChecks.php';
            $status = 0;
        } elseif (($argv[1] ?? '') === 'check-payment-plans') {
            $kernel->bootstrap();
            require_once __DIR__ . '/PaymentGatewayFixture.php';
            $tuitionFixture = new \Tests\Support\PaymentGatewayFixture();
            $httpSis = $tuitionFixture->sis;
            require __DIR__ . '/SisHttpFixture.php';
            require __DIR__ . '/PaymentPlanBootChecks.php';
            $status = 0;
        } elseif (($argv[1] ?? '') === 'check-tuition-refunds') {
            $kernel->bootstrap();
            require_once __DIR__ . '/PaymentGatewayFixture.php';
            $tuitionFixture = new \Tests\Support\PaymentGatewayFixture();
            $httpSis = $tuitionFixture->sis;
            require __DIR__ . '/SisHttpFixture.php';
            require __DIR__ . '/TuitionRefundBootChecks.php';
            $status = 0;
        } elseif (($argv[1] ?? '') === 'check-tuition') {
            $kernel->bootstrap();
            require_once __DIR__ . '/PaymentGatewayFixture.php';
            $tuitionFixture = new \Tests\Support\PaymentGatewayFixture();
            $httpSis = $tuitionFixture->sis;
            require __DIR__ . '/SisHttpFixture.php';
            require __DIR__ . '/TuitionBootChecks.php';
            $status = 0;
        } elseif (($argv[1] ?? '') === 'check-ledger-opening') {
            $kernel->bootstrap();
            require __DIR__ . '/SisHttpFixture.php';
            require __DIR__ . '/OpeningPositionBootChecks.php';
            $status = 0;
        } elseif (($argv[1] ?? '') === 'check-student-directory-privacy') {
            $kernel->bootstrap();
            require __DIR__ . '/SisHttpFixture.php';
            require __DIR__ . '/StudentDirectoryPrivacyBootChecks.php';
            $status = 0;
        } elseif (($argv[1] ?? '') === 'check-student-ledger') {
            $kernel->bootstrap();
            require __DIR__ . '/SisHttpFixture.php';
            require __DIR__ . '/StudentLedgerBootChecks.php';
            $status = 0;
        } elseif (($argv[1] ?? '') === 'check-moodle-grades') {
            $kernel->bootstrap();
            require_once __DIR__ . '/MoodleGradeImportFixture.php';
            $moodleGradeFixture = new \Tests\Support\MoodleGradeImportFixture();
            $httpSis = $moodleGradeFixture->sis;
            require __DIR__ . '/SisHttpFixture.php';
            $app->configContainer->setConfigKey('moodle', ['enabled' => true,
                'grade_import_mode' => 'reviewed_final', 'sync_actor' => $sis->access->actor->value]);
            $app->delegate(
                \Domain\Lms\Service\MoodleGradeGateway::class,
                static fn() => $moodleGradeFixture->remote
            );
            require __DIR__ . '/MoodleGradeImportBootChecks.php';
            $status = 0;
        } elseif (($argv[1] ?? '') === 'check-internal-transfers') {
            $kernel->bootstrap();
            require_once __DIR__ . '/GraduationFixture.php';
            $internalFixture = new \Tests\Support\GraduationFixture();
            $internalFixture->confirm($internalFixture->review());
            $internalFixture->confirm($internalFixture->review('confer'));
            $httpSis = $internalFixture->sis;
            require __DIR__ . '/SisHttpFixture.php';
            require __DIR__ . '/InternalTransferBootChecks.php';
            $status = 0;
        } elseif (($argv[1] ?? '') === 'check-service-fees') {
            $kernel->bootstrap();
            require __DIR__ . '/SisHttpFixture.php';
            require __DIR__ . '/ServiceFeesBootChecks.php';
            $status = 0;
        } elseif (($argv[1] ?? '') === 'check-graduation') {
            $kernel->bootstrap();
            require_once __DIR__ . '/GraduationFixture.php';
            $graduationFixture = new \Tests\Support\GraduationFixture();
            $httpSis = $graduationFixture->sis;
            require __DIR__ . '/SisHttpFixture.php';
            require __DIR__ . '/GraduationBootChecks.php';
            $status = 0;
        } elseif (($argv[1] ?? '') === 'check-course-auditing') {
            $kernel->bootstrap();
            require __DIR__ . '/SisHttpFixture.php';
            require __DIR__ . '/CourseAuditingBootChecks.php';
            $status = 0;
        } elseif (($argv[1] ?? '') === 'check-enrollment-updates') {
            $kernel->bootstrap();
            require __DIR__ . '/SisHttpFixture.php';
            require __DIR__ . '/EnrollmentUpdatesBootChecks.php';
            $status = 0;
        } elseif (($argv[1] ?? '') === 'check-enrollment-verification') {
            $kernel->bootstrap();
            require __DIR__ . '/SisHttpFixture.php';
            require __DIR__ . '/EnrollmentVerificationBootChecks.php';
            $status = 0;
        } elseif (($argv[1] ?? '') === 'check-standing-updates') {
            $kernel->bootstrap();
            require __DIR__ . '/SisHttpFixture.php';
            require __DIR__ . '/StandingUpdatesBootChecks.php';
            $status = 0;
        } elseif (($argv[1] ?? '') === 'check-transcript-updates') {
            $kernel->bootstrap();
            require __DIR__ . '/SisHttpFixture.php';
            require __DIR__ . '/TranscriptUpdatesBootChecks.php';
            $status = 0;
        } elseif (($argv[1] ?? '') === 'check-notification-preferences') {
            $kernel->bootstrap();
            require __DIR__ . '/SisHttpFixture.php';
            require __DIR__ . '/NotificationPreferencesBootChecks.php';
            $status = 0;
        } elseif (($argv[1] ?? '') === 'check-advising') {
            $kernel->bootstrap();
            require __DIR__ . '/SisHttpFixture.php';
            require __DIR__ . '/AdvisingBootChecks.php';
            $status = 0;
        } elseif (($argv[1] ?? '') === 'check-section-classifications') {
            $kernel->bootstrap();
            require __DIR__ . '/SisHttpFixture.php';
            require __DIR__ . '/SectionClassificationBootChecks.php';
            $status = 0;
        } elseif (($argv[1] ?? '') === 'check-transcript-calculations') {
            $kernel->bootstrap();
            require __DIR__ . '/SisHttpFixture.php';
            require __DIR__ . '/TranscriptCalculationBootChecks.php';
            $status = 0;
        } elseif (($argv[1] ?? '') === 'check-transfer-corrections') {
            $kernel->bootstrap();
            require __DIR__ . '/SisHttpFixture.php';
            require __DIR__ . '/TransferCorrectionBootChecks.php';
            $status = 0;
        } elseif (($argv[1] ?? '') === 'check-grade-changes') {
            $kernel->bootstrap();
            require __DIR__ . '/SisHttpFixture.php';
            require __DIR__ . '/GradeChangeBootChecks.php';
            $status = 0;
        } elseif (($argv[1] ?? '') === 'check-historical-finance') {
            $kernel->bootstrap();
            require __DIR__ . '/HistoricalFinanceBootChecks.php';
            $status = 0;
        } elseif (($argv[1] ?? '') === 'check-document-retention') {
            $kernel->bootstrap();
            require __DIR__ . '/AdmissionRetentionBootChecks.php';
            $status = 0;
        } elseif (($argv[1] ?? '') === 'check-document-holds') {
            $kernel->bootstrap();
            require __DIR__ . '/AdmissionDocumentHoldBootChecks.php';
            $status = 0;
        } elseif (($argv[1] ?? '') === 'check-primary-position') {
            $kernel->bootstrap();
            require __DIR__ . '/PrimaryPositionBootChecks.php';
            $status = 0;
        } elseif (($argv[1] ?? '') === 'check-recorded-progress') {
            $kernel->bootstrap();
            require __DIR__ . '/RecordedProgressBootChecks.php';
            $status = 0;
        } elseif (($argv[1] ?? '') === 'check-group-work-eligibility') {
            $kernel->bootstrap();
            require __DIR__ . '/SisHttpFixture.php';
            require __DIR__ . '/GroupWorkEligibilityBootChecks.php';
            $status = 0;
        } elseif (($argv[1] ?? '') === 'check-coursework-grade-policy') {
            $kernel->bootstrap();
            require __DIR__ . '/SisHttpFixture.php';
            require __DIR__ . '/CourseworkGradePolicyBootChecks.php';
            $status = 0;
        } elseif (($argv[1] ?? '') === 'check-gradebook-calculation') {
            $kernel->bootstrap();
            require __DIR__ . '/SisHttpFixture.php';
            require __DIR__ . '/GradebookCalculationBootChecks.php';
            $status = 0;
        } elseif (($argv[1] ?? '') === 'check-registration-schedule') {
            $kernel->bootstrap();
            require __DIR__ . '/SisHttpFixture.php';
            require __DIR__ . '/RegistrationScheduleBootChecks.php';
            $status = 0;
        } elseif (($argv[1] ?? '') === 'check-transcript-reviews') {
            $kernel->bootstrap();
            require __DIR__ . '/SisHttpFixture.php';
            require __DIR__ . '/TranscriptReviewBootChecks.php';
            $status = 0;
        } elseif (($argv[1] ?? '') === 'check-hiatus-history') {
            $kernel->bootstrap();
            require __DIR__ . '/SisHttpFixture.php';
            require __DIR__ . '/HiatusHistoryBootChecks.php';
            $status = 0;
        } elseif (($argv[1] ?? '') === 'check-drop-policy') {
            $kernel->bootstrap();
            require __DIR__ . '/SisHttpFixture.php';
            require __DIR__ . '/DropPolicyBootChecks.php';
            $status = 0;
        } elseif (($argv[1] ?? '') === 'check-portal') {
            $kernel->bootstrap();
            require __DIR__ . '/PortalBootChecks.php';
            $status = 0;
        } elseif (($argv[1] ?? '') === 'check-profile-command') {
            $kernel->bootstrap();
            require __DIR__ . '/ProfileCommandBootChecks.php';
            $status = 0;
        } elseif (($argv[1] ?? '') === 'check-login-sessions') {
            require __DIR__ . '/LoginSessionBootChecks.php';
            $status = 0;
        } elseif (($argv[1] ?? '') === 'check-moodle-resolution') {
            require __DIR__ . '/MoodleResolutionBootChecks.php';
            $status = 0;
        } elseif (($argv[1] ?? '') === 'check-advising-retention') {
            $kernel->bootstrap();
            require __DIR__ . '/AdvisingRetentionBootChecks.php';
            $status = 0;
        } elseif (($argv[1] ?? '') === 'check-security-notice-review') {
            $kernel->bootstrap();
            require __DIR__ . '/SecurityNoticeReviewBootChecks.php';
            $status = 0;
        } elseif (($argv[1] ?? '') === 'check-profile-requests') {
            $kernel->bootstrap();
            require __DIR__ . '/ProfileRequestsBootChecks.php';
            $status = 0;
        } elseif (($argv[1] ?? '') === 'check-employment-projections') {
            require __DIR__ . '/EmploymentProjectionBootChecks.php';
            $status = 0;
        } elseif (($argv[1] ?? '') === 'check-waitlist-projections') {
            require __DIR__ . '/WaitlistProjectionBootChecks.php';
            $status = 0;
        } elseif (($argv[1] ?? '') === 'check-history-recovery') {
            $kernel->bootstrap();
            require __DIR__ . '/SisHttpFixture.php';
            require __DIR__ . '/HistoryRecoveryBootChecks.php';
            $status = 0;
        } elseif (($argv[1] ?? '') === 'check-account-recovery') {
            require __DIR__ . '/AccountRecoveryBootChecks.php';
            $status = 0;
        } elseif (($argv[1] ?? '') === 'check-standing-proposals') {
            require __DIR__ . '/StandingProposalBootChecks.php';
            $status = 0;
        } elseif (($argv[1] ?? '') === 'check-standing-load') {
            $kernel->bootstrap();
            require __DIR__ . '/StandingLoadBootChecks.php';
            $status = 0;
        } elseif (($argv[1] ?? '') === 'check-program-campus') {
            require __DIR__ . '/ProgramCampusBootChecks.php';
            $status = 0;
        } elseif (($argv[1] ?? '') === 'check-curriculum-projections') {
            require __DIR__ . '/CurriculumProjectionBootChecks.php';
            $status = 0;
        } elseif (($argv[1] ?? '') === 'check-catalog-projections') {
            require __DIR__ . '/CatalogProjectionBootChecks.php';
            $status = 0;
        } elseif (($argv[1] ?? '') === 'check-student-decision-projections') {
            require __DIR__ . '/StudentDecisionProjectionBootChecks.php';
            $status = 0;
        } elseif (($argv[1] ?? '') === 'check-application-projections') {
            require __DIR__ . '/ApplicationProjectionBootChecks.php';
            $status = 0;
        } elseif (($argv[1] ?? '') === 'check-ssn-history') {
            require __DIR__ . '/PersonSsnHistoryBootChecks.php';
            $status = 0;
        } elseif (($argv[1] ?? '') === 'check-person-ssn') {
            $kernel->bootstrap();
            require __DIR__ . '/PersonSsnBootChecks.php';
            $status = 0;
        } elseif (($argv[1] ?? '') === 'check-person-projections') {
            require __DIR__ . '/PersonProjectionBootChecks.php';
            $status = 0;
        } elseif (
            in_array(
                $argv[1] ?? '',
                ['check-history-verification', 'check-account-projections', 'check-academic-projections'],
                true,
            )
        ) {
            require __DIR__ . '/HistoryVerificationBootChecks.php';
            $status = 0;
        } elseif (($argv[1] ?? '') === 'check-backups') {
            require __DIR__ . '/BackupBootChecks.php';
            $status = 0;
        } elseif (($argv[1] ?? '') === 'check-history-anchor') {
            require __DIR__ . '/HistoryAnchorBootChecks.php';
            $status = 0;
        } elseif (($argv[1] ?? '') === 'check-transcript-artifacts') {
            require __DIR__ . '/TranscriptArtifactBootChecks.php';
            $status = 0;
        } elseif (($argv[1] ?? '') === 'check-degree-trials') {
            require __DIR__ . '/DraftDegreeAuditBootChecks.php';
            $status = 0;
        } elseif (($argv[1] ?? '') === 'check-course-rules') {
            require __DIR__ . '/CourseRuleBootChecks.php';
            $status = 0;
        } elseif (($argv[1] ?? '') === 'check-report-exports') {
            $kernel->bootstrap();
            require __DIR__ . '/SisHttpFixture.php';
            require __DIR__ . '/ReportExportBootChecks.php';
            $status = 0;
        } elseif (($argv[1] ?? '') === 'check-report-constants') {
            $kernel->bootstrap();
            require __DIR__ . '/SisHttpFixture.php';
            require __DIR__ . '/ReportConstantBootChecks.php';
            $status = 0;
        } elseif (($argv[1] ?? '') === 'check-student-contacts') {
            $kernel->bootstrap();
            require __DIR__ . '/SisHttpFixture.php';
            require __DIR__ . '/StudentContactReportBootChecks.php';
            $status = 0;
        } elseif (($argv[1] ?? '') === 'check-institutional-dates') {
            $kernel->bootstrap();
            require __DIR__ . '/SisHttpFixture.php';
            require __DIR__ . '/InstitutionalDateBootChecks.php';
            $status = 0;
        } elseif (($argv[1] ?? '') === 'check-transfer-completion-report') {
            $kernel->bootstrap();
            require __DIR__ . '/SisHttpFixture.php';
            require __DIR__ . '/TransferCompletionReportBootChecks.php';
            $status = 0;
        } elseif (($argv[1] ?? '') === 'check-report-retention') {
            require __DIR__ . '/ReportRetentionBootChecks.php';
            $status = 0;
        } elseif (($argv[1] ?? '') === 'check-waitlist-offers') {
            require __DIR__ . '/WaitlistOfferBootChecks.php';
            $status = 0;
        } elseif (($argv[1] ?? '') === 'check-security-notices') {
            require __DIR__ . '/SecurityNoticeBootChecks.php';
            $status = 0;
        } elseif (($argv[1] ?? '') === 'check-session-retention') {
            require __DIR__ . '/SessionRetentionBootChecks.php';
            $status = 0;
        } elseif (($argv[1] ?? '') === 'check-setup-retention') {
            require __DIR__ . '/AccountSetupRetentionBootChecks.php';
            $status = 0;
        } elseif (($argv[1] ?? '') === 'check-moodle') {
            $kernel->bootstrap();
            $app->configContainer->setConfigKey('moodle', ['enabled' => false]);
            $probe = $app->make(\Domain\Lms\Service\MoodleConnectionProbe::class);
            if (!$probe instanceof \Infrastructure\Lms\RestMoodleGateway || $probe->enabled()) {
                throw new RuntimeException('Moodle diagnostic provider failed to resolve in disabled mode.');
            }
            $command = new \Application\Console\Commands\MoodleCheckCommand($app, $probe);
            $tester = new \Symfony\Component\Console\Tester\CommandTester($command);
            if ($tester->execute([]) !== 0 || !str_contains($tester->getDisplay(), 'disabled')) {
                throw new RuntimeException('Disabled Moodle diagnostic did not complete.');
            }
            $sync = new \Symfony\Component\Console\Tester\CommandTester($kernel->all()['sis:moodle:sync']);
            if (
                $sync->execute(['--limit' => '21']) !== 2 || $sync->execute([]) !== 0 ||
                !str_contains($sync->getDisplay(), 'disabled')
            ) {
                throw new RuntimeException('Disabled section synchronization failed its command boundary.');
            }
            // A tester, not the kernel's call: that exits the process and skips the checks below.
            $registered = $kernel->all()['sis:moodle:provision'] ?? null;
            if (
                !$registered instanceof \Application\Console\Commands\MoodleProvisionCommand
                || new \Symfony\Component\Console\Tester\CommandTester($registered)->execute([]) !== 0
            ) {
                throw new RuntimeException('The disabled Moodle provisioning command was not registered.');
            }
            $worker = $app->make(\Domain\Lms\Service\MoodleProvisioningWorker::class);
            $provision = new \Symfony\Component\Console\Tester\CommandTester(
                new \Application\Console\Commands\MoodleProvisionCommand($app),
            );
            if ($provision->execute([]) !== 0 || !str_contains($provision->getDisplay(), 'disabled')) {
                throw new RuntimeException('Disabled Moodle worker did not resolve without network or queue access.');
            }
            $reader = $app->make(\Domain\Lms\Service\MoodleRecordReader::class);
            $inspect = new \Symfony\Component\Console\Tester\CommandTester(
                new \Application\Console\Commands\MoodleInspectCommand($app, $reader),
            );
            if (
                $inspect->execute(['resource' => 'user', 'remote_id' => '123']) !== 0 ||
                !str_contains($inspect->getDisplay(), 'disabled')
            ) {
                throw new RuntimeException('Disabled Moodle record reader did not resolve without network access.');
            }
            $instanceReader = $app->make(\Domain\Lms\Service\MoodleInstanceReader::class);
            $instance = new \Symfony\Component\Console\Tester\CommandTester(
                new \Application\Console\Commands\MoodleInstanceCommand($app, $instanceReader),
            );
            if ($instance->execute([]) !== 0 || !str_contains($instance->getDisplay(), 'disabled')) {
                throw new RuntimeException('Disabled Moodle instance reader did not resolve without network access.');
            }
            $status = 0;
        } elseif (($argv[1] ?? '') === 'check-authentication') {
            $kernel->bootstrap();
            if (
                !$app->get(\Codefy\Framework\Auth\Sentinel::class) instanceof \Codefy\Framework\Auth\Auth
                || !$app->get(\Codefy\Framework\Auth\Rbac\Resource\StorageResource::class)
                    instanceof \Infrastructure\Security\Rbac\SqlStorageResource
            ) {
                throw new RuntimeException('Framework authentication must use database RBAC storage.');
            }
            $middleware = new \Qubus\Routing\Route\InjectorMiddlewareResolver($app)->resolve('user.authenticate');
            $handler = new \Qubus\Routing\Handlers\CallableRequestHandler(static function (): never {
                throw new RuntimeException('Unauthenticated request reached the protected handler.');
            });
            $response = $middleware->process(new \Qubus\Http\ServerRequest([], [], '/auth/', 'POST'), $handler);
            if (
                $response->getStatusCode() !== 302
                || $response->getHeaderLine('Location') !== '/login/?notice=credentials'
            ) {
                throw new RuntimeException('Authentication middleware did not reject missing credentials.');
            }
            $status = 0;
        } else {
            $status = $kernel->call($argv[1] ?? 'migrate:status');
        }
    }
} finally {
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(
        $fixture,
        FilesystemIterator::SKIP_DOTS
    ), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($files as $file) {
        if ($file->isDir() && !$file->isLink()) {
            rmdir($file->getPathname());
        } else {
            unlink($file->getPathname());
        }
    }
    rmdir($fixture);
}
exit($status);
