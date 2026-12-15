<?php

declare(strict_types=1);

namespace Infrastructure\Operations;

use Defuse\Crypto\Exception\EnvironmentIsBrokenException;
use Defuse\Crypto\Key;
use Domain\Shared\EventSourcing\HistoryAnchor;
use Domain\Shared\EventSourcing\HistoryAnchorStorage;
use JsonException;
use Qubus\Config\ConfigContainer;
use RuntimeException;
use Throwable;

/** Exclusive private artifacts protected by a key independent of application/event encryption. */
final readonly class LocalHistoryAnchorStorage implements HistoryAnchorStorage
{
    use PrivateCheckpointFiles;

    private const string PURPOSE = 'history.anchor.v1';

    public function __construct(private ConfigContainer $config, private string $publicDirectory)
    {
    }

    /**
     * @throws EnvironmentIsBrokenException
     */
    public function generateKey(string $keyPath): void
    {
        $this->create($keyPath, Key::createNewRandomKey()->saveToAsciiSafeString() . "\n");
    }

    /**
     * @throws EnvironmentIsBrokenException
     * @throws JsonException
     */
    public function write(string $path, string $keyPath, HistoryAnchor $anchor): void
    {
        $this->seal($path, $keyPath, $anchor->data);
    }

    public function read(string $path, string $keyPath): HistoryAnchor
    {
        try {
            return new HistoryAnchor($this->unseal($path, $keyPath));
        } catch (Throwable) {
            throw new RuntimeException('The private checkpoint or independent key could not be validated.');
        }
    }
}
