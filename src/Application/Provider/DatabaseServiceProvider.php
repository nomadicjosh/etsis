<?php

declare(strict_types=1);

namespace Application\Provider;

use Application\Service\DatabaseService;
use Codefy\Framework\Support\CodefyServiceProvider;
use Qubus\Expressive\Database;
use Qubus\Expressive\Connection;
use Qubus\Expressive\Connection\DriverConnection;
use Infrastructure\Persistence\MysqlConnection;
use Infrastructure\Persistence\SqliteConnection;
use Infrastructure\Persistence\PostgresConnection;

class DatabaseServiceProvider extends CodefyServiceProvider
{
    public function register(): void
    {
        $this->codefy->singleton(Connection::class, function (): Connection {
            $config = $this->codefy->configContainer;
            $name = $config->getConfigKey("database.default");
            $settings = $config->getConfigKey("database.connections.{$name}");
            if (
                is_array($settings) &&
                in_array($settings["driver"] ?? null, ["sqlite", "pdo_sqlite"], true)
            ) {
                $settings["driver"] = "pdo_sqlite";
                return new SqliteConnection($settings);
            }
            if (is_array($settings) && in_array($settings['driver'] ?? null, ['pgsql', 'pdo_pgsql'], true)) {
                $settings['driver'] = 'pdo_pgsql';
                return new PostgresConnection($settings);
            }
            if (is_array($settings) && in_array($settings['driver'] ?? null, ['mysql', 'pdo_mysql'], true)) {
                $settings['driver'] = 'pdo_mysql';
                return new MysqlConnection($settings);
            }
            return DriverConnection::make($settings);
        });
        $this->codefy->share(nameOrInstance: Connection::class);
        $this->codefy->singleton(
            key: Database::class,
            value: function () {
                return DatabaseService::fromInstance($this->codefy->getDbConnection());
            },
        );
    }
}
