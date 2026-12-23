<?php

declare(strict_types=1);

namespace Tests\Integration;

use Domain\Shared\Exception\RecordNotFoundException;
use Domain\Shared\ValueObject\EntityId;
use Domain\User\Command\{BeginInstitutionalSignInCommand, CompleteInstitutionalSignInCommand};
use Domain\User\Query\{InstitutionalAuthorizationQuery, InstitutionalSessionQuery};
use Domain\User\Service\{InstitutionalSignInException, InstitutionalSignInHandoff};
use Domain\User\ValueObject\{InstitutionalLoginCookie, InstitutionalSessionReceipt, InstitutionalSignInSecret,
VerifiedLoginCookie};
use PHPUnit\Framework\TestCase;
use Tests\Support\InstitutionalAttemptFixture;

final class InstitutionalSignInReadBackTest extends TestCase
{
    public function testStartedAttemptReadsBackWithTheCallerSecretAndRecordsNothing(): void
    {
        require_once dirname(__DIR__) . '/Support/InstitutionalAttemptFixture.php';
        $f = new InstitutionalAttemptFixture('google');
        $service = $f->service();
        $secret = InstitutionalSignInSecret::generate();
        try {
            $service->started('google', $secret->value);
            self::fail('No attempt was started yet.');
        } catch (RecordNotFoundException) {
        }
        $begun = $service->begin('google', null, $secret->value);
        self::assertSame($secret->value, $begun->browserSecret);
        $sql = $f->bindings->people->sis->sql;
        $rows = $sql->rows('sis_sso_attempts');
        $started = $service->started('google', $secret->value);
        self::assertSame($begun->authorizationUrl, $started->authorizationUrl);
        self::assertSame($begun->stateHash, $started->stateHash);
        self::assertSame($begun->expiresAt, $started->expiresAt);
        self::assertSame($rows, $sql->rows('sis_sso_attempts'));
        $this->expectException(RecordNotFoundException::class);
        $service->started('google', InstitutionalSignInSecret::generate()->value);
    }

    public function testStartRefusesAMalformedCallerSecret(): void
    {
        require_once dirname(__DIR__) . '/Support/InstitutionalAttemptFixture.php';
        $f = new InstitutionalAttemptFixture('google');
        $this->expectException(InstitutionalSignInException::class);
        $f->service()->begin('google', null, 'not-a-secret');
    }

    public function testReadBacksAreSealedTakeOnceAndMessagesHideTheirSecrets(): void
    {
        $secret = InstitutionalSignInSecret::generate();
        $cookie = new InstitutionalLoginCookie('fictional-cookie-envelope', new VerifiedLoginCookie(
            hash('sha256', 'fictional-cookie-envelope'),
            hash('sha256', 'fictional-token'),
            time() + 600,
            EntityId::generate(),
            'google'
        ));
        $receipt = InstitutionalSessionReceipt::seal($secret, $cookie);
        self::assertStringNotContainsString('fictional-cookie-envelope', $receipt->sealed);
        self::assertEquals($cookie, $receipt->open($secret));
        try {
            $receipt->open(InstitutionalSignInSecret::generate());
            self::fail('Another secret must not open the handoff.');
        } catch (\InvalidArgumentException) {
        }
        $handoff = new InstitutionalSignInHandoff();
        $handoff->deposit($secret->hash(), $receipt->sealed);
        self::assertSame($receipt->sealed, $handoff->take($secret->hash()));
        try {
            $handoff->take($secret->hash());
            self::fail('A handoff is read once.');
        } catch (RecordNotFoundException) {
        }
        $messages = [
            $secret,
            new BeginInstitutionalSignInCommand('google', $secret, null, null),
            new InstitutionalAuthorizationQuery('google', $secret),
            new CompleteInstitutionalSignInCommand('google', 'state', 'fictional-code', $secret->value, null, $secret),
            new InstitutionalSessionQuery($secret),
        ];
        foreach ($messages as $message) {
            self::assertStringNotContainsString($secret->value, print_r($message, true));
            self::assertStringNotContainsString($secret->value, var_export(json_encode($message), true));
        }
    }
}
