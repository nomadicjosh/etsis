<?php

declare(strict_types=1);

namespace Tests\Integration;

use Domain\Access\Enum\GrantKind;
use Domain\Audit\Repository\AuditTrail;
use Domain\Person\Person;
use Domain\Shared\Exception\{AccessDeniedException, ConcurrentModificationException, ValidationException};
use Domain\Shared\ValueObject\EntityId;
use Domain\User\ValueObject\InstitutionalIdentity;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Support\InstitutionalBindingFixture;

final class InstitutionalBindingLifecycleTest extends TestCase
{
    private function fixture(): InstitutionalBindingFixture
    {
        require_once dirname(__DIR__) . '/Support/InstitutionalBindingFixture.php';
        return new InstitutionalBindingFixture();
    }

    private function accept(InstitutionalBindingFixture $f, Person $p, array $input, int $version = 0): array
    {
        $r = $f->service()->review($p->id, $version, $input, 'Fictional verified directory evidence.');
        return $f->service()->confirm(
            $p->id,
            $version,
            $input,
            'Fictional verified directory evidence.',
            new EntityId($r['operation_id']),
            $r['review_token']
        );
    }

    private function unlinked(string $provider = 'google'): array
    {
        return ['provider' => $provider, 'action' => 'unlinked', 'subject' => null, 'provider_email' => null,
            'evidence_reference' => 'FICTIONAL-REMOVAL-CASE', 'verified_identity' => true];
    }

    private function configureProvider(InstitutionalBindingFixture $f, string $provider, array $input): array
    {
        $version = (int) $f->settings->settings($provider)['version'];
        $r = $f->setup->review($provider, $version, $input, 'Fictional revised institutional connection.');
        return $f->setup->confirm(
            $provider,
            $version,
            $input,
            'Fictional revised institutional connection.',
            new EntityId($r['operation_id']),
            $r['review_token']
        );
    }

    public function testUnlinkAndOriginalRetryPreserveOwnershipAndCannotTransferAnIdentity(): void
    {
        $f = $this->fixture();
        $p = $f->person();
        $other = $f->person();
        $f->configure();
        $input = $f->input($p);
        $r = $f->service()->review($p->id, 0, $input, 'Fictional first link.');
        $confirm = fn() => $f->service()->confirm(
            $p->id,
            0,
            $input,
            'Fictional first link.',
            new EntityId($r['operation_id']),
            $r['review_token']
        );
        $original = $confirm();
        $this->accept($f, $p, $this->unlinked(), 1);
        $before = $f->people->sis->sql->rows('sis_history_events');
        $f->people->sis->clock->time = $f->people->sis->clock->time->modify('+2 days');
        self::assertSame($original, $confirm());
        self::assertFalse($f->service()->context($p->id)['providers'][0]['linked']);
        self::assertSame($before, $f->people->sis->sql->rows('sis_history_events'));
        $this->expectException(AccessDeniedException::class);
        $f->service()->review($other->id, 0, $f->input($other), 'Fictional prohibited reassignment.');
    }

    public function testGoogleAndMicrosoftAreSeparateAndUnlinkingAllowsDisabledAccounts(): void
    {
        $f = $this->fixture();
        $p = $f->person();
        $f->configure();
        $f->configure('microsoft');
        $this->accept($f, $p, $f->input($p));
        $this->accept($f, $p, $f->input($p, 'microsoft'), 1);
        $context = $f->service()->context($p->id);
        self::assertTrue($context['providers'][0]['linked']);
        self::assertTrue($context['providers'][1]['linked']);
        $account = $f->people->accounts->view($p->id);
        $f->people->accounts->signIn($p->id, false, $account['version'], EntityId::generate(), 'Fictional disable.');
        $this->accept($f, $p, $this->unlinked('microsoft'), 2);
        $context = $f->service()->context($p->id);
        self::assertFalse($context['sign_in_enabled']);
        self::assertTrue($context['providers'][0]['linked']);
        self::assertFalse($context['providers'][1]['linked']);
    }

