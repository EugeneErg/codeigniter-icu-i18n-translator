<?php

declare(strict_types=1);

namespace Tests;

use CodeIgniter\Config\Factories;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\StreamFilterTrait;
use Config\App;
use EugeneErg\CodeIgniterIcuI18nTranslator\Config\IcuI18n;
use EugeneErg\CodeIgniterIcuI18nTranslator\Config\Services;
use PHPUnit\Framework\Attributes\Test;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use Tests\Support\RefusingTranslator;
use Tests\Support\TestConfig;

use function command;
use function file_get_contents;
use function file_put_contents;
use function is_dir;
use function mkdir;
use function rmdir;
use function sys_get_temp_dir;
use function uniqid;
use function unlink;

/**
 * @internal
 */
final class CommandsTest extends CIUnitTestCase
{
    use StreamFilterTrait;

    private string $root;

    protected function setUp(): void
    {
        parent::setUp();
        $this->resetServices();
        $this->root = sys_get_temp_dir() . '/ci-icu-' . uniqid();
        mkdir($this->root . '/Language/en', 0o777, true);
        file_put_contents($this->root . '/Language/en/Shop.php', <<<'PHP'
            <?php

            return [
                'greeting' => 'Hello, {name}!',
                'cart' => ['empty' => 'Your cart is empty'],
            ];

            PHP);
        $config = new TestConfig(['Hello, ' => 'Hallo, ', 'Your cart is empty' => 'Ihr Warenkorb ist leer']);
        $config->syncRoot = $this->root;
        Factories::injectMock('config', 'IcuI18n', $config);
        $app = new App();
        $app->supportedLocales = ['en', 'de'];
        Factories::injectMock('config', App::class, $app);
    }

    protected function tearDown(): void
    {
        parent::tearDown();

        if (is_dir($this->root)) {
            /** @var iterable<SplFileInfo> $files */
            $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($this->root, RecursiveDirectoryIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);

            foreach ($files as $file) {
                $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
            }

            rmdir($this->root);
        }
    }

    #[Test]
    public function installCreatesTheTablesOnce(): void
    {
        command('icu-i18n:install');
        command('icu-i18n:install');

        $this->assertMatchesRegularExpression('/\\d+ statement\\(s\\) run\\..*The tables are up to date\\./s', $this->getStreamFilterBuffer());
        $this->assertTrue(Services::icuI18nStorage()->connection->createSchemaManager()->tablesExist(['icu_i18n_groups']));
    }

    #[Test]
    public function installCanPrintTheStatements(): void
    {
        command('icu-i18n:install --dump-sql');

        $this->assertStringContainsString('CREATE TABLE icu_i18n_groups', $this->getStreamFilterBuffer());
        $this->assertFalse(Services::icuI18nStorage()->connection->createSchemaManager()->tablesExist(['icu_i18n_groups']));
    }

    #[Test]
    public function syncWritesTheSupportedLanguages(): void
    {
        command('icu-i18n:install');
        command('icu-i18n:sync --show-machine');

        $this->assertSame(<<<'PHP'
            <?php

            return [
                'greeting' => 'Hallo, {name}!',
                'cart' => [
                    'empty' => 'Ihr Warenkorb ist leer',
                ],
            ];

            PHP, file_get_contents($this->root . '/Language/de/Shop.php'));
        $output = $this->getStreamFilterBuffer();
        $this->assertStringContainsString("created   {$this->root}/Language/de/Shop.php (2 machine)", $output);
        $this->assertStringContainsString('greeting, cart.empty', $output);
        $this->assertStringContainsString('1 file(s) written; 2 text(s) by a provider to review (--show-machine).', $output);
    }

    #[Test]
    public function whatIsLeftOutAndUnusedContextsAreTold(): void
    {
        $config = new class() extends IcuI18n {
            public string|null $url = 'pdo-sqlite:///:memory:';

            /**
             * @var array<string, string>
             */
            public array $contexts = ['Shop.cart.*' => 'a shopping cart', 'cart.*' => 'a typo'];

            public function providers(): array
            {
                return [new RefusingTranslator()];
            }
        };
        $config->syncRoot = $this->root;
        Factories::injectMock('config', 'IcuI18n', $config);

        command('icu-i18n:install');
        command('icu-i18n:sync');

        $output = $this->getStreamFilterBuffer();
        $this->assertStringContainsString('Not written: cart.empty of', $output);
        $this->assertStringContainsString('No message has these keys of the contexts: cart.*.', $output);
        $this->assertStringContainsString('2 translation(s) were left out', $output);
    }

    #[Test]
    public function theWordsGivenAreTranslatedAgain(): void
    {
        command('icu-i18n:install');
        command('icu-i18n:sync');
        $this->resetStreamFilterBuffer();
        command('icu-i18n:sync --retranslate "nothing, cart"');

        $this->assertStringContainsString('Translated again: 1.', $this->getStreamFilterBuffer());
    }

    #[Test]
    public function syncTakesTheLanguagesGiven(): void
    {
        command('icu-i18n:install');
        command('icu-i18n:sync --source en --locale "fr, it" --dry-run');

        $output = $this->getStreamFilterBuffer();
        $this->assertStringContainsString("would be created {$this->root}/Language/fr/Shop.php", $output);
        $this->assertStringContainsString("would be created {$this->root}/Language/it/Shop.php", $output);
        $this->assertDirectoryDoesNotExist($this->root . '/Language/fr');
    }

    #[Test]
    public function aSecondSyncChangesNothing(): void
    {
        command('icu-i18n:install');
        command('icu-i18n:sync');
        $this->resetStreamFilterBuffer();
        command('icu-i18n:sync');

        $this->assertStringContainsString('0 file(s) written; 2 text(s) by a provider', $this->getStreamFilterBuffer());
    }

    #[Test]
    public function withoutLanguagesThereIsNothingToDo(): void
    {
        $app = new App();
        $app->supportedLocales = ['en'];
        Factories::injectMock('config', App::class, $app);

        command('icu-i18n:sync');

        $this->assertStringContainsString('Nothing to do', $this->getStreamFilterBuffer());
    }

    #[Test]
    public function aMissingSourceIsTold(): void
    {
        command('icu-i18n:install');
        command('icu-i18n:sync --source ja');

        $this->assertStringContainsString('No files of the source language "ja"', $this->getStreamFilterBuffer());
    }
}
