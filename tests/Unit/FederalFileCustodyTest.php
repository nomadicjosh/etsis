<?php

declare(strict_types=1);

namespace Tests\Unit;

use Application\Aid\FederalTransports;
use Defuse\Crypto\Key;
use Domain\Aid\Service\FederalExchangeTransport;
use Domain\Aid\ValueObject\FederalFile;
use Domain\Aid\ValueObject\FederalHandoff;
use Domain\Communications\Service\MessageCipher;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Aid\Federal\InstitutionManagedSaig;
use Infrastructure\Aid\Federal\PrivateFederalFiles;
use Infrastructure\Communications\DefuseMessageCipher;
use PHPUnit\Framework\TestCase;
use Qubus\Config\Collection;

use function Codefy\Framework\Helpers\public_path;

final class FederalFileCustodyTest extends TestCase
{
    private string $root;
    private PrivateFederalFiles $files;
    private DefuseMessageCipher $cipher;

    protected function setUp(): void
    {
        $this->root = "/tmp/etsis-federal-files-" . bin2hex(random_bytes(8));
        mkdir($this->root, 0700);
        $config = Collection::factory([]);
        $config->setConfigKey("app", [
            "crypto_key" => Key::createNewRandomKey()->saveToAsciiSafeString(),
        ]);
        $this->cipher = new DefuseMessageCipher($config);
        $this->files = new PrivateFederalFiles(
            $this->cipher,
            $this->root . "/files",
        );
    }

