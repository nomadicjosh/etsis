<?php

declare(strict_types=1);

namespace Application\Http\Security;

use Domain\User\Service\SignInBrowsers;
use Psr\Http\Message\ServerRequestInterface;
use Qubus\Http\Cookies\{SameSite, SetCookieCollection};

/**
 * The browser's own random token for new-browser sign-in notices. It is not a session and grants nothing: host-only,
 * Secure, HttpOnly and SameSite=Lax, refreshed for 180 days at each sign-in. It never leaves this cookie.
 */
final class SignInBrowserCookie
{
    public const string NAME = '__Host-ETSIS_BROWSER';

    public static function read(ServerRequestInterface $request): ?string
    {
        $value = $request->getCookieParams()[self::NAME] ?? null;
        return is_string($value) && preg_match(SignInBrowsers::TOKEN, $value) === 1 ? $value : null;
    }

    /** The browser's existing token, or a new random one for a browser not seen before. */
    public static function readOrCreate(ServerRequestInterface $request): string
    {
        return self::read($request) ?? SignInBrowsers::token();
    }

    public static function cookie(#[\SensitiveParameter] string $token, int $now): SetCookieCollection
    {
        return SetCookieCollection::create(self::NAME, $token)->withPath('/')->withSecure()->withHttpOnly()
            ->withSameSite(SameSite::lax())->withExpires($now + SignInBrowsers::UNUSED_SECONDS)
            ->withMaxAge(SignInBrowsers::UNUSED_SECONDS);
    }
}
