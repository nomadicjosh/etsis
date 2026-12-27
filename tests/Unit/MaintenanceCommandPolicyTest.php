<?php

declare(strict_types=1);

namespace Tests\Unit;

use Application\Console\MaintenanceCommandPolicy;
use Application\Http\Security\MaintenanceRoutes;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Input\StringInput;

final class MaintenanceCommandPolicyTest extends TestCase
{
    public function testOnlyNamedRecoveryCommandsAndRealHelpBypassThePause(): void
    {
        foreach (
            ['sis:operations:run --apply --operation=01K00000000000000000000001',
            '', 'list', 'help sis:moodle:sync', 'sis:maintenance up', 'sis:history:verify --json',
            'sis:admissions:storage --mode=cache --apply',
            'sis:admissions:storage --mode=verify --apply',
            'sis:admissions:storage --mode offload --help',
            'sis:gradebook:checkpoint --action=compare --quiesced',
            'sis:history:anchor --action=compare', 'sis:backup --action=capture --quiesced',
            'sis:database:postgres --switch',
            'sis:projections:academic-dates --apply',
            'sis:projections:pursuit --pursuit=01K00000000000000000000001 --apply',
            'sis:projections:primary-program --student=01K00000000000000000000001 --apply',
            'sis:projections:hiatus --case=01K00000000000000000000001 --apply',
            'sis:projections:load-determination --determination=01K00000000000000000000001 --apply',
            'sis:projections:degree-progress-record --record=01K00000000000000000000001 --apply',
            'sis:projections:load-policy --institution --apply',
            'sis:projections:advisor-assignments --pursuit=01K00000000000000000000001 --apply',
            'sis:projections:student-activity --student=01K00000000000000000000001 --apply',
            'sis:projections:restrictions --person=01K00000000000000000000001 --apply',
            'sis:projections:application-intake --application=01K00000000000000000000001 --apply',
            'sis:projections:application-routing --application=01K00000000000000000000001 --apply',
            'sis:projections:requirement-selection --pursuit=01K00000000000000000000001 --apply',
            'sis:projections:transfer-routing --award=01K00000000000000000000001 --apply',
            'sis:projections:institutional-attribution --credit=01K00000000000000000000001 --apply',
            'sis:projections:earned-ceus --credit=01K00000000000000000000001 --apply',
            'sis:projections:institutional-course --credit=01K00000000000000000000001 --apply',
            'sis:projections:institutional-posting-term --credit=01K00000000000000000000001 --apply',
            'sis:projections:institutional-grade --credit=01K00000000000000000000001 --apply',
            'sis:projections:grade-change-requests --credit=01K00000000000000000000001 --apply',
            'sis:projections:grade-certifications --section=01K00000000000000000000001 --apply',
            'sis:projections:prerequisite-permission --permission=01K00000000000000000000001 --apply',
            'sis:projections:payment-plan --account=01K00000000000000000000001 --apply',
            'sis:projections:sap --assessment=01K00000000000000000000001 --apply',
            'sis:projections:drop-policy --term=01K00000000000000000000001 --apply',
            'sis:projections:graduate-checkpoint --institution --apply',
            'sis:projections:grade-change-policy --apply',
            'sis:projections:standing-policy --apply',
            'sis:projections:grade-comparison-policy --apply',
            'sis:projections:grading-scale --institution --apply',
            'sis:projections:waitlist --section=01K00000000000000000000001 --apply',
            'sis:projections:registration --enrollment=01K00000000000000000000001 --apply',
            'sis:projections:registration-routing --enrollment=01K00000000000000000000001 --apply',
            'sis:projections:person-profile --person=01K00000000000000000000001 --component=contact --apply',
            'sis:projections:advising-dates --check-in=01K00000000000000000000001 --apply',
            'sis:projections:curriculum-reports --pursuit=01K00000000000000000000001 --apply',
            'sis:projections:graduation-reports --pursuit=01K00000000000000000000001 --apply',
            'sis:projections:graduation-case --pursuit=01K00000000000000000000001 --apply',
            'sis:accounts:prune-setup --apply --limit=50',
            'sis:accounts:email-verification --prune --apply --limit=50',
            'migrate:status', 'migrate:up', 'migrate:rollback', 'schedule:list', 'route:list', 'sis:access:bootstrap',
            'sis:communications:send --help'] as $command
        ) {
            self::assertTrue(MaintenanceCommandPolicy::permits(new StringInput($command)), $command);
        }
        foreach (
            ['sis:projections:person-c --apply',
            'sis:projections:advising-d --apply', 'sis:projections:curriculum-r --apply',
            'sis:projections:graduation-r --apply', 'sis:operations:r --apply',
            'sis:admissions:storage --mode=offload --apply',
            'sis:admissions:storage --mode offload --apply',
            'sis:admissions:stor --mode=cache --apply',
            'sis:communications:send --apply', 'sis:accounts:send-setup --apply',
            'sis:accounts:email-verification --send --apply',
            'sis:notifications:email --apply --limit=1',
            'sis:accounts:security-notices --apply --limit=10',
            'sis:accounts:email-verification --prune --send --apply',
            'sis:admissions:documents --apply', 'sis:reports:export --apply', 'sis:reports:prune --apply',
            'sis:waitlists:offers --apply', 'sis:moodle:sync', 'sis:moodle:provision', 'queue:run', 'schedule:run', 'migrate:fresh',
            'sis:comm:send --apply', 'sis:accounts:prune --apply', 'sis:communications:send -- --help'] as $command
        ) {
            self::assertFalse(MaintenanceCommandPolicy::permits(new StringInput($command)), $command);
        }
    }

    public function testAuthenticationExceptionsUseTheConfiguredRouteAndExactMethods(): void
    {
        foreach (
            [['GET', '/staff-access/'], ['HEAD', '/staff-access/'], ['POST', '/auth/'],
            ['GET', '/logout/'], ['POST', '/logout/'], ['POST', '/auth/sso/google/start/'],
            ['POST', '/auth/sso/microsoft/start/'], ['GET', '/auth/sso/google/callback/'],
            ['GET', '/auth/sso/microsoft/callback/'], ['POST', '/auth/sso/cancel/']] as [$method, $path]
        ) {
            self::assertTrue(MaintenanceRoutes::authentication($method, $path, 'staff-access'));
        }
        foreach (
            [['POST', '/staff-access/'], ['GET', '/auth/'], ['POST', '/register/'],
            ['GET', '/login/'], ['GET', '/admin/'], ['POST', '/portal/payments/webhook/'],
            ['GET', '/auth/sso/google/start/'], ['POST', '/auth/sso/google/callback/'],
            ['GET', '/auth/sso/cancel/'], ['POST', '/auth/sso/unknown/start/'],
            ['GET', '/auth/sso/google/callback/extra/']] as [$method, $path]
        ) {
            self::assertFalse(MaintenanceRoutes::authentication($method, $path, 'staff-access'));
        }
        self::assertFalse(MaintenanceRoutes::browserCandidate('/portal/payments/webhook/', 'fictional-cookie'));
        self::assertFalse(MaintenanceRoutes::browserCandidate('/sis/moodle/session-channel/', 'fictional-cookie'));
        self::assertFalse(MaintenanceRoutes::browserCandidate('/admin/', str_repeat('x', 16385)));
        self::assertFalse(MaintenanceRoutes::browserCandidate('/admin/', ['fictional']));
        self::assertTrue(MaintenanceRoutes::browserCandidate('/admin/', 'untrusted-candidate-needs-verification'));
    }
}
