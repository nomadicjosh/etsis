<?php

declare(strict_types=1);

use Application\Service\WebsiteManager;
use PHPUnit\Framework\TestCase;
use Qubus\Http\ServerRequest;

final class WebsiteManagerMethodTest extends TestCase
{
    public function testPageDeletionIsRefusedOnSafeMethodsBeforeAnyPageLookup(): void
    {
        foreach (['GET', 'HEAD', 'OPTIONS'] as $method) {
            $request = new ServerRequest(
                [],
                [],
                '/admin/manager/?route=page_settings&action=destroy&page=1',
                $method,
            )->withQueryParams(['route' => 'page_settings', 'action' => 'destroy', 'page' => '1']);

            $response = new WebsiteManager()->handleRequest($request, 'page_settings', 'destroy');

            self::assertSame(405, $response->getStatusCode(), $method);
            self::assertSame('POST', $response->getHeaderLine('Allow'), $method);
        }
    }
}
