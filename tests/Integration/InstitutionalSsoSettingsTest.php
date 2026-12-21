<?php

declare(strict_types=1);

namespace Tests\Integration;

use ArrayObject;
use Domain\Access\Enum\GrantKind;
use Domain\Audit\Repository\AuditTrail;
use Domain\Shared\Exception\{AccessDeniedException, ConcurrentModificationException, RecordNotFoundException};
use Domain\Shared\ValueObject\EntityId;
use Domain\User\Service\InstitutionalSsoSettingsService;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Qubus\Expressive\Migration\Adapter\DbalMigrationAdapter;
use Tests\Support\InstitutionalSsoSettingsFixture;

final class InstitutionalSsoSettingsTest extends TestCase
{
    private function fixture(): InstitutionalSsoSettingsFixture
    {
        require_once dirname(__DIR__) . '/Support/InstitutionalSsoSettingsFixture.php';
        return new InstitutionalSsoSettingsFixture();
    }

    private function save(InstitutionalSsoSettingsFixture $f, array $input, int $version = 0): array
    {
        $r = $f->service()->review('google', $version, $input, 'Fictional security review.');
        return $f->service()->confirm(
            'google',
            $version,
            $input,
            'Fictional security review.',
            new EntityId($r['operation_id']),
            $r['review_token']
        );
    }

    public function testProvidersStartDisabledAndActualReviewedCredentialsRemainEncrypted(): void
    {
        $f = $this->fixture();
        $s = $f->service();
        $events = $f->sis->sql->rows('sis_history_events');
        $view = $s->view();
        self::assertCount(2, $view['items']);
        foreach ($view['items'] as $item) {
            self::assertFalse($item['enabled']);
            self::assertFalse($item['students_enabled']);
            self::assertFalse($item['secret_configured']);
            self::assertSame(0, $item['version']);
        }
        $input = $f->input();
        $review = $s->review('google', 0, $input, 'Fictional security review.');
        self::assertSame(0, (int) $f->records->settings('google')['version']);
        self::assertStringNotContainsString($input['client_secret'], json_encode($review));
        $proof = json_decode($f->sis->dropCipher->open($review['review_token']), true);
        self::assertStringNotContainsString($input['client_secret'], json_encode($proof));
        $accepted = $s->confirm(
            'google',
            0,
            $input,
            'Fictional security review.',
            new EntityId($review['operation_id']),
            $review['review_token']
        );
        self::assertSame(1, $accepted['settings']['version']);
        self::assertTrue($accepted['settings']['enabled']);
        self::assertFalse($accepted['settings']['students_enabled']);
        $row = $f->records->settings('google');
        self::assertSame($input['client_secret'], $f->data->configuration($row)['connection']['client_secret']);
        foreach (['sis_sso_settings', 'sis_sso_setting_receipts', 'sis_audit'] as $table) {
            self::assertStringNotContainsString($input['client_secret'], json_encode($f->sis->sql->rows($table)));
        }
        $receipt = $f->records->receipt(new EntityId($review['operation_id']));
        self::assertStringNotContainsString($input['client_secret'], json_encode($f->data->open($receipt)));
        self::assertSame($events, $f->sis->sql->rows('sis_history_events'));
        self::assertSame(0, (int) $f->records->settings('microsoft')['version']);
    }

    public function testMicrosoftSetupAndStudentSwitchAreIndependentOfGoogleAndWorkspaceAuthority(): void
    {
        $f = $this->fixture();
        $input = $f->input('microsoft');
        $input['students_enabled'] = true;
        $r = $f->service()->review('microsoft', 0, $input, 'Fictional Microsoft setup.');
        $result = $f->service()->confirm(
            'microsoft',
            0,
            $input,
            'Fictional Microsoft setup.',
            new EntityId($r['operation_id']),
            $r['review_token']
        );
        self::assertTrue($result['settings']['students_enabled']);
        self::assertSame($input['authority'], $result['settings']['authority']);
        self::assertSame(0, (int) $f->records->settings('google')['version']);
        self::assertSame([], $f->sis->sql->rows('sis_access_role_permissions', [
            'permission_id' => $f->sis->sql->one(
                'sis_access_permissions',
                ['name' => InstitutionalSsoSettingsService::PERMISSION]
            )['id'],
        ]));
    }

