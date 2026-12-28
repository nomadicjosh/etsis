<?php

declare(strict_types=1);

namespace Domain\User\ValueObject;

/**
 * A coarse browser and system family, such as "firefox:windows", taken from the user agent at sign-in. Only these two
 * codes are kept, inside the sealed notice; the user agent itself is never stored. Either part may be "unknown".
 */
final readonly class BrowserLabel
{
    private const array BROWSERS = [
        // Order matters: these user agents also name the engines they are built on.
        'edge' => '#\bEdg(e|A|iOS)?/#',
        'opera' => '#\b(OPR|Opera)/#',
        'samsung' => '#\bSamsungBrowser/#',
        'firefox' => '#\b(Firefox|FxiOS)/#',
        'chrome' => '#\b(Chrome|CriOS|Chromium)/#',
        'safari' => '#\bVersion/[\d.]+.*\bSafari/#',
    ];
    private const array SYSTEMS = [
        'iphone' => '#\biPhone\b#',
        'ipad' => '#\biPad\b#',
        'android' => '#\bAndroid\b#',
        'chromeos' => '#\bCrOS\b#',
        'windows' => '#\bWindows\b#',
        'macos' => '#\bMac OS X\b|\bMacintosh\b#',
        'linux' => '#\bLinux\b#',
    ];

    private function __construct(public string $browser, public string $system)
    {
    }

    public static function from(?string $userAgent): self
    {
        $agent = is_string($userAgent) ? substr($userAgent, 0, 512) : '';
        return new self(self::first(self::BROWSERS, $agent), self::first(self::SYSTEMS, $agent));
    }

    /** Reads a stored code back, refusing anything that is not one of the known families. */
    public static function stored(mixed $code): self
    {
        [$browser, $system] = is_string($code) && substr_count($code, ':') === 1
        ? explode(':', $code) : ['unknown', 'unknown'];
        return new self(
            isset(self::BROWSERS[$browser]) ? $browser : 'unknown',
            isset(self::SYSTEMS[$system]) ? $system : 'unknown',
        );
    }

    public function code(): string
    {
        return $this->browser . ':' . $this->system;
    }

    /** Proper names; they are not translated. Null when the family is unknown. */
    public function browserName(): ?string
    {
        return [
            'edge' => 'Microsoft Edge', 'opera' => 'Opera', 'samsung' => 'Samsung Internet', 'firefox' => 'Firefox',
            'chrome' => 'Chrome', 'safari' => 'Safari',
        ][$this->browser] ?? null;
    }

    public function systemName(): ?string
    {
        return [
            'iphone' => 'iPhone', 'ipad' => 'iPad', 'android' => 'Android', 'chromeos' => 'ChromeOS',
            'windows' => 'Windows', 'macos' => 'macOS', 'linux' => 'Linux',
        ][$this->system] ?? null;
    }

    /** @param array<string,string> $patterns */
    private static function first(array $patterns, string $agent): string
    {
        foreach ($patterns as $code => $pattern) {
            if (preg_match($pattern, $agent) === 1) {
                return $code;
            }
        }
        return 'unknown';
    }
}
