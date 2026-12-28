<?php

declare(strict_types=1);

namespace Tests\Unit;

use Application\Http\Controller\DesktopDiscoveryController;
use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryBus;
use Domain\Shared\Query\InstitutionNameQuery;
use Domain\Shared\Query\InstitutionNameQueryHandler;
use Domain\Shared\Service\InstitutionIdentity;
use PHPUnit\Framework\TestCase;
use Qubus\Config\ConfigContainer;

final class DesktopDiscoveryControllerTest extends TestCase
{
    private function config(string $desktopName = ''): ConfigContainer
    {
        $config = $this->createStub(ConfigContainer::class);
        $config->method('getConfigKey')->willReturnCallback(
            static fn(string $key, mixed $default = null): mixed => $key === 'desktop.institution_name'
                ? $desktopName
                : $default,
        );

        return $config;
    }

    private function bus(?string $name): QueryBus
    {
        $identity = $this->createStub(InstitutionIdentity::class);
        $identity->method('name')->willReturn($name);
        $handler = new InstitutionNameQueryHandler($identity);

        return new readonly class ($handler) implements QueryBus {
            public function __construct(private InstitutionNameQueryHandler $handler)
            {
            }

            public function execute(Query $query): mixed
            {
                if (!$query instanceof InstitutionNameQuery) {
                    throw new \LogicException('Unexpected query.');
                }
                return $this->handler->handle($query);
            }
        };
    }

    private function discoveredName(DesktopDiscoveryController $controller): string
    {
        return json_decode((string) $controller->discover()->getBody(), true, flags: JSON_THROW_ON_ERROR)['name'];
    }

    public function testTheInstitutionNameComesThroughTheQueryBus(): void
    {
        self::assertSame(
            'Fictional Valley College',
            $this->discoveredName(
                new DesktopDiscoveryController($this->config(), $this->bus('Fictional Valley College')),
            ),
        );
    }

    public function testWithoutAnyNameTheGenericNameIsUsed(): void
    {
        $controller = new DesktopDiscoveryController($this->config(), $this->bus(null));
        self::assertSame('etSIS', $this->discoveredName($controller));
    }

    public function testTheDesktopSettingWinsAndLongNamesAreShortened(): void
    {
        self::assertSame(
            'Desktop Name',
            $this->discoveredName(new DesktopDiscoveryController($this->config('Desktop Name'), $this->bus('Other'))),
        );
        $controller = new DesktopDiscoveryController($this->config(), $this->bus(str_repeat('a', 120)));
        $long = $this->discoveredName($controller);
        self::assertSame(100, mb_strlen($long));
        self::assertStringEndsWith('…', $long);
    }

    public function testTheResponseIsNeverCached(): void
    {
        $response = new DesktopDiscoveryController($this->config(), $this->bus(null))->discover();
        self::assertSame('no-store', $response->getHeaderLine('Cache-Control'));
    }
}
