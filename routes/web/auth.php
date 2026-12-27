<?php

declare(strict_types=1);

use Qubus\Routing\Route\RouteGroup;

use function Codefy\Framework\Helpers\config;

//Dynamic route for login.
$loginRoute = config(key: 'auth.login_route');

return function (\Qubus\Routing\Psr7Router $router) use ($loginRoute) {
    $router->map(['GET'], '/.well-known/etsis-desktop', 'DesktopDiscoveryController@discover')
        ->name('desktop.discovery');

    $router->group('', function (RouteGroup $group1) use ($loginRoute) {
        $group1->map(verbs: ['GET'], uri: "/{$loginRoute}/", callback: 'AuthController@login')
            ->name('auth.login');

        $group1->map(verbs: ['POST'], uri: '/auth/', callback: 'AuthController@auth')
            ->name('auth')
            ->middleware(['rate.limiter', 'user.authenticate', 'user.session']);

        $group1->map(['POST'], '/auth/sso/{provider}/start/', 'InstitutionalSsoController@start')
            ->name('auth.sso.start')->middleware(['institutional.throttle']);
        $group1->map(['GET'], '/auth/sso/{provider}/callback/', 'InstitutionalSsoController@callback')
            ->name('auth.sso.callback')->middleware(['institutional.throttle']);
        $group1->map(['POST'], '/auth/sso/cancel/', 'InstitutionalSsoController@cancel')
            ->name('auth.sso.cancel')->middleware(['institutional.throttle']);

        $group1->map(verbs: ['GET'], uri: '/logout/', callback: 'AuthController@confirmLogout')
            ->name('auth.logout.confirm');

        $group1->map(verbs: ['POST'], uri: '/logout/', callback: 'AuthController@logout')
            ->name('auth.logout')
            ->middleware(['user.session.expire']);
    });
};