    public function testASecretRotationKeepsTrustButClientRemovalOrReplacementCannotRestoreOldTrust(): void
    {
        $f = $this->fixture();
        $p = $f->person();
        $input = $f->configure();
        $this->accept($f, $p, $f->input($p));
        $old = $f->data->configuration($f->settings->settings('google'))['connection']['trust_id'];
        $input['client_secret'] = 'Fictional-rotated-client-secret';
        $this->configureProvider($f, 'google', $input);
        self::assertSame($old, $f->data->configuration($f->settings->settings('google'))['connection']['trust_id']);
        self::assertTrue($f->service()->context($p->id)['providers'][0]['connection_matches']);
        $input['client_id'] = 'fictional-replacement-client';
        $this->configureProvider($f, 'google', $input);
        $input['client_id'] = 'fictional-client.apps.googleusercontent.com';
        $this->configureProvider($f, 'google', $input);
        self::assertNotSame($old, $f->data->configuration($f->settings->settings('google'))['connection']['trust_id']);
        self::assertFalse($f->service()->context($p->id)['providers'][0]['connection_matches']);
        $this->accept($f, $p, $this->unlinked(), 1);
        $this->accept($f, $p, $f->input($p), 2);
        self::assertTrue($f->service()->context($p->id)['providers'][0]['connection_matches']);
        $this->configureProvider($f, 'google', [
            'enabled' => false, 'students_enabled' => false, 'remove_credentials' => true,
            'client_id' => '', 'client_secret' => '', 'authority' => '', 'email_domains' => []]);
        $this->configureProvider($f, 'google', $input);
        self::assertFalse($f->service()->context($p->id)['providers'][0]['connection_matches']);
    }

    public function testInternalGuardRequiresTheBoundSubjectAndCurrentEnabledAudienceBeforeAcceptance(): void
    {
        $f = $this->fixture();
        $p = $f->person();
        $setup = $f->configure();
        $input = $f->input($p);
        $this->accept($f, $p, $input);
        $identity = new InstitutionalIdentity(
            'google',
            'https://accounts.google.com',
            $input['subject'],
            $input['provider_email']
        );
        $called = false;
        try {
            $f->guard()->withAccount($identity, function () use (&$called): void {
                $called = true;
            });
            self::fail('An off provider supplied sign-in authority.');
        } catch (AccessDeniedException) {
            self::assertFalse($called);
        }
        $setup['enabled'] = true;
        $this->configureProvider($f, 'google', $setup);
        $before = $f->people->sis->sql->rows('sis_history_events');
        $user = $f->guard()->withAccount($identity, static fn($authority) => $authority->account->user->value);
        self::assertSame($p->ownerUserId->value, $user);
        self::assertSame($before, $f->people->sis->sql->rows('sis_history_events'));
        $wrong = new InstitutionalIdentity(
            'google',
            'https://accounts.google.com',
            'fictional-unlinked-subject',
            $input['provider_email']
        );
        $this->expectException(AccessDeniedException::class);
        $f->guard()->withAccount($wrong, static fn() => true);
    }

    public function testInternalGuardRollsBackAcceptanceWhenTheAccountIsDisabledDuringItsCallback(): void
    {
        $f = $this->fixture();
        $p = $f->person();
        $setup = $f->configure();
        $setup['enabled'] = true;
        $this->configureProvider($f, 'google', $setup);
        $input = $f->input($p);
        $this->accept($f, $p, $input);
        $identity = new InstitutionalIdentity(
            'google',
            'https://accounts.google.com',
            $input['subject'],
            $input['provider_email']
        );
        $before = $f->people->sis->sql->rows('sis_history_events');
        try {
            $f->guard()->withAccount($identity, function () use ($f, $p): void {
                $account = $f->people->accounts->view($p->id);
                $f->people->accounts->signIn(
                    $p->id,
                    false,
                    $account['version'],
                    EntityId::generate(),
                    'Fictional nested disable.'
                );
            });
            self::fail('Changed account state passed acceptance.');
        } catch (AccessDeniedException) {
            self::assertSame($before, $f->people->sis->sql->rows('sis_history_events'));
            self::assertTrue($f->people->accounts->view($p->id)['sign_in_enabled']);
        }
    }

