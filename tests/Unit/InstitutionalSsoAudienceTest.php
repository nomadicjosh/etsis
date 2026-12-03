<?php

declare(strict_types=1);

namespace Tests\Unit;

use Domain\User\ValueObject\InstitutionalSsoAudience;
use Domain\User\ValueObject\InstitutionalSsoConnection;
use Domain\User\ValueObject\InstitutionalLoginChallenge;
use Domain\Shared\Exception\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class InstitutionalSsoAudienceTest extends TestCase
{
    public static function audiences(): iterable
    {
        yield 'staff by default' => [['staff'], false, true, false, true];
        yield 'faculty by default' => [['faculty'], false, true, false, true];
        yield 'super by default' => [['super'], false, true, false, true];
        yield 'admin by default' => [['admin'], false, true, false, true];
        yield 'prospect dashboard is not staff' => [['user'], false, true, false, false];
        yield 'parent dashboard is not staff' => [['parent'], false, true, false, false];
        yield 'student default is off' => [['student'], true, true, false, false];
        yield 'actual student enabled explicitly' => [['user'], true, true, true, true];
        yield 'student role without actual capability' => [['student'], false, true, true, false];
        yield 'disabled staff' => [['staff'], false, false, true, false];
        yield 'disabled student' => [['student'], true, false, true, false];
        yield 'coexisting staff and student' => [['staff', 'student'], true, true, false, true];
        yield 'unknown role' => [['unreviewed-custom-role'], false, true, false, false];
        yield 'malformed current roles' => [['staff', []], false, true, false, false];
    }

    #[DataProvider('audiences')]
    public function testCurrentExplicitSsoAudienceIsSeparateFromDashboardAndProviderClaims(
        array $roles,
        bool $hasStudent,
        bool $enabled,
        bool $allowStudents,
        bool $expected,
    ): void {
        self::assertSame(
            $expected,
            new InstitutionalSsoAudience($allowStudents)->permits($roles, $hasStudent, $enabled)
        );
    }

    public function testCustomStaffAudienceIsExplicitAndCannotSubstituteTheStudentOrBasicRole(): void
    {
        self::assertTrue(new InstitutionalSsoAudience(staffRoles: ['Registrar'])->permits(['Registrar'], false, true));
        foreach (['student', 'parent', 'user'] as $role) {
            try {
                new InstitutionalSsoAudience(staffRoles: [$role]);
                self::fail('A default non-staff role bypassed the separate student toggle.');
            } catch (\InvalidArgumentException) {
                self::assertFalse(new InstitutionalSsoAudience()->permits([$role], false, true));
            }
        }
    }

    public static function malformedConnections(): iterable
    {
        yield 'unknown provider' => ['provider', 'other'];
        yield 'short secret' => ['secret', 'short'];
        yield 'control characters in secret' => ['secret', "fictional\nsecret"];
        yield 'arbitrary Google authority URL' => ['authority', 'https://attacker.example'];
        yield 'wildcard domain' => ['domains', ['*.fictional.example']];
        yield 'duplicate domains' => ['domains', ['fictional.example', 'fictional.example']];
        yield 'unbounded domain inventory' => ['domains', array_fill(0, 21, 'fictional.example')];
    }

    #[DataProvider('malformedConnections')]
    public function testUnqualifiedConnectionsCannotEnterTheProviderBoundary(string $field, mixed $value): void
    {
        $input = ['provider' => 'google', 'client' => 'fictional.apps.googleusercontent.com',
            'secret' => 'fictional-client-secret', 'authority' => 'fictional.example',
            'domains' => ['fictional.example']];
        $input[$field] = $value;
        $this->expectException(ValidationException::class);
        new InstitutionalSsoConnection(
            $input['provider'],
            $input['client'],
            $input['secret'],
            $input['authority'],
            $input['domains']
        );
    }

    public function testMicrosoftCommonTenantAndNonHttpsCallbacksCannotBroadenTrust(): void
    {
        try {
            new InstitutionalSsoConnection(
                'microsoft',
                '12345678-1234-1234-1234-123456789abc',
                'fictional-client-secret',
                'common',
                ['fictional.example']
            );
            self::fail('A common-tenant authority was accepted.');
        } catch (ValidationException) {
            $connection = new InstitutionalSsoConnection(
                'google',
                'fictional-client',
                'fictional-client-secret',
                'fictional.example',
                ['fictional.example']
            );
            $this->expectException(\InvalidArgumentException::class);
            InstitutionalLoginChallenge::issue($connection, 'http://campus.example.invalid/callback/', time());
        }
    }
}