    public function testBlankSecretKeepsItAndRemovalErasesItWithoutRestoringOnAnOldRetry(): void
    {
        $f = $this->fixture();
        $input = $f->input();
        $r = $f->service()->review('google', 0, $input, 'Fictional original setup.');
        $confirm = fn() => $f->service()->confirm(
            'google',
            0,
            $input,
            'Fictional original setup.',
            new EntityId($r['operation_id']),
            $r['review_token']
        );
        $original = $confirm();
        $next = $input;
        $next['client_secret'] = '';
        $next['enabled'] = false;
        $next['students_enabled'] = true;
        $this->save($f, $next, 1);
        self::assertSame(
            $input['client_secret'],
            $f->data->configuration($f->records->settings('google'))['connection']['client_secret']
        );
        $remove = ['enabled' => false, 'students_enabled' => false, 'remove_credentials' => true,
            'client_id' => '', 'client_secret' => '', 'authority' => '', 'email_domains' => []];
        $this->save($f, $remove, 2);
        $before = $f->records->settings('google');
        self::assertNull($f->data->configuration($before)['connection']);
        $f->sis->clock->time = $f->sis->clock->time->modify('+3 days');
        self::assertSame($original, $confirm());
        self::assertSame($before, $f->records->settings('google'));
        self::assertCount(3, $f->sis->sql->rows('sis_sso_setting_receipts'));
    }

    public static function invalidInputs(): iterable
    {
        foreach (
            [['enabled', 'true'], ['students_enabled', 1], ['client_id', ''], ['client_secret', 'short'],
            ['authority', 'https://untrusted.example'], ['authority', 'common'],
            ['email_domains', ['fictional.example', 'fictional.example']], ['email_domains', ['*.fictional.example']],
            ['email_domains', ['UPPER.example']], ['email_domains', []], ['unknown', 'ignored']] as $i => $change
        ) {
            yield (string) $i => $change;
        }
    }

    #[DataProvider('invalidInputs')]
    public function testMalformedOrUnqualifiedSettingsNeverChangeStoredState(string $field, mixed $value): void
    {
        $f = $this->fixture();
        $input = $f->input();
        $input[$field] = $value;
        $before = $f->records->settings('google');
        try {
            $f->service()->review('google', 0, $input, 'Fictional invalid setup.');
            self::fail('Invalid settings accepted.');
        } catch (\Domain\Shared\Exception\ValidationException) {
            self::assertSame($before, $f->records->settings('google'));
        }
    }

    public function testChangingClientRequiresAnExplicitSecretAndASecretChangeInvalidatesAnOldReview(): void
    {
        $f = $this->fixture();
        $input = $f->input();
        $this->save($f, $input);
        $review = $f->service()->review('google', 1, $input, 'Fictional captured setup.');
        $input['client_secret'] = 'Fictional-replacement-client-secret';
        $this->save($f, $input, 1);
        $this->expectException(\Domain\Shared\Exception\ValidationException::class);
        $old = $f->input();
        $f->service()->confirm(
            'google',
            1,
            $old,
            'Fictional captured setup.',
            new EntityId($review['operation_id']),
            $review['review_token']
        );
    }

    public function testAClientChangeCannotReuseTheSavedSecretImplicitly(): void
    {
        $f = $this->fixture();
        $this->save($f, $f->input());
        $input = $f->input();
        $input['client_id'] = 'another-client';
        $input['client_secret'] = '';
        $this->expectException(\Domain\Shared\Exception\ValidationException::class);
        $f->service()->review('google', 1, $input, 'Fictional changed client.');
    }

    public function testExpiryAndChangedInstructionCannotAuthorizeAConfirmation(): void
    {
        $f = $this->fixture();
        $input = $f->input();
        $r = $f->service()->review('google', 0, $input, 'Fictional setup.');
        $f->sis->clock->time = $f->sis->clock->time->modify('+20 minutes');
        try {
            $f->service()->confirm(
                'google',
                0,
                $input,
                'Fictional setup.',
                new EntityId($r['operation_id']),
                $r['review_token']
            );
            self::fail('Expired review accepted.');

        } catch (ConcurrentModificationException) {
            self::assertSame(0, (int) $f->records->settings('google')['version']);
        }
        $f->sis->clock->time = $f->sis->clock->time->modify('-20 minutes');
        $input['students_enabled'] = true;
        $this->expectException(\Domain\Shared\Exception\ValidationException::class);
        $f->service()->confirm(
            'google',
            0,
            $input,
            'Fictional setup.',
            new EntityId($r['operation_id']),
            $r['review_token']
        );
    }

    public function testOrdinaryAdminAndPortalAccountsCannotReadSettingsWithoutIndependentAuthority(): void
    {
        $f = $this->fixture();
        foreach (['admin', 'staff', 'faculty', 'parent', 'student', 'user'] as $name) {
            $actor = $f->sis->user();
            $f->permissions->assign(GrantKind::UserRole, $actor, $f->permissions->roleNamed($name)->id, true);
            $f->sis->access->actor = $actor;
            try {
                $f->service()->view();
                self::fail('Ordinary role read sign-in credentials configuration.');
            } catch (AccessDeniedException) {
                self::assertSame(0, (int) $f->records->settings('google')['version']);
            }
        }
    }

