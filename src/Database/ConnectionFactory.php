<?php

declare(strict_types=1);

namespace EugeneErg\CodeIgniterIcuI18nTranslator\Database;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Exception;
use Doctrine\DBAL\Tools\DsnParser;
use InvalidArgumentException;

use function is_int;
use function is_numeric;
use function is_string;
use function strtolower;

/**
 * A Doctrine DBAL connection to the database of a group of app/Config/Database.php: the same server and
 * credentials, through PDO (pdo_mysql, pdo_pgsql or pdo_sqlite must be installed).
 */
final class ConnectionFactory
{
    private const DRIVERS = [
        'mysqli' => 'pdo_mysql',
        'postgre' => 'pdo_pgsql',
        'sqlite3' => 'pdo_sqlite',
    ];

    /**
     * @throws Exception
     */
    public static function fromUrl(string $url): Connection
    {
        return DriverManager::getConnection((new DsnParser())->parse($url));
    }

    /**
     * @param array<string, mixed> $group a group of app/Config/Database.php
     *
     * @throws Exception
     * @throws InvalidArgumentException a database the translator has no tables for: SQL Server, Oracle
     */
    public static function fromGroup(array $group): Connection
    {
        return DriverManager::getConnection(self::params($group));
    }

    /**
     * The parameters of DriverManager::getConnection() for a group.
     *
     * @param array<string, mixed> $group
     *
     * @return array{driver: 'pdo_mysql'|'pdo_pgsql'|'pdo_sqlite', host?: string, user?: string, password?: string, dbname?: string, port?: int, charset?: string, path?: string, memory?: bool}
     *
     * @throws InvalidArgumentException
     */
    public static function params(array $group): array
    {
        $ciDriver = is_string($group['DBDriver'] ?? null) ? $group['DBDriver'] : '';
        $driver = self::DRIVERS[strtolower($ciDriver)] ?? throw new InvalidArgumentException(
            "The translator keeps its tables in MySQL, MariaDB, PostgreSQL or SQLite, not in the database of the driver \"{$ciDriver}\": set IcuI18n::\$url to the Doctrine DBAL URL of one.",
        );
        $database = self::text($group, 'database');

        if ($driver === 'pdo_sqlite') {
            return $database === ':memory:' || $database === '' ? ['driver' => $driver, 'memory' => true] : ['driver' => $driver, 'path' => $database];
        }

        $params = ['driver' => $driver, 'host' => self::text($group, 'hostname'), 'user' => self::text($group, 'username'), 'password' => self::text($group, 'password'), 'dbname' => $database];
        $port = $group['port'] ?? null;

        if ((is_int($port) || (is_string($port) && is_numeric($port))) && (int) $port > 0) {
            $params['port'] = (int) $port;
        }

        $charset = self::text($group, 'charset');

        if ($charset !== '') {
            $params['charset'] = $charset;
        }

        return $params;
    }

    /**
     * @param array<string, mixed> $group
     */
    private static function text(array $group, string $key): string
    {
        $value = $group[$key] ?? null;

        return is_string($value) ? $value : '';
    }
}
