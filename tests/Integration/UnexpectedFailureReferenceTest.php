<?php

declare(strict_types=1);

namespace Tests\Integration;

use Application\Http\Middleware\SisPrivacyMiddleware;
use Laminas\Diactoros\ServerRequest;
use PDOException;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use RuntimeException;

final class UnexpectedFailureReferenceTest extends TestCase
{
    public function testAnUnexpectedFailureGivesAReferenceAndLogsOnlyStructuralFacts(): void
    {
        $failure = new PDOException(
            'SQLSTATE[42703]: column "fictional_column" does not exist; Avery Fictional 000-00-0000'
        );
        $reflection = new \ReflectionProperty(\Exception::class, 'code');
        $reflection->setValue($failure, '42703');

        $thrown = new RuntimeException('Avery Fictional owes 100.00', 0, $failure);
        $this->expectErrorLog();
        $response = $this->process($thrown);

        self::assertSame(500, $response->getStatusCode());
        $reference = $response->getHeaderLine('X-ETSIS-Incident');
        self::assertMatchesRegularExpression('/^[0-9a-f]{32}$/D', $reference);
        $body = (string) $response->getBody();
        self::assertStringContainsString('Support reference: ' . $reference, $body);
        self::assertStringNotContainsString('Avery', $body);
        self::assertSame('private, no-store, max-age=0', $response->getHeaderLine('Cache-Control'));

        $logged = SisPrivacyMiddleware::diagnostic($reference, $thrown);
        self::assertStringContainsString('etsis.unexpected_failure incident=' . $reference, $logged);
        self::assertStringContainsString('type=RuntimeException', $logged);
        self::assertStringContainsString('at=tests/Integration/UnexpectedFailureReferenceTest.php:', $logged);
        self::assertStringContainsString('caused_by=PDOException', $logged);
        self::assertStringNotContainsString('Avery', $logged);
        self::assertStringNotContainsString('fictional_column', $logged);
        self::assertStringNotContainsString('000-00-0000', $logged);
    }

    public function testADatabaseFailureRecordsItsSqlstateButNotItsMessage(): void
    {
        $failure = new PDOException('SQLSTATE[57014]: canceling statement for Avery Fictional');
        $reflection = new \ReflectionProperty(\Exception::class, 'code');
        $reflection->setValue($failure, '57014');

        $line = SisPrivacyMiddleware::diagnostic(str_repeat('a', 32), $failure);

        self::assertStringContainsString('type=PDOException', $line);
        self::assertStringContainsString('sqlstate=57014', $line);
        self::assertStringNotContainsString('Avery', $line);
        self::assertStringNotContainsString('canceling', $line);
    }

    public function testAnUntrustedIncidentHeaderIsNeverEchoed(): void
    {
        $this->expectErrorLog();
        $response = new SisPrivacyMiddleware()->process(
            new ServerRequest([], [], '/sis/ui/accounts/', 'GET')
                ->withHeader('Accept', 'application/json')
                ->withHeader('X-ETSIS-Incident', 'fictional-untrusted-reference'),
            $this->throwing(new RuntimeException('boom')),
        );

        self::assertNotSame('fictional-untrusted-reference', $response->getHeaderLine('X-ETSIS-Incident'));
        self::assertMatchesRegularExpression('/^[0-9a-f]{32}$/D', $response->getHeaderLine('X-ETSIS-Incident'));
    }

    private function process(\Throwable $failure): ResponseInterface
    {
        return new SisPrivacyMiddleware()->process(
            new ServerRequest([], [], '/sis/operations-console/', 'GET')->withHeader('Accept', 'application/json'),
            $this->throwing($failure),
        );
    }

    private function throwing(\Throwable $failure): RequestHandlerInterface
    {
        return new class ($failure) implements RequestHandlerInterface {
            public function __construct(private readonly \Throwable $failure)
            {
            }

            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                throw $this->failure;
            }
        };
    }
}
