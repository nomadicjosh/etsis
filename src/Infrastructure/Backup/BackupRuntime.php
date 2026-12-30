<?php

declare(strict_types=1);

namespace Infrastructure\Backup;

use Domain\Shared\Backup\BackupCatalog;
use Domain\Shared\Backup\BackupDispositions;
use Domain\Shared\Backup\BackupHistory;
use Domain\Shared\Backup\BackupService;
use Domain\Shared\Operations\MaintenanceMode;
use Qubus\Config\ConfigContainer;

/** Per-invocation composition of explicit private recovery configuration and lazy domain ports. */
final readonly class BackupRuntime
{
    public function __construct(
        private ConfigContainer $configuration,
        private MaintenanceMode $maintenance,
        private BackupHistory $history,
        private string $publicDirectory,
        private ?\Domain\Admissions\Service\AdmissionDocumentArchive $documents = null,
    ) {
    }

    public function engine(BackupConfiguration $config): ResticBackupEngine
    {
        $name = $this->configuration->getConfigKey("database.default");
        $connection = is_string($name)
        ? $this->configuration->getConfigKey(
            "database.connections." . $name,
            [],
        )
        : [];
        return new ResticBackupEngine(
            $config,
            new ResticProcess($config),
            new NativeDatabaseSource(
                is_array($connection) ? $connection : [],
                $config->tools,
            ),
            new PrivateBackupPaths($this->publicDirectory),
        );
    }

    public function service(BackupConfiguration $config): BackupService
    {
        return new BackupService(
            $this->engine($config),
            new LocalBackupFiles(
                new PrivateBackupPaths($this->publicDirectory),
                $config->workDirectory,
                $this->documents,
            ),
            $this->history,
            $this->maintenance,
        );
    }

    public function catalog(BackupConfiguration $config): BackupCatalog
    {
        return new BackupCatalog($this->engine($config), $this->localFiles($config));
    }

    public function restoreCheck(
        BackupConfiguration $config,
        BackupDispositions $dispositions,
    ): RestoreDispositionCheck {
        return new RestoreDispositionCheck(
            $this->engine($config),
            $this->localFiles($config),
            $dispositions,
            new PrivateBackupPaths($this->publicDirectory),
        );
    }

    public function rotation(BackupConfiguration $config): BackupPasswordRotation
    {
        return new BackupPasswordRotation(
            $config,
            $this->localFiles($config),
            new PrivateBackupPaths($this->publicDirectory),
        );
    }

    public function drill(
        BackupConfiguration $config,
        ?string $keyring,
        \Domain\Shared\EventSourcing\HistoryAnchorStorage $anchors,
        ?BackupDispositions $dispositions = null,
    ): RestoreDrill {
        $name = $this->configuration->getConfigKey("database.default");
        $connection = is_string($name)
        ? $this->configuration->getConfigKey("database.connections." . $name, [])
        : [];
        return new RestoreDrill(
            $this->service($config),
            $this->engine($config),
            $config,
            new PrivateBackupPaths($this->publicDirectory),
            is_array($connection) ? $connection : [],
            dirname($this->publicDirectory),
            $keyring,
            $anchors,
            $dispositions === null ? null : $this->restoreCheck($config, $dispositions),
        );
    }

    private function localFiles(BackupConfiguration $config): LocalBackupFiles
    {
        return new LocalBackupFiles(
            new PrivateBackupPaths($this->publicDirectory),
            $config->workDirectory,
            $this->documents,
        );
    }
}
