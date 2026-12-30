<?php

declare(strict_types=1);

namespace Tests;

use CodeIgniter\Config\BaseService as BaseServices;
use CodeIgniter\Config\Factories;
use CodeIgniter\Test\CIUnitTestCase;
use Config\App;
use Config\Database;
use Doctrine\DBAL\Platforms\SQLitePlatform;
use EugeneErg\CodeIgniterIcuI18nTranslator\Config\IcuI18n;
use EugeneErg\CodeIgniterIcuI18nTranslator\Config\Services;
use EugeneErg\DbalIcuI18nTranslator\DbalStorage;
use EugeneErg\IcuI18nTranslator\Translator;
use EugeneErg\SyncIcuI18nTranslator\CatalogSync;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\FailingTranslator;
use Tests\Support\RecordingLogger;
use Tests\Support\TestConfig;
use Tests\Support\TestDatabase;

use function service;

/**
 * @internal
 */
final class ServicesTest extends CIUnitTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->resetServices();
    }

    #[Test]
    public function theServicesAreFoundByCodeIgniter(): void
    {
        Factories::injectMock('config', 'IcuI18n', new TestConfig(['Hello' => 'Hallo']));

        $translator = service('icuI18nTranslator');
        $storage = service('icuI18nStorage');

        $this->assertInstanceOf(Translator::class, $translator);
        $this->assertInstanceOf(DbalStorage::class, $storage);
        $this->assertInstanceOf(CatalogSync::class, service('icuI18nSync'));
        $this->assertSame($translator, service('icuI18nTranslator'));

        $storage->schema()->install($storage->connection);
        $this->assertSame('Hallo', $translator->translateText('Hello', 'de', 'en'));
        $this->assertEquals(1, $storage->connection->fetchOne('SELECT COUNT(*) FROM icu_i18n_groups'));
    }

    #[Test]
    public function aProviderThatFailsIsInTheLogOfTheApplication(): void
    {
        $logger = new RecordingLogger();
        BaseServices::injectMock('logger', $logger);
        Factories::injectMock('config', 'IcuI18n', new TestConfig(['Hello' => 'Hallo'], [new FailingTranslator()]));
        $storage = Services::icuI18nStorage();
        $storage->schema()->install($storage->connection);

        $this->assertSame('Hallo', Services::icuI18nTranslator()->translateText('Hello', 'de', 'en'));
        $this->assertSame(['Translation provider Tests\\Support\\FailingTranslator failed (en to de): wrong key'], $logger->records);
    }

    #[Test]
    public function theTablesTakeThePrefix(): void
    {
        $config = new TestConfig();
        $config->tablePrefix = 'app_tr_';
        Factories::injectMock('config', 'IcuI18n', $config);

        $this->assertSame('app_tr_groups', Services::icuI18nStorage(false)->tables->groups());
    }

    #[Test]
    public function aDatabaseGroupIsUsedWithoutAUrl(): void
    {
        $config = new IcuI18n();
        $config->dbGroup = 'translations';
        Factories::injectMock('config', 'IcuI18n', $config);
        Factories::injectMock('config', Database::class, new TestDatabase());

        $this->assertInstanceOf(SQLitePlatform::class, Services::icuI18nStorage(false)->connection->getDatabasePlatform());
    }

    #[Test]
    public function anUnknownGroupIsTold(): void
    {
        $config = new IcuI18n();
        $config->dbGroup = 'nowhere';
        Factories::injectMock('config', 'IcuI18n', $config);

        $this->expectExceptionObject(new InvalidArgumentException('No database group "nowhere" in app/Config/Database.php.'));

        Services::icuI18nStorage(false);
    }

    #[Test]
    public function theLanguagesComeFromAppUnlessGiven(): void
    {
        $app = new App();
        $app->defaultLocale = 'en';
        $app->supportedLocales = ['en', 'de', 'fr'];
        Factories::injectMock('config', App::class, $app);
        $config = new IcuI18n();

        $this->assertSame(['en', ['de', 'fr']], [$config->sourceLocale(), $config->targetLocales()]);

        $config->source = 'de';
        $config->locales = ['ru'];

        $this->assertSame(['de', ['ru']], [$config->sourceLocale(), $config->targetLocales()]);
    }

    #[Test]
    public function theDefaultsReadCodeIgniterLanguageFiles(): void
    {
        $config = new IcuI18n();

        $this->assertSame([], $config->providers());
        $this->assertSame(['php'], array_keys($config->formatters()));
        $this->assertSame('Language/{locale}/{path}.php', $config->patterns()[0]->template);
    }
}
