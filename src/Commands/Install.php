<?php

declare(strict_types=1);

namespace EugeneErg\CodeIgniterIcuI18nTranslator\Commands;

use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use Doctrine\DBAL\Exception;
use EugeneErg\CodeIgniterIcuI18nTranslator\Config\Services;

use function array_key_exists;
use function count;

/**
 * php spark icu-i18n:install — creates the translator's tables, or brings them up to date.
 */
final class Install extends BaseCommand
{
    /**
     * @var string
     */
    protected $group = 'Translation';

    /**
     * @var string
     */
    protected $name = 'icu-i18n:install';

    /**
     * @var string
     */
    protected $description = "Creates the translator's tables or brings them up to date.";

    /**
     * @var string
     */
    protected $usage = 'icu-i18n:install [--dump-sql]';

    /**
     * @var array<string, string>
     */
    protected $options = ['--dump-sql' => 'Print the statements instead of running them (for a migration of yours).'];

    /**
     * @param array<int|string, string|null> $params
     *
     * @throws Exception
     */
    public function run(array $params): int
    {
        $storage = Services::icuI18nStorage();
        $schema = $storage->schema();

        if (array_key_exists('dump-sql', $params)) {
            foreach ($schema->sql($storage->connection) as $statement) {
                CLI::write($statement . ';');
            }

            return EXIT_SUCCESS;
        }

        $statements = $schema->install($storage->connection);
        CLI::write(count($statements) === 0 ? 'The tables are up to date.' : count($statements) . ' statement(s) run.', 'green');

        return EXIT_SUCCESS;
    }
}
