<?php

declare(strict_types=1);

namespace Application\Console;

use Symfony\Component\Console\Input\InputInterface;

/** Exact names only: abbreviated application or queue commands cannot bypass a maintenance pause. */
final class MaintenanceCommandPolicy
{
    public const int PAUSED = 75;

    public static function permits(InputInterface $input): bool
    {
        if (
            $input->getFirstArgument() === 'sis:accounts:email-verification'
            && $input->hasParameterOption('--prune', true) && !$input->hasParameterOption('--send', true)
        ) {
            return true;
        }
        if ($input->hasParameterOption(['--help', '-h'], true)) {
            return true;
        }
        // Preparing encrypted offline copies is needed while writes/workers are paused for backup.
        if ($input->getFirstArgument() === 'sis:admissions:storage') {
            if (array_any(['--mode=cache', '--mode=verify'], fn($mode) => $input->hasParameterOption($mode, true))) {
                return true;
            }
            return in_array($input->getParameterOption('--mode', 'verify', true), ['cache', 'verify'], true);
        }
        return in_array($input->getFirstArgument() ?? 'list', [
            'sis:operations:run',
            \Application\Console\Commands\PhpLogProbeCommand::NAME,
            \Application\Console\Commands\GradebookCheckpointCommand::NAME,
            'sis:maintenance', 'sis:history:verify', 'sis:history:triage', 'sis:history:contain',
            'sis:history:anchor', 'sis:backup', 'sis:access:bootstrap',
            'sis:database:postgres', 'sis:projections:account', 'sis:projections:academic-dates',
            'sis:projections:graduation-reports',
            \Application\Console\Commands\ReconcileCurriculumReportsCommand::NAME,
            \Application\Console\Commands\ReconcileAdvisingDatesCommand::NAME,
            \Application\Console\Commands\ReconcilePersonProfileCommand::NAME,
            \Application\Console\Commands\ReconcileStandingCommand::NAME,
            \Application\Console\Commands\ReconcileRegistrationCommand::NAME,
            \Application\Console\Commands\ReconcileRegistrationRoutingCommand::NAME,
            \Application\Console\Commands\ReconcileWaitlistCommand::NAME,
            \Application\Console\Commands\ReconcileApplicationIntakeCommand::NAME,
            \Application\Console\Commands\ReconcileApplicationArtifactsCommand::NAME,
            \Application\Console\Commands\ReconcileAdvisingOperationsCommand::NAME,
            \Application\Console\Commands\ReconcileBookingInputsCommand::NAME,
            \Application\Console\Commands\ReconcileSectionOfferingCommand::NAME,
            \Application\Console\Commands\ReconcileCoursePublicationCommand::NAME,
            \Application\Console\Commands\ReconcileProgramPublicationCommand::NAME,
            \Application\Console\Commands\ReconcileRequirementsPublicationCommand::NAME,
            \Application\Console\Commands\ReconcileStudentActivityCommand::NAME,
            \Application\Console\Commands\ReconcilePursuitCommand::NAME,
            \Application\Console\Commands\ReconcilePrimaryProgramCommand::NAME,
            \Application\Console\Commands\ReconcileHiatusCommand::NAME,
            \Application\Console\Commands\ReconcileLoadDeterminationCommand::NAME,
            \Application\Console\Commands\ReconcileDegreeProgressRecordCommand::NAME,
            \Application\Console\Commands\ReconcileEnrollmentLoadPolicyCommand::NAME,
            \Application\Console\Commands\ReconcileAdvisorAssignmentsCommand::NAME,
            \Application\Console\Commands\ReconcileGraduationCaseCommand::NAME,
            \Application\Console\Commands\ReconcileApplicationRoutingCommand::NAME,
            \Application\Console\Commands\ReconcileRequirementSelectionCommand::NAME,
            \Application\Console\Commands\ReconcileTransferRoutingCommand::NAME,
            \Application\Console\Commands\ReconcileInstitutionalAttributionCommand::NAME,
            \Application\Console\Commands\ReconcileInstitutionalGradeChangesCommand::NAME,
            \Application\Console\Commands\ReconcileInstitutionalGradeCommand::NAME,
            \Application\Console\Commands\ReconcileInstitutionalPostingTermCommand::NAME,
            \Application\Console\Commands\ReconcileInstitutionalCourseCommand::NAME,
            \Application\Console\Commands\ReconcileEarnedCeuCommand::NAME,
            \Application\Console\Commands\ReconcileGradeCertificationCommand::NAME,
            \Application\Console\Commands\ReconcileGradeComparisonPolicyCommand::NAME,
            \Application\Console\Commands\ReconcileStandingPolicyCommand::NAME,
            \Application\Console\Commands\ReconcileGradeChangePolicyCommand::NAME,
            \Application\Console\Commands\ReconcileGraduateCheckpointCommand::NAME,
            \Application\Console\Commands\ReconcileDropPolicyCommand::NAME,
            \Application\Console\Commands\ReconcileSapCommand::NAME,
            \Application\Console\Commands\ReconcilePaymentPlanCommand::NAME,
            \Application\Console\Commands\ReconcileFeePaymentCommand::NAME,
            \Application\Console\Commands\ReconcileSettlementJournalCommand::NAME,
            \Application\Console\Commands\ReconcileLedgerIndexesCommand::NAME,
            \Application\Console\Commands\ReconcileAttendanceBudgetCommand::NAME,
            \Application\Console\Commands\ReconcileInstitutionalAidCommand::NAME,
            \Application\Console\Commands\ReconcileFederalAidCommand::NAME,
            \Application\Console\Commands\ReconcileFinanceRecordCommand::NAME,
            \Application\Console\Commands\ReconcilePrerequisitePermissionCommand::NAME,
            \Application\Console\Commands\ReconcileGradingScaleCommand::NAME,
            \Application\Console\Commands\ReconcileRestrictionCommand::NAME,
            'sis:accounts:prune-setup', 'sis:payments:prune-reviews',
            'list', 'help', 'route:list', 'schedule:list',
            'migrate', 'migrate:check', 'migrate:status', 'migrate:up', 'migrate:down', 'migrate:rollback',
        ], true);
    }
}