    public static function malformed(): iterable
    {
        foreach (
            [
                ['verified_identity', false], ['provider_email', 'other@example.invalid'],
                ['subject', 'staff@example.invalid'], ['subject', ''], ['evidence_reference', ''],
                ['action', 'replace'], ['provider', 'arbitrary'], ['extra', 'ignored'],
            ] as $i => $pair
        ) {
            yield (string) $i => $pair;
        }
    }

    #[DataProvider('malformed')]
    public function testUnverifiedOrMismatchedInputCannotRecordBindingFacts(string $field, mixed $value): void
    {
        $f = $this->fixture();
        $p = $f->person();
        $f->configure();
        $input = $f->input($p);
        $input[$field] = $value;
        $before = $f->people->sis->sql->rows('sis_history_events');
        try {
            $f->service()->review($p->id, 0, $input, 'Fictional invalid input.');
            self::fail('Invalid identity was reviewed.');
        } catch (\InvalidArgumentException) {
            self::assertSame($before, $f->people->sis->sql->rows('sis_history_events'));
        }
    }

    public static function movements(): iterable
    {
        foreach (['sso.bindings_read', 'sso.binding_reviewed', 'sso.binding_recorded'] as $phase) {
            foreach (['audit', 'actor', 'authority', 'person', 'credential', 'settings', 'expiry'] as $movement) {
                yield $phase . '-' . $movement => [$phase, $movement];
            }
        }
    }

    #[DataProvider('movements')]
    public function testFinalAuditAndSourceChecksRejectFalseCompletion(string $phase, string $movement): void
    {
        $f = $this->fixture();
        $p = $f->person();
        $setup = $f->configure();
        $input = $f->input($p);
        $r = $f->service()->review($p->id, 0, $input, 'Fictional mapping.');
        $before = $f->people->sis->sql->rows('sis_history_events');
        $actor = $f->people->sis->access->actor;
        $triggered = false;
        $audit = $this->createStub(AuditTrail::class);
        $audit->method('record')->willReturnCallback(function (
            EntityId $who,
            string $action
        ) use (
            $f,
            $p,
            $phase,
            $movement,
            $setup,
            &$triggered,
        ): void {
            if ($action !== $phase) {
                return;
            }
            $triggered = true;
            $s = $f->people->sis;
            match ($movement) {
                'audit' => throw new \RuntimeException('Fictional audit failure.'),
                'actor' => $s->access->actor = $s->user(),
                'authority' => $f->people->access->assign(
                    GrantKind::UserRole,
                    $who, $f->people->access->roleNamed('super')->id, false
                ),
                'person' => $s->sql->update(
                    'sis_persons',
                    ['owner_user_id' => $s->user()->value], ['id' => $p->id->value]
                ),
                'credential' => $f->people->accounts->password($p->id, 'fictional-changed-password-at-audit',
                    $f->people->accounts->view($p->id)['version']),
                'settings' => $this->configureProvider($f, 'google', $setup),
                'expiry' => $s->clock->time = $s->clock->time->modify('+20 minutes'),
            };
        });
        try {
            $service = $f->service($audit);
            match ($phase) {
                'sso.bindings_read' => $service->context($p->id),
                'sso.binding_reviewed' => $service->review($p->id, 0, $input, 'Fictional mapping.'),
                default => $service->confirm(
                    $p->id,
                    0,
                    $input,
                    'Fictional mapping.',
                    new EntityId($r['operation_id']),
                    $r['review_token']
                ),
            };
            if ($phase === 'sso.bindings_read' && $movement === 'expiry') {
                self::assertSame($before, $s = $f->people->sis->sql->rows('sis_history_events'));
                return;
            }
            self::fail('Stale context returned false completion.');
        } catch (\PHPUnit\Framework\AssertionFailedError $e) {
            throw $e;
        } catch (\Throwable) {
            self::assertSame($before, $f->people->sis->sql->rows('sis_history_events'));
        } finally {
            $f->people->sis->access->actor = $actor;
            self::assertTrue($triggered, 'The intended final audit boundary was not reached.');
        }
    }

