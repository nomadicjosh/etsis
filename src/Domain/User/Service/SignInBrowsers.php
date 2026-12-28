<?php

declare(strict_types=1);

namespace Domain\User\Service;

use Domain\Shared\Persistence\UnitOfWork;
use Domain\Shared\Service\Clock;
use Domain\Shared\ValueObject\EntityId;
use Domain\User\Repository\SignInBrowserRepository;
use Domain\User\ValueObject\BrowserLabel;
use InvalidArgumentException;

/**
 * Remembers the browsers an account signs in from, so a sign-in from a new one can be reported to the owner. A
 * browser is a random token in its own cookie; only a keyed hash of that token and the account is stored, so a token
 * copied to another account or read from the database identifies nothing. No IP address or user agent is kept.
 */
final readonly class SignInBrowsers
{
    public const string TOKEN = '/^[a-f0-9]{64}$/D';
    /** A browser unused for 180 days is forgotten; signing in from it again is reported as new. */
    public const int UNUSED_SECONDS = 15552000;
    /** At most twenty browsers are remembered per account; the least recently used is forgotten first. */
    public const int KEEP = 20;

    public function __construct(
        private SignInBrowserRepository $browsers,
        private AccountSecurityNotices $notices,
        private UnitOfWork $transactions,
        private Clock $clock,
        #[\SensitiveParameter] private string $key,
    ) {
    }

    /** A new random token for a browser that has none, as 64 lowercase hexadecimal characters. */
    public static function token(): string
    {
        return bin2hex(random_bytes(32));
    }

    /**
     * Records a signed-in browser. The account's first remembered browser is learned quietly, so signing in right
     * after account setup, or for the first time after this feature arrived, sends no notice.
     */
    public function recognize(EntityId $user, #[\SensitiveParameter] string $token, ?string $userAgent = null): void
    {
        if (preg_match(self::TOKEN, $token) !== 1) {
            throw new InvalidArgumentException('Invalid browser token.');
        }
        if (strlen($this->key) < 32) {
            // Without the application key a stored hash could be matched to a stolen token, so nothing is stored.
            throw new \DomainException('Remembered sign-in browsers require the application key.');
        }
        $hash = hash_hmac('sha256', 'etsis.sign-in-browser:' . $user->value . ':' . $token, $this->key);
        $label = BrowserLabel::from($userAgent);
        $this->transactions->run(function () use ($user, $hash, $label): void {
            $now = $this->clock->now()->getTimestamp();
            $this->browsers->lockAccount($user);
            $this->browsers->forgetUnused($user, $now - self::UNUSED_SECONDS);
            $known = $this->browsers->browser($user, $hash);
            if ($known !== null) {
                $this->browsers->seen(new EntityId($known['id']), $now);
                return;
            }
            $first = !$this->browsers->remembering($user);
            if ($first) {
                $this->browsers->startRemembering($user, $now);
            }
            $id = EntityId::generate();
            $this->browsers->remember($id, $user, $hash, $now);
            $this->browsers->keepNewest($user, self::KEEP);
            if (!$first) {
                $this->notices->newBrowser($user, $id, $label, $now);
            }
        });
    }
}