    public static function auditPhases(): iterable
    {
        foreach (['sso.settings_read', 'sso.settings_reviewed', 'sso.settings_saved'] as $action) {
            foreach (['failure', 'revoke', 'actor', 'source', 'expiry'] as $mode) {
                yield $action . '-' . $mode => [$action, $mode];
            }
        }
    }

    #[DataProvider('auditPhases')]
    public function testLateAuditAndAuthorityChangesCannotConfirmStaleState(string $phase, string $mode): void
    {
        $f = $this->fixture();
        $input = $f->input();
        $actor = $f->sis->access->actor;
        $before = $f->records->settings('google');
        $review = $f->service()->review('google', 0, $input, 'Fictional setup.');
        $audit = $this->createStub(AuditTrail::class);
        $audit->method('record')->willReturnCallback(function (
            EntityId $who,
            string $action
        ) use (
            $f,
            $phase,
            $mode,
            $actor,
        ): void {
            if ($action !== $phase) {
                return;
            }
            match ($mode) {
                'failure' => throw new \RuntimeException('Fictional audit failure.'),
                'revoke' => $f->permissions->assign(
                    GrantKind::UserRole,
                    $actor,
                    $f->permissions->roleNamed('super')->id,
                    false
                ),
                'actor' => $f->sis->access->actor = $f->sis->user(),
                'source' => $f->sis->sql->update('sis_sso_settings', ['version' => 100], ['provider' => 'google']),
                'expiry' => $f->sis->clock->time = $f->sis->clock->time->modify('+20 minutes'),
            };
        });
        try {
            $service = $f->service($audit);
            match ($phase) {
                'sso.settings_read' => $service->view(),
                'sso.settings_reviewed' => $service->review('google', 0, $input, 'Fictional setup.'),
                default => $service->confirm(
                    'google',
                    0,
                    $input,
                    'Fictional setup.',
                    new EntityId($review['operation_id']),
                    $review['review_token']
                ),
            };
            if ($mode === 'expiry' && $phase === 'sso.settings_read') {
                self::assertSame($before, $f->records->settings('google'));
                return;
            }
            self::fail('A changed context returned false completion.');
        } catch (\PHPUnit\Framework\AssertionFailedError $e) {
            throw $e;
        } catch (\Throwable) {
            self::assertSame($before, $f->records->settings('google'));
            self::assertSame([], $f->sis->sql->rows('sis_sso_setting_receipts'));
        }
    }

    public function testTamperedProviderHeaderAndCiphertextCannotBeRead(): void
    {
        $f = $this->fixture();
        $this->save($f, $f->input());
        $row = $f->records->settings('google');
        $row['provider'] = 'microsoft';
        $this->expectException(\DomainException::class);
        $f->data->configuration($row);
    }

    public function testMigrationRerunPreservesRealSettingsReceiptsGrantsAndEvents(): void
    {
        $f = $this->fixture();
        $this->save($f, $f->input());
        $tables = ['sis_sso_settings', 'sis_sso_setting_receipts', 'sis_access_role_permissions',
            'sis_access_user_roles', 'sis_history_events'];
        $before = array_map($f->sis->sql->rows(...), $tables);
        $m = new \CreateSisInstitutionalSignInSettings('20261202000004');
        $m->setObjectMap(new ArrayObject([
            'phpmig.adapter' => new DbalMigrationAdapter($f->sis->connection, 'migration'),
        ]));
        $m->up();
        $m->up();
        self::assertSame($before, array_map($f->sis->sql->rows(...), $tables));
    }

    public function testAReceiptCannotBeReusedByAnotherActorOrForAChangedInstruction(): void
    {
        $f = $this->fixture();
        $input = $f->input();
        $review = $f->service()->review('google', 0, $input, 'Fictional setup.');
        $operation = new EntityId($review['operation_id']);
        $f->service()->confirm('google', 0, $input, 'Fictional setup.', $operation, $review['review_token']);
        $before = $f->records->settings('google');
        $changed = $input;
        $changed['students_enabled'] = true;
        try {
            $f->service()->confirm('google', 0, $changed, 'Fictional setup.', $operation, $review['review_token']);
            self::fail('An accepted operation was reused for a different instruction.');
        } catch (ConcurrentModificationException) {
            self::assertSame($before, $f->records->settings('google'));
        }
        $other = $f->sis->user();
        $f->permissions->assign(GrantKind::UserRole, $other, $f->permissions->roleNamed('super')->id, true);
        $f->sis->access->actor = $other;
        $this->expectException(AccessDeniedException::class);
        $f->service()->confirm('google', 0, $input, 'Fictional setup.', $operation, $review['review_token']);
    }

