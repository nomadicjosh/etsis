<?php

declare(strict_types=1);

namespace Tests\Integration;

use CampusFixture;
use Application\Http\Controller\CampusPortalController;
use Application\View\CampusRenderer;
use Codefy\Framework\Auth\Gate;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;
use Qubus\Config\Collection;
use Qubus\Config\ConfigContainer;
use Qubus\Http\ServerRequest;

use function Codefy\Framework\Helpers\get_fresh_bootstrap;

final class PortalAuthenticationTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        require_once dirname(__DIR__) . '/Support/CampusFixture.php';
        require_once dirname(__DIR__) . '/Support/ProgramDiscoveryFixture.php';
        require_once dirname(__DIR__) . '/Support/ServiceBuses.php';
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testPortalShowsTheSavedInstitutionNameEscapedInsteadOfTheConfiguredPortalName(): void
    {
        $config = Collection::factory([]);
        $config->setConfigKey('app', ['language' => 'en', 'charset' => 'UTF-8', 'locale_domain' => 'etsis']);
        $config->setConfigKey('portal', ['name' => 'Fictional configured', 'theme' => 'campus-harbor',
            'tagline' => '']);
        $config->setConfigKey('auth', ['login_route' => 'campus-sign-in', 'password_min_length' => 26,
            'username_min_length' => 6]);
        $app = get_fresh_bootstrap();
        $app->delegate(ConfigContainer::class, static fn () => $config);
        $app->delegate('codefy.config', static fn () => $config);
        $gate = $this->createStub(Gate::class);
        $gate->method('isLoggedIn')->willReturn(false);
        $named = new class implements \Domain\Shared\Service\InstitutionIdentity {
            public function name(): ?string
            {
                return 'Fictional <Harbor> & College';
            }
        };
        $html = (string) new CampusRenderer($config, $gate, institution: $named)
            ->render('not-found', 'Fictional missing page')->getBody();
        self::assertStringContainsString(
            '<title>Fictional missing page · Fictional &lt;Harbor&gt; &amp; College</title>',
            $html,
        );
        self::assertStringNotContainsString('Fictional <Harbor>', $html);
        self::assertStringNotContainsString('Fictional configured', $html);
        $unset = new class implements \Domain\Shared\Service\InstitutionIdentity {
            public function name(): ?string
            {
                return null;
            }
        };
        $fallback = (string) new CampusRenderer($config, $gate, institution: $unset)
            ->render('not-found', 'Fictional missing page')->getBody();
        self::assertStringContainsString('<title>Fictional missing page · Fictional configured</title>', $fallback);
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testPortalUsesTheConfiguredSignInRouteForLinksAndGuestRedirects(): void
    {
        $config = Collection::factory([]);
        $config->setConfigKey('app', ['language' => 'en', 'charset' => 'UTF-8', 'locale_domain' => 'etsis']);
        $config->setConfigKey('portal', ['name' => 'Fictional campus', 'theme' => 'campus-harbor', 'tagline' => '']);
        $config->setConfigKey('auth', ['login_route' => 'campus-sign-in', 'password_min_length' => 26,
            'username_min_length' => 6]);
        $app = get_fresh_bootstrap();
        $app->delegate(ConfigContainer::class, static fn () => $config);
        $app->delegate('codefy.config', static fn () => $config);
        $gate = $this->createStub(Gate::class);
        $gate->method('isLoggedIn')->willReturn(false);
        $renderer = new CampusRenderer($config, $gate);
        $response = $renderer->render('home', 'Fictional welcome', ['programs' => [], 'news' => []]);
        self::assertStringContainsString('href="/campus-sign-in/"', (string) $response->getBody());
        $campus = new CampusFixture();
        $discovery = new \Tests\Support\ProgramDiscoveryFixture($campus->sis);
        $buses = new \ServiceBuses($campus->service, $discovery->service());
        $controller = new CampusPortalController($buses->commands(), $buses->queries(), $renderer, $gate);
        self::assertSame('/campus-sign-in/', $controller->student(new ServerRequest())->getHeaderLine('Location'));
        self::assertSame('/campus-sign-in/', $controller->admissionsUpdates()->getHeaderLine('Location'));
        self::assertSame('/campus-sign-in/', $controller->landing(new ServerRequest())
            ->getHeaderLine('Location'));
        $target = new \Domain\Shared\ValueObject\EntityId('7ZZZZZZZZZZZZZZZZZZZZZZZZZ');
        for ($i = 0; $i < 101; ++$i) {
            $year = 2028 + $i;
            $campus->sis->sql->insert('sis_terms', [
                'id' => \Domain\Shared\ValueObject\EntityId::generate()->value,
                'code' => $year . 'FA',
                'starts_on' => $year . '-08-01',
                'ends_on' => $year . '-12-20',
                'add_drop_ends_on' => $year . '-08-15',
            ]);
            $campus->sis->sql->insert('sis_programs', [
                'id' => \Domain\Shared\ValueObject\EntityId::generate()->value,
                'code' => 'FICTIONAL.PAGE.' . $i, 'title' => 'Fictional catalog option ' . $i,
            ]);
        }
        $campus->sis->sql->insert('sis_programs', ['id' => $target->value,
            'code' => 'FICTIONAL.TARGET', 'title' => 'Fictional selection beyond the initial program page']);
        $term = $campus->sis->term->value;
        $request = new ServerRequest([], [], '/portal/apply/', 'GET')->withQueryParams([
            'program' => $target->value,
            'term' => $term,
        ]);
        self::assertStringNotContainsString($term, (string) $controller->catalog(new ServerRequest())->getBody());
        self::assertStringContainsString($term, (string) $controller->catalog($request)->getBody());
        $application = $controller->apply($request);
        self::assertStringContainsString($term, (string) $application->getBody());
        self::assertStringContainsString(
            'Fictional selection beyond the initial program page',
            (string) $application->getBody()
        );
    }
}
