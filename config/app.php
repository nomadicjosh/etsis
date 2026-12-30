<?php

declare(strict_types=1);

use Codefy\Framework\Configuration\Middleware;
use Codefy\Framework\Support\CodefyServiceProvider;

use function Codefy\Framework\Helpers\env;

return [
    /*
    |--------------------------------------------------------------------------
    | Application Name
    |--------------------------------------------------------------------------
    */
    "name" => env(key: "APP_NAME", default: "etsis"),

    /*
    |--------------------------------------------------------------------------
    | Application Environment
    |--------------------------------------------------------------------------
    */

    "env" => env(key: "APP_ENV", default: "production"),

    /*
    |--------------------------------------------------------------------------
    | Application Debug Mode
    |--------------------------------------------------------------------------
    */
    "debug" => env(key: "APP_DEBUG", default: false),

    /*
    |--------------------------------------------------------------------------
    | Application Base Url
    |--------------------------------------------------------------------------
    */
    "url" => env(key: "APP_BASE_URL"),

    /*
    |--------------------------------------------------------------------------
    | Application Timezone
    |--------------------------------------------------------------------------
    */
    "timezone" => "America/Los_Angeles",

    /*
    |--------------------------------------------------------------------------
    | Application Locale
    |--------------------------------------------------------------------------
    */
    "locale" => "en",

    /*
    |--------------------------------------------------------------------------
    | Application HTML Charset
    |--------------------------------------------------------------------------
    */
    "charset" => "utf-8",

    /*
    |--------------------------------------------------------------------------
    | Application HTML Language
    |--------------------------------------------------------------------------
    */
    "language" => "en",

    /*
    |--------------------------------------------------------------------------
    | Application Locale Domain
    |--------------------------------------------------------------------------
    */
    "locale_domain" => "etsis",

    /*
    |--------------------------------------------------------------------------
    | API key for restful routes.
    |--------------------------------------------------------------------------
    */
    "api_key" => env(key: "APP_KEY"),

    /*
    |--------------------------------------------------------------------------
    | Encryption Key
    |--------------------------------------------------------------------------
    */
    "crypto_key" => is_file(__DIR__ . "/../.enc.key")
        ? trim(file_get_contents(__DIR__ . "/../.enc.key"))
        : "",

    /*
    |--------------------------------------------------------------------------
    | Event Listener Provider and Dispatcher
    |--------------------------------------------------------------------------
    */
    "event_listener" => Qubus\EventDispatcher\Providers\PrioritizedProvider::class,
    "event_dispatcher" => Qubus\EventDispatcher\EventDispatcher::class,

    /*
    |--------------------------------------------------------------------------
    | Controller Namespace
    |--------------------------------------------------------------------------
    */
    "controller_namespace" => "Application\\Http\\Controller",

    /*
    |--------------------------------------------------------------------------
    | Application Configured Service Providers
    |--------------------------------------------------------------------------
    | These service providers will automatically load when the application is
    | requested. Feel free to add your own service providers.
    */
    "providers" => CodefyServiceProvider::defaultProviders()
        ->merge([
            // Application Service Providers...
            // App\Infrastructure\Providers\AppServiceProvider::class,
        ])
        ->toArray(),

    /*
    |--------------------------------------------------------------------------
    | Middleware Aliases
    |--------------------------------------------------------------------------
    | Middleware aliases are registered here, but to use a middleware, you
    | can add them to a route, a group of routes or controllers.
    */
    "middlewares" => Middleware::defaultMiddlewares()
        ->merge([
            "maintenance" => Application\Http\Middleware\MaintenanceMiddleware::class,
            "user.authenticate" => Application\Http\Middleware\PasswordAuthenticationMiddleware::class,
            "user.session" => Application\Http\Middleware\StartLoginSessionMiddleware::class,
            "auth.session.authority" => Application\Http\Middleware\LoginSessionAuthorityMiddleware::class,
            "moodle.session.channel" => Application\Http\Middleware\MoodleSessionChannelMiddleware::class,
            "sms.provider.channel" => Application\Http\Middleware\TwilioSmsWebhookMiddleware::class,
            "sis.json" => Application\Http\Middleware\WorkspaceJsonBodyMiddleware::class,
            "sis.privacy" => Application\Http\Middleware\SisPrivacyMiddleware::class,
            "workspace.access" => Application\Http\Middleware\WorkspaceAccessMiddleware::class,
            "module.access" => Application\Http\Middleware\ModuleAccessMiddleware::class,
            "pell.enabled" => Application\Http\Middleware\PellEnabledMiddleware::class,
            'institutional.throttle' => Application\Http\Middleware\InstitutionalSsoThrottleMiddleware::class,
            "php.debugbar" => Application\Http\Middleware\PrivateRouteDebugBarMiddleware::class,
            "http.exception" => Application\Http\Middleware\HttpExceptionMiddleware::class,
        ])
        ->toArray(),

    /*
    |--------------------------------------------------------------------------
    | Base Middlewares
    |--------------------------------------------------------------------------
    | Register middleware class strings or aliases to be applied to the entire
    | application.
    */
    "base_middlewares" => array_merge(
        [
            "sms.provider.channel",
            "maintenance",
            "sis.privacy",
            "moodle.session.channel",
            "sis.json",
            "cors",
            "http.exception",
            "firewall",
            "user.cookie.decrypt",
            "auth.session.authority",
            "csrf.token",
            "csrf.protection",
            "http.cache.prevention",
            "bind.request",
            "workspace.access",
        ],
        env(key: "APP_DEBUG", default: false) === true ? ["php.debugbar"] : [],
    ),

    /*
    |--------------------------------------------------------------------------
    | Autoloaded Console Commands
    |--------------------------------------------------------------------------
    | These console commands will automatically load when the application is
    | requested. Feel free to add your own console commands.
    */
    "commands" => [
        \Application\Console\Commands\OnlineMeetingsCommand::class,
        \Application\Console\Commands\MaintenanceCommand::class,
        \Application\Console\Commands\ConvertPostgresCommand::class,
        \Application\Console\Commands\VerifyHistoryCommand::class,
        \Application\Console\Commands\TriageHistoryCommand::class,
        \Application\Console\Commands\ContainHistoryCommand::class,
        \Application\Console\Commands\ReconcileAcademicDatesCommand::class,
        \Application\Console\Commands\ReconcileStandingCommand::class,
        \Application\Console\Commands\ReconcileRegistrationCommand::class,
        \Application\Console\Commands\ReconcileRegistrationRoutingCommand::class,
        \Application\Console\Commands\ReconcileWaitlistCommand::class,
        \Application\Console\Commands\WaitlistOffersCommand::class,
        \Application\Console\Commands\ReconcileApplicationIntakeCommand::class,
        \Application\Console\Commands\ReconcileApplicationArtifactsCommand::class,
        \Application\Console\Commands\ReconcileAdvisingOperationsCommand::class,
        \Application\Console\Commands\ReconcileBookingInputsCommand::class,
        \Application\Console\Commands\ReconcileSectionOfferingCommand::class,
        \Application\Console\Commands\ReconcileCoursePublicationCommand::class,
        \Application\Console\Commands\ReconcileProgramPublicationCommand::class,
        \Application\Console\Commands\ReconcileRequirementsPublicationCommand::class,
        \Application\Console\Commands\ReconcileStudentActivityCommand::class,
        \Application\Console\Commands\ReconcilePursuitCommand::class,
        \Application\Console\Commands\ReconcilePrimaryProgramCommand::class,
        \Application\Console\Commands\ReconcileHiatusCommand::class,
        \Application\Console\Commands\ReconcileLoadDeterminationCommand::class,
        \Application\Console\Commands\ReconcileDegreeProgressRecordCommand::class,
        \Application\Console\Commands\ReconcileEnrollmentLoadPolicyCommand::class,
        \Application\Console\Commands\ReconcileAdvisorAssignmentsCommand::class,
        \Application\Console\Commands\ReconcileGraduationCaseCommand::class,
        \Application\Console\Commands\ReconcileApplicationRoutingCommand::class,
        \Application\Console\Commands\ReconcileRequirementSelectionCommand::class,
        \Application\Console\Commands\ReconcileTransferRoutingCommand::class,
        \Application\Console\Commands\ReconcileInstitutionalAttributionCommand::class,
        \Application\Console\Commands\ReconcileInstitutionalGradeChangesCommand::class,
        \Application\Console\Commands\ReconcileInstitutionalGradeCommand::class,
        \Application\Console\Commands\ReconcileInstitutionalPostingTermCommand::class,
        \Application\Console\Commands\ReconcileInstitutionalCourseCommand::class,
        \Application\Console\Commands\ReconcileEarnedCeuCommand::class,
        \Application\Console\Commands\ReconcileGradeCertificationCommand::class,
        \Application\Console\Commands\ReconcileGradeComparisonPolicyCommand::class,
        \Application\Console\Commands\ReconcileStandingPolicyCommand::class,
        \Application\Console\Commands\ReconcileGradeChangePolicyCommand::class,
        \Application\Console\Commands\ReconcileGraduateCheckpointCommand::class,
        \Application\Console\Commands\ReconcileDropPolicyCommand::class,
        \Application\Console\Commands\ReconcileSapCommand::class,
        \Application\Console\Commands\ReconcilePaymentPlanCommand::class,
        \Application\Console\Commands\ReconcileFeePaymentCommand::class,
        \Application\Console\Commands\ReconcileSettlementJournalCommand::class,
        \Application\Console\Commands\ReconcileLedgerIndexesCommand::class,
        \Application\Console\Commands\ReconcileAttendanceBudgetCommand::class,
        \Application\Console\Commands\ReconcileInstitutionalAidCommand::class,
        \Application\Console\Commands\ReconcileFederalAidCommand::class,
        \Application\Console\Commands\ReconcileFinanceRecordCommand::class,
        \Application\Console\Commands\ReconcilePrerequisitePermissionCommand::class,
        \Application\Console\Commands\ReconcileGradingScaleCommand::class,
        \Application\Console\Commands\ReconcileRestrictionCommand::class,
        \Application\Console\Commands\ReconcileGraduationReportsCommand::class,
        \Application\Console\Commands\ReconcileCurriculumReportsCommand::class,
        \Application\Console\Commands\ReconcileAdvisingDatesCommand::class,
        \Application\Console\Commands\ReconcilePersonProfileCommand::class,
        \Application\Console\Commands\GradebookCheckpointCommand::class,
        \Application\Console\Commands\HistoryAnchorCommand::class,
        \Application\Console\Commands\BackupCommand::class,
        \Application\Console\Commands\RecoverAccountProjectionsCommand::class,
        \Application\Console\Commands\PruneLoginSessionsCommand::class,
        \Application\Console\Commands\PruneInstitutionalAttemptsCommand::class,
        \Application\Console\Commands\PruneReportsCommand::class,
        \Application\Console\Commands\ExportReportsCommand::class,
        \Application\Console\Commands\ProcessAdmissionDocumentsCommand::class,
        \Application\Console\Commands\ArchiveAdmissionDocumentsCommand::class,
        \Application\Console\Commands\RunBrowserOperationCommand::class,
        \Application\Console\Commands\SendAccountSetupCommand::class,
        \Application\Console\Commands\PruneAccountSetupCommand::class,
        \Application\Console\Commands\EmailVerificationCommand::class,
        \Application\Console\Commands\AccountSecurityNoticesCommand::class,
        \Application\Console\Commands\AdvisingRetentionCommand::class,
        \Application\Console\Commands\DocumentRetentionCommand::class,
        \Application\Console\Commands\TermCensusCommand::class,
        \Application\Console\Commands\StandingCorrectionReviewsCommand::class,
        \Application\Console\Commands\AdvisingRemindersCommand::class,
        \Application\Console\Commands\SendNotificationEmailsCommand::class,
        \Application\Console\Commands\PrunePaymentReviewsCommand::class,
        \Application\Console\Commands\ProcessPaymentsCommand::class,
        \Application\Console\Commands\SendPaymentReceiptsCommand::class,
        \Application\Console\Commands\SendCampaignMessagesCommand::class,
        \Application\Console\Commands\BootstrapAccessCommand::class,
        \Application\Console\Commands\MoodleCheckCommand::class,
        \Application\Console\Commands\MoodleInspectCommand::class,
        \Application\Console\Commands\MoodleInstanceCommand::class,
        \Application\Console\Commands\MoodleProvisionCommand::class,
        \Application\Console\Commands\MoodleSyncCommand::class,
        \Application\Console\Commands\MoodleGradesCommand::class,
        \Application\Console\Commands\ProcessImportsCommand::class,
        \Application\Console\Commands\ImportIsirCommand::class,
        \Application\Console\Commands\RebuildIsirPeopleCommand::class,
        \Application\Console\Commands\PurgePersonPhotosCommand::class,
    ],
];
