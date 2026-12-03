<?php

declare(strict_types=1);

namespace Tests;

use Doctrine\DBAL\Platforms\SQLitePlatform;
use EugeneErg\CodeIgniterIcuI18nTranslator\Database\ConnectionFactory;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

use function sys_get_temp_dir;
use function tempnam;
use function unlink;

/**
 * @internal
 */
final class ConnectionFactoryTest extends TestCase
{
    /**
     * @param array<string, mixed> $group
     * @param array<string, mixed> $params
     */
    #[Test]
    #[DataProvider('provideAGroupBecomesTheParametersOfDbalCases')]
    public function aGroupBecomesTheParametersOfDbal(array $group, array $params): void
    {
        $this->assertSame($params, ConnectionFactory::params($group));
    }

    /**
     * @return iterable<string, array{array<string, mixed>, array<string, mixed>}>
     */
    public static function provideAGroupBecomesTheParametersOfDbalCases(): iterable
    {
        yield 'MySQL' => [
            ['DBDriver' => 'MySQLi', 'hostname' => 'db', 'username' => 'app', 'password' => 'secret', 'database' => 'shop', 'port' => 3307, 'charset' => 'utf8mb4'],
            ['driver' => 'pdo_mysql', 'host' => 'db', 'user' => 'app', 'password' => 'secret', 'dbname' => 'shop', 'port' => 3307, 'charset' => 'utf8mb4'],
        ];

        yield 'PostgreSQL, a port as text' => [
            ['DBDriver' => 'Postgre', 'hostname' => 'db', 'username' => 'app', 'password' => '', 'database' => 'shop', 'port' => '5433', 'charset' => 'utf8'],
            ['driver' => 'pdo_pgsql', 'host' => 'db', 'user' => 'app', 'password' => '', 'dbname' => 'shop', 'port' => 5433, 'charset' => 'utf8'],
        ];

        yield 'SQL Server, no port, no charset' => [
            ['DBDriver' => 'SQLSRV', 'hostname' => 'db', 'username' => 'sa', 'password' => 'x', 'database' => 'shop', 'port' => '', 'charset' => ''],
            ['driver' => 'pdo_sqlsrv', 'host' => 'db', 'user' => 'sa', 'password' => 'x', 'dbname' => 'shop'],
        ];
    }

    #[Test]
    public function anSqliteGroupIsAFileOrMemory(): void
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'db');

        try {
            $this->assertSame(['driver' => 'pdo_sqlite', 'path' => $path], ConnectionFactory::params(['DBDriver' => 'SQLite3', 'database' => $path]));
        } finally {
            unlink($path);
        }

        $this->assertSame(['driver' => 'pdo_sqlite', 'memory' => true], ConnectionFactory::params(['DBDriver' => 'SQLite3', 'database' => ':memory:']));
        $this->assertSame(['driver' => 'pdo_sqlite', 'memory' => true], ConnectionFactory::params(['DBDriver' => 'SQLite3']));
        $this->assertEquals(1, ConnectionFactory::fromGroup(['DBDriver' => 'SQLite3', 'database' => ':memory:'])->fetchOne('SELECT 1'));
    }

    #[Test]
    public function aDriverWithoutPdoNeedsAUrl(): void
    {
        $this->expectExceptionObject(new InvalidArgumentException('No PDO driver for the database driver "OCI8": set IcuI18n::$url to a Doctrine DBAL URL.'));

        ConnectionFactory::fromGroup(['DBDriver' => 'OCI8']);
    }

    #[Test]
    public function aUrlIsParsed(): void
    {
        $this->assertInstanceOf(SQLitePlatform::class, ConnectionFactory::fromUrl('pdo-sqlite:///:memory:')->getDatabasePlatform());
    }
}
