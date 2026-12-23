<?php

declare(strict_types=1);

namespace Tests;

use Doctrine\DBAL\Platforms\SQLitePlatform;
use EugeneErg\CodeIgniterIcuI18nTranslator\Database\ConnectionFactory;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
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

        yield 'no port, no charset' => [
            ['DBDriver' => 'MySQLi', 'hostname' => 'db', 'username' => 'app', 'password' => 'x', 'database' => 'shop', 'port' => '', 'charset' => ''],
            ['driver' => 'pdo_mysql', 'host' => 'db', 'user' => 'app', 'password' => 'x', 'dbname' => 'shop'],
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
    #[TestWith(['OCI8'])]
    #[TestWith(['SQLSRV'])]
    public function aDatabaseWithoutTablesOfTheTranslatorNeedsAUrl(string $driver): void
    {
        $this->expectExceptionObject(new InvalidArgumentException('The translator keeps its tables in MySQL, MariaDB, PostgreSQL or SQLite, not in the database of the driver "' . $driver . '": set IcuI18n::$url to the Doctrine DBAL URL of one.'));

        ConnectionFactory::fromGroup(['DBDriver' => $driver]);
    }

    #[Test]
    public function aUrlIsParsed(): void
    {
        $this->assertInstanceOf(SQLitePlatform::class, ConnectionFactory::fromUrl('pdo-sqlite:///:memory:')->getDatabasePlatform());
    }
}
