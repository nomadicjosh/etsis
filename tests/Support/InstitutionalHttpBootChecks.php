<?php

declare(strict_types=1);

// Real routes and middleware, isolated SQLite and the parent's fictional provider; never external IO.
$app->configContainer->setConfigKey('throttle', ['institutional' => ['max_attempts' => 100]]);
$ssoRequest = static function (
    string $path,
    string $method = 'GET',
    array $cookies = [],
    array $body = [],
    bool $csrf = true,
) use ($request): \Qubus\Http\ServerRequest {
    parse_str(parse_url($path, PHP_URL_QUERY) ?: '', $query);
    return $request($path, $method, body: $body, csrf: $csrf)->withCookieParams($cookies)->withQueryParams($query);
};
$app->make(\Codefy\Framework\Http\Middleware\Csrf\CsrfTokenMiddleware::class);
$loginPage = $app->router->match($ssoRequest('/login/?switch=1', cookies: ['USERSESSID' => $first]));
if (
    $loginPage->getStatusCode() !== 200
    || !str_contains((string) $loginPage->getBody(), 'Continue with Google')
    || str_contains((string) $loginPage->getBody(), 'Continue with Microsoft')
    || $loginPage->getHeaderLine('Referrer-Policy') !== 'no-referrer'
    || !str_contains(
        $loginPage->getHeaderLine('Content-Security-Policy'),
        "form-action 'self' https://accounts.google.com https://login.microsoftonline.com"
    )
) {
    throw new RuntimeException('Actual Login did not offer only the enabled configured provider with safe policy.');
}
$ssoBegin = static function (array $cookies = []) use ($app, $ssoRequest): array {
    $start = $app->router->match($ssoRequest('/auth/sso/google/start/', 'POST', $cookies));
    $pending = \Qubus\Http\Cookies\SetCookies::fromResponse($start)->get(
        \Application\Http\Security\InstitutionalBrowserCookies::NAME
    );
    parse_str(parse_url($start->getHeaderLine('Location'), PHP_URL_QUERY) ?: '', $query);
    if ($start->getStatusCode() !== 303 || $pending === null || !isset($query['state'])) {
        throw new RuntimeException('Actual institutional initiation failed.');
    }
    return [$cookies + [$pending->getName() => $pending->getValue()], $query['state']];
};
foreach (['/auth/sso/google/start/', '/auth/sso/cancel/'] as $path) {
    $denied = $app->router->match($ssoRequest($path, 'POST', csrf: false));
    if (
        $denied->getStatusCode() !== 403 || $denied->getHeaderLine('Referrer-Policy') !== 'no-referrer'
        || !str_contains($denied->getHeaderLine('Cache-Control'), 'private, no-store')
        || $denied->hasHeader('phpdebugbar-id')
    ) {
        throw new RuntimeException('Institutional browser mutations lost CSRF or private error headers.');
    }
}
[$pending, $state] = $ssoBegin(['USERSESSID' => $first]);
$callbackPath = '/auth/sso/google/callback/?state=' . $state . '&code=fictional-http-code';
$finish = $app->router->match($ssoRequest($callbackPath, cookies: $pending, csrf: false));
$httpCookie = $cookieFrom($finish);
if (
    $finish->getStatusCode() !== 303 || $httpCookie === null
    || $finish->getHeaderLine('Location') !== '/portal/sign-in/'
    || $finish->getHeaderLine('Referrer-Policy') !== 'no-referrer'
    || $finish->hasHeader('phpdebugbar-id')
    || $app->router->match($request('/portal/session-probe/', cookie: $httpCookie))->getStatusCode() !== 200
    || $app->router->match($request('/portal/session-probe/', cookie: $first))->getStatusCode() !== 403
) {
    throw new RuntimeException('Actual callback failed secure session delivery or previous-browser replacement.');
}
// Restore the operator through the real password workflow, keeping the original binding tests independent.
$restore = $app->router->match($request('/auth/', 'POST', body: $credentials));
$first = $cookieFrom($restore);
if (
    $first === null
    || $app->router->match($request('/portal/session-probe/', cookie: $first))->getStatusCode() !== 200
) {
    throw new RuntimeException('Ordinary password recovery failed after institutional account switching.');
}
[$pending, $state] = $ssoBegin();
$cancel = $app->router->match($ssoRequest('/auth/sso/cancel/', 'POST', $pending));
if (
    $cancel->getStatusCode() !== 303
    || $app->router->match($ssoRequest(
        '/auth/sso/google/callback/?state=' . $state . '&code=fictional-code',
        cookies: $pending,
        csrf: false
    ))->getHeaderLine('Location') !== '/login/?notice=institutional'
) {
    throw new RuntimeException('Actual cancelled callback could still complete.');
}
foreach (['password', 'logout'] as $action) {
    [$pending, $state] = $ssoBegin(['USERSESSID' => $first]);
    $mutation = $app->router->match($ssoRequest(
        $action === 'password' ? '/auth/' : '/logout/',
        'POST',
        $pending,
        $action === 'password' ? $credentials : []
    ));
    if (
        $mutation->getStatusCode() !== 302
        || $sis->sql->rows('sis_sso_attempts') !== []
        || \Qubus\Http\Cookies\SetCookies::fromResponse($mutation)->get(
            \Application\Http\Security\InstitutionalBrowserCookies::NAME
        )?->getMaxAge() !== 0
    ) {
        throw new RuntimeException('Password login/logout did not cancel the browser institutional attempt.');
    }
    $first = $cookieFrom($app->router->match($request('/auth/', 'POST', body: $credentials)));
}
$currentProbe = $app->router->match($request('/portal/session-probe/', cookie: $first));
$firstRef = json_decode((string) $currentProbe->getBody(), true, flags: JSON_THROW_ON_ERROR)['reference'];