    protected function tearDown(): void
    {
        foreach (
            new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator(
                    $this->root,
                    \FilesystemIterator::SKIP_DOTS,
                ),
                \RecursiveIteratorIterator::CHILD_FIRST,
            ) as $entry
        ) {
            if ($entry->isLink() || !$entry->isDir()) {
                unlink($entry->getPathname());
            } else {
                rmdir($entry->getPathname());
            }
        }
        rmdir($this->root);
    }

    private function file(
        ?EntityId $id = null,
        string $body = "FICTIONAL.PRIVATE.XML",
        string $class = "CRPG27IN",
    ): FederalFile {
        return new FederalFile(
            $id ?? EntityId::generate(),
            "cod-5.0d",
            "outbound",
            $class,
            "TG71900",
            "2026-12-01T12:34:56.1211111111",
            $body,
        );
    }

    private function path(FederalFile $file): string
    {
        return $this->root . "/files/" . $file->id->value . "/file.protected";
    }

    private function refuses(callable $work): void
    {
        try {
            $work();
        } catch (\RuntimeException $e) {
            self::assertStringNotContainsString("PRIVATE", $e->getMessage());
            self::assertStringNotContainsString($this->root, $e->getMessage());
            self::assertNull($e->getPrevious());
            return;
        }
        self::fail("An invalid custody operation was accepted.");
    }

    public function testRoundTripRetainsEncryptedMetadataAndBytesWithPrivatePermissionsAndImmutableRetries(): void
    {
        $file = $this->file();
        $this->files->retain($file);
        $path = $this->path($file);
        $sealed = file_get_contents($path);
        self::assertStringNotContainsString("PRIVATE.XML", $sealed);
        self::assertStringNotContainsString("CRPG27IN", $sealed);
        self::assertStringNotContainsString("11111111", $sealed);
        self::assertSame(0600, fileperms($path) & 0777);
        self::assertSame(0700, fileperms(dirname($path)) & 0777);
        self::assertSame(0700, fileperms($this->root . "/files") & 0777);
        self::assertSame(
            $file->metadata(),
            $this->files->read($file->id)->metadata(),
        );
        self::assertSame(
            $file->bytes(),
            $this->files->read($file->id)->bytes(),
        );
        $this->files->retain($file);
        self::assertSame($sealed, file_get_contents($path));
        self::assertCount(2, array_diff(scandir(dirname($path)), [".", ".."]));
        self::assertSame(
            ["federal_file" => "[protected]"],
            json_decode(json_encode($file), true),
        );
        ob_start();
        var_dump($file);
        $debug = ob_get_clean();
        self::assertStringNotContainsString("PRIVATE", $debug);
        self::assertStringNotContainsString("11111111", $debug);
        $this->expectException(\LogicException::class);
        serialize($file);
    }

    public function testAnInternalIdCannotBeReusedForChangedContentOrMetadata(): void
    {
        $file = $this->file();
        $this->files->retain($file);
        $this->refuses(
            fn() => $this->files->retain(
                $this->file($file->id, "FICTIONAL.PRIVATE.REPLACEMENT"),
            ),
        );
        $this->refuses(
            fn() => $this->files->retain(
                $this->file($file->id, $file->bytes(), "COMRECIN"),
            ),
        );
        self::assertSame(
            $file->bytes(),
            $this->files->read($file->id)->bytes(),
        );
        self::assertSame(
            "CRPG27IN",
            $this->files->read($file->id)->messageClass,
        );
    }

    public function testAuthenticatedPlacementRejectsSubstitutionAndCorruptionAndNeverOverwritesForRepair(): void
    {
        $one = $this->file();
        $two = $this->file();
        $this->files->retain($one);
        $this->files->retain($two);
        $sealed = file_get_contents($this->path($one));
        file_put_contents($this->path($two), $sealed);
        $this->refuses(fn() => $this->files->read($two->id));
        $this->refuses(fn() => $this->files->retain($two));
        self::assertSame($sealed, file_get_contents($this->path($two)));
        $sealed[100] = $sealed[100] === "a" ? "b" : "a";
        file_put_contents($this->path($one), $sealed);
        $this->refuses(fn() => $this->files->read($one->id));
        self::assertSame($sealed, file_get_contents($this->path($one)));
    }

    public function testBusyLocksFailImmediatelyWithoutChangingTheRetainedFile(): void
    {
        $file = $this->file();
        $this->files->retain($file);
        $path = $this->path($file);
        $sealed = file_get_contents($path);
        $lock = fopen(dirname($path) . "/custody.lock", "c+b");
        self::assertTrue(flock($lock, LOCK_EX | LOCK_NB));
        try {
            $this->refuses(fn() => $this->files->retain($file));
            $this->refuses(fn() => $this->files->read($file->id));
            self::assertSame($sealed, file_get_contents($path));
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
        self::assertSame(
            $file->bytes(),
            $this->files->read($file->id)->bytes(),
        );
    }

    public function testPublicCanonicalSymlinkHardlinkAndNonPrivateFilesFailClosed(): void
    {
        $file = $this->file();
        $public = public_path("federal-files-test-" . $file->id->value);
        $this->refuses(
            fn() => new PrivateFederalFiles($this->cipher, $public)->retain(
                $file,
            ),
        );
        self::assertDirectoryDoesNotExist($public);
        $this->refuses(
            fn() => new PrivateFederalFiles(
                $this->cipher,
                $this->root . "/../files",
            )->retain($file),
        );
        symlink($this->root, $this->root . "/linked");
        $this->refuses(
            fn() => new PrivateFederalFiles(
                $this->cipher,
                $this->root . "/linked",
            )->retain($file),
        );
        $this->files->retain($file);
        $path = $this->path($file);
        chmod($path, 0644);
        $this->refuses(fn() => $this->files->read($file->id));
        chmod($path, 0600);
        link($path, $this->root . "/extra-link");
        $this->refuses(fn() => $this->files->read($file->id));
        unlink($this->root . "/extra-link");
        $lock = dirname($path) . "/custody.lock";
        chmod($lock, 0644);
        $this->refuses(fn() => $this->files->read($file->id));
        chmod($lock, 0600);
        unlink($lock);
        symlink($path, $lock);
        $this->refuses(fn() => $this->files->read($file->id));
        unlink($lock);
        if (function_exists("posix_mkfifo")) {
            posix_mkfifo($lock, 0600);
            $this->refuses(fn() => $this->files->read($file->id));
            unlink($lock);
            unlink($path);
            posix_mkfifo($path, 0600);
            $this->refuses(fn() => $this->files->read($file->id));
        }
    }

    public function testPayloadAndCiphertextLimitsAreEnforcedAndMissingFilesAreNotCreatedByReads(): void
    {
        $missing = EntityId::generate();
        $this->refuses(fn() => $this->files->read($missing));
        self::assertDirectoryDoesNotExist($this->root . "/files");
        $file = $this->file(body: str_repeat("x", FederalFile::MAX_BYTES));
        $this->files->retain($file);
        self::assertSame(
            FederalFile::MAX_BYTES,
            strlen($this->files->read($file->id)->bytes()),
        );
        $handle = fopen($this->path($file), "r+b");
        ftruncate($handle, 6291457);
        fclose($handle);
        $this->refuses(fn() => $this->files->read($file->id));
        $this->expectException(\InvalidArgumentException::class);
        $this->file(body: str_repeat("x", FederalFile::MAX_BYTES + 1));
    }

    public function testEncryptionFailureCannotExposeContentOrCreateAReadyHandoff(): void
    {
        $cipher = new class implements MessageCipher {
            public function seal(#[\SensitiveParameter] string $content): string
            {
                throw new \RuntimeException("FICTIONAL.PRIVATE.UPSTREAM");
            }
            public function open(
                #[\SensitiveParameter] string $ciphertext,
            ): string {
                throw new \LogicException("Not used.");
            }
        };
        $file = $this->file();
        $route = new InstitutionManagedSaig(
            new PrivateFederalFiles($cipher, $this->root . "/files"),
        );
        $this->refuses(fn() => $route->dispatch($file));
        self::assertFileDoesNotExist($this->path($file));
        self::assertCount(
            1,
            array_diff(scandir(dirname($this->path($file))), [".", ".."]),
        );
    }

    public function testSaigIsTheDefaultAndOnlyPreparesAnActualPrivateHandoffWithAnExplicitOptionalProvider(): void
    {
        $saig = new InstitutionManagedSaig($this->files);
        $gateway = new class implements FederalExchangeTransport {
            public int $calls = 0;
            public function name(): string
            {
                return "fictional_gateway";
            }
            public function dispatch(FederalFile $file): FederalHandoff
            {
                $this->calls++;
                return new FederalHandoff(
                    $file->id,
                    $this->name(),
                    "uncertain",
                );
            }
        };
        $routes = new FederalTransports($saig, [$gateway]);
        $file = $this->file();
        $handoff = $routes->select()->dispatch($file);
        self::assertSame("saig", $handoff->transport);
        self::assertSame("ready_for_transfer", $handoff->status);
        self::assertSame(
            $file->bytes(),
            $this->files->read($file->id)->bytes(),
        );
        self::assertSame(0, $gateway->calls);
        self::assertSame(
            "uncertain",
            $routes->select("fictional_gateway")->dispatch($file)->status,
        );
        self::assertSame(1, $gateway->calls);
        $this->expectException(\InvalidArgumentException::class);
        $routes->select("uninstalled_gateway");
    }

    public function testOptionalProviderCannotOverrideThePrimaryRouteOrRegisterAnArbitraryClass(): void
    {
        $saig = new InstitutionManagedSaig($this->files);
        foreach (
            [[$saig], ["Some\\Uninstalled\\Class"], [new \stdClass()]] as $optional
        ) {
            try {
                new FederalTransports($saig, $optional);
                self::fail("An invalid provider was registered.");
            } catch (\InvalidArgumentException) {
                self::assertTrue(true);
            }
        }
    }
}