    public function testAConfigurationPermissionAloneCannotOpenWorkspaceSettingsForAPortalRole(): void
    {
        $f = $this->fixture();
        $actor = $f->sis->user();
        $f->permissions->assign(GrantKind::UserRole, $actor, $f->permissions->roleNamed('student')->id, true);
        $permission = new EntityId($f->sis->sql->one('sis_access_permissions', [
            'name' => InstitutionalSsoSettingsService::PERMISSION,
        ])['id']);
        $f->permissions->assign(GrantKind::UserPermission, $actor, $permission, true);
        $f->sis->access->actor = $actor;
        try {
            $f->service()->view();
            self::fail('A portal account opened workspace sign-in settings.');
        } catch (AccessDeniedException) {
            self::assertSame(0, (int) $f->records->settings('google')['version']);
        }
        $f->permissions->assign(GrantKind::UserRole, $actor, $f->permissions->roleNamed('staff')->id, true);
        self::assertCount(2, $f->service()->view()['items']);
    }

    public function testReceiptReadsRecheckAuthorityAfterRequiredAudit(): void
    {
        $f = $this->fixture();
        $input = $f->input();
        $review = $f->service()->review('google', 0, $input, 'Fictional setup.');
        $operation = new EntityId($review['operation_id']);
        $f->service()->confirm('google', 0, $input, 'Fictional setup.', $operation, $review['review_token']);
        $before = $f->records->settings('google');
        $audit = $this->createStub(AuditTrail::class);
        $audit->method('record')->willReturnCallback(function (EntityId $who, string $action) use ($f): void {
            if ($action === 'sso.settings_receipt_read') {
                $f->permissions->assign(GrantKind::UserRole, $who, $f->permissions->roleNamed('super')->id, false);
            }
        });
        try {
            $f->service($audit)->confirm('google', 0, $input, 'Fictional setup.', $operation, $review['review_token']);
            self::fail('A revoked actor received an accepted configuration receipt.');
        } catch (AccessDeniedException) {
            self::assertSame($before, $f->records->settings('google'));
            self::assertCount(1, $f->sis->sql->rows('sis_sso_setting_receipts'));
        }
    }

    public function testConfirmedReadsBackAnAcceptedSaveWithoutRecordingAnything(): void
    {
        $f = $this->fixture();
        $input = $f->input();
        $review = $f->service()->review('google', 0, $input, 'Fictional setup.');
        $operation = new EntityId($review['operation_id']);
        try {
            $f->service()->confirmed('google', 0, $input, 'Fictional setup.', $operation, $review['review_token']);
            self::fail('An unsaved change was read back.');
        } catch (RecordNotFoundException) {
            self::assertSame(0, (int) $f->records->settings('google')['version']);
        }
        $token = $review['review_token'];
        $accepted = $f->service()->confirm('google', 0, $input, 'Fictional setup.', $operation, $token);
        $audit = $f->sis->sql->rows('sis_audit');
        $settings = $f->records->settings('google');
        $events = $f->sis->sql->rows('sis_history_events');
        self::assertSame(
            $accepted,
            $f->service()->confirmed('google', 0, $input, 'Fictional setup.', $operation, $review['review_token'])
        );
        self::assertSame($audit, $f->sis->sql->rows('sis_audit'));
        self::assertSame($settings, $f->records->settings('google'));
        self::assertSame($events, $f->sis->sql->rows('sis_history_events'));
        self::assertStringNotContainsString($input['client_secret'], json_encode($accepted));
        $changed = $input;
        $changed['students_enabled'] = true;
        $this->expectException(ConcurrentModificationException::class);
        $f->service()->confirmed('google', 0, $changed, 'Fictional setup.', $operation, $review['review_token']);
    }

    public function testControllerSavesThroughTheBusesAndAnswersWithTheReadBack(): void
    {
        require_once dirname(__DIR__) . '/Support/ServiceBuses.php';
        $f = $this->fixture();
        $buses = new \ServiceBuses($f->service());
        $controller = new \Application\Http\Controller\InstitutionalSsoSettingsController(
            $buses->commands(),
            $buses->queries(),
        );
        $input = $f->input();
        $request = new \Qubus\Http\ServerRequest()->withParsedBody(
            ['version' => '0', 'settings' => $input, 'reason' => 'Fictional setup.']
        );
        $review = json_decode((string) $controller->review($request, 'google')->getBody(), true);
        $response = $controller->confirm($request->withParsedBody([
            'version' => '0', 'settings' => $input, 'reason' => 'Fictional setup.',
            'operation_id' => $review['operation_id'], 'review_token' => $review['review_token'],
        ]), 'google');
        $body = json_decode((string) $response->getBody(), true);
        self::assertSame(200, $response->getStatusCode());
        self::assertSame($review['operation_id'], $body['operation_id']);
        self::assertSame(1, (int) $f->records->settings('google')['version']);
        self::assertStringNotContainsString($input['client_secret'], (string) $response->getBody());
        self::assertCount(2, json_decode((string) $controller->view()->getBody(), true)['items']);
    }
}