    public function testStudentOptInUsesTheActualOwnedCapabilityAndStillGrantsNoWorkspaceAccess(): void
    {
        $f = $this->fixture();
        $p = $f->person();
        $s = $f->people->sis;
        $f->people->access->assign(
            GrantKind::UserRole,
            $p->ownerUserId,
            $f->people->access->roleNamed('staff')->id,
            false
        );
        $f->people->access->assign(
            GrantKind::UserRole,
            $p->ownerUserId,
            $f->people->access->roleNamed('student')->id,
            true
        );
        $a = $s->legacyApplication($p->id, $s->program, $s->term);
        $s->legacyAdmissionDecision($a->id, true);
        $s->legacyStudent($a->id);
        $setup = $f->configure();
        self::assertFalse($f->service()->context($p->id)['providers'][0]['eligible']);
        $setup['students_enabled'] = true;
        $setup['enabled'] = true;
        $this->configureProvider($f, 'google', $setup);
        $input = $f->input($p);
        $this->accept($f, $p, $input);
        $identity = new InstitutionalIdentity(
            'google',
            'https://accounts.google.com',
            $input['subject'],
            $input['provider_email']
        );
        self::assertSame($p->ownerUserId->value, $f->guard()->withAccount(
            $identity,
            static fn($bound) => $bound->account->user->value
        ));
        self::assertFalse($f->people->access->allows($p->ownerUserId->value, 'admin:dashboard'));
        $setup['students_enabled'] = false;
        $this->configureProvider($f, 'google', $setup);
        $this->expectException(AccessDeniedException::class);
        $f->guard()->withAccount($identity, static fn() => true);
    }

    public function testExistingLinksDoNotFollowAChangedAccountEmailWithoutReview(): void
    {
        $f = $this->fixture();
        $p = $f->person();
        $setup = $f->configure();
        $setup['enabled'] = true;
        $this->configureProvider($f, 'google', $setup);
        $input = $f->input($p);
        $this->accept($f, $p, $input);
        $f->people->accounts->email($p->id, 'changed@example.invalid', $f->people->accounts->view($p->id)['version']);
        self::assertFalse($f->service()->context($p->id)['providers'][0]['email_matches']);
        $this->expectException(AccessDeniedException::class);
        $f->guard()->withAccount(new InstitutionalIdentity(
            'google',
            'https://accounts.google.com',
            $input['subject'],
            'changed@example.invalid'
        ), static fn() => true);
    }

    public function testDelegatedLinkDutyCannotEditAProtectedSuperAccount(): void
    {
        $f = $this->fixture();
        $p = $f->person();
        $operator = $f->person();
        $f->configure();
        $f->people->access->assign(
            GrantKind::UserRole,
            $p->ownerUserId,
            $f->people->access->roleNamed('super')->id,
            true
        );
        foreach (['admin:sso:link', 'sis:person:manage', 'admin:edit:user'] as $name) {
            $id = new EntityId($f->people->sis->sql->one('sis_access_permissions', ['name' => $name])['id']);
            $f->people->access->assign(GrantKind::UserPermission, $operator->ownerUserId, $id, true);
        }
        $f->people->sis->access->actor = $operator->ownerUserId;
        $this->expectException(AccessDeniedException::class);
        $f->service()->context($p->id);
    }
}
