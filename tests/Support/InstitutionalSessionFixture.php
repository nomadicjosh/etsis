<?php

declare(strict_types=1);

namespace Tests\Support;

use Domain\Audit\Repository\AuditTrail;
use Domain\Shared\Operations\{MaintenanceMode, MaintenanceState};
use Domain\User\Service\{InstitutionalLoginService, LoginSessionAuthority};
use Domain\User\ValueObject\{InstitutionalLoginCookie, VerifiedLoginCookie};
use Infrastructure\Security\{FrameworkInstitutionalCookieIssuer, FrameworkLoginCookieReader,
SqlLoginSessionRepository, SqlLoginAccountStateReader};
use Qubus\Config\Collection;

final class InstitutionalSessionFixture
{
    public InstitutionalAttemptFixture $attempt;
    public SqlLoginSessionRepository $sessions;
    public LoginSessionAuthority $authority;
    public FrameworkLoginCookieReader $reader;
    public Collection $config;
    public bool $paused = false;

    public function __construct(string $provider = 'google')
    {
        require_once __DIR__ . '/InstitutionalAttemptFixture.php';
        $this->attempt = new InstitutionalAttemptFixture($provider);
        $s = $this->attempt->bindings->people->sis;
        $s->clock->time = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        $this->config = Collection::factory([]);
        $this->config->setConfigKey('app', [
            'crypto_key' => \Defuse\Crypto\Key::createNewRandomKey()->saveToAsciiSafeString(),
        ]);
        $this->config->setConfigKey('auth', ['cookie_name' => 'USERSESSID']);
        $this->config->setConfigKey('cookies', ['lifetime' => 3600]);
        $this->sessions = new SqlLoginSessionRepository($s->sql, $s->dropCipher);
        $this->reader = new FrameworkLoginCookieReader($this->config, $s->clock);
        $this->authority = new LoginSessionAuthority(
            $this->sessions,
            new SqlLoginAccountStateReader($s->sql),
            $s->access,
            $s->transactions,
            $s->clock,
            $this->attempt->bindings->guard()
        );
    }

    public function service(?AuditTrail $audit = null): InstitutionalLoginService
    {
        $a = $this->attempt;
        $s = $a->bindings->people->sis;
        return new InstitutionalLoginService(
            $a->service(),
            new FrameworkInstitutionalCookieIssuer($s->sql, $this->config, $s->clock),
            $this->sessions,
            new SqlLoginAccountStateReader($s->sql),
            $a->bindings->people->access,
            $audit ?? $s->audit,
            new class ($this) implements MaintenanceMode {
                public function __construct(private InstitutionalSessionFixture $f)
                {
                }
                public function status(): MaintenanceState
                {
                    return $this->f->paused ? MaintenanceState::unavailable() : MaintenanceState::up();
                }
                public function down(int $retryAfter = 300, ?string $expectedRevision = null): MaintenanceState
                {
                    $this->f->paused = true;
                    return $this->status();
                }
                public function up(?string $expectedRevision = null): MaintenanceState
                {
                    $this->f->paused = false;
                    return $this->status();
                }
            },
            $s->clock
        );
    }

    public function login(?VerifiedLoginCookie $previous = null, ?AuditTrail $audit = null): InstitutionalLoginCookie
    {
        $a = $this->attempt;
        $request = $a->service()->begin($a->provider);
        return $this->service($audit)->exchange(
            $a->provider,
            $a->state($request),
            'fictional-code',
            $request->browserSecret,
            $previous
        );
    }
}
