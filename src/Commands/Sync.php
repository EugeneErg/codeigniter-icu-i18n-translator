<?php

declare(strict_types=1);

namespace EugeneErg\CodeIgniterIcuI18nTranslator\Commands;

use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use EugeneErg\CodeIgniterIcuI18nTranslator\Config\IcuI18n;
use EugeneErg\CodeIgniterIcuI18nTranslator\Config\Services;
use EugeneErg\IcuI18nTranslator\Exceptions\TranslatorExceptionInterface;
use EugeneErg\SyncIcuI18nTranslator\SyncReport;

use function array_filter;
use function array_key_exists;
use function array_map;
use function array_values;
use function config;
use function explode;
use function is_string;
use function trim;

/**
 * php spark icu-i18n:sync — writes the translations of app/Language from its source language.
 */
final class Sync extends BaseCommand
{
    /**
     * @var string
     */
    protected $group = 'Translation';

    /**
     * @var string
     */
    protected $name = 'icu-i18n:sync';

    /**
     * @var string
     */
    protected $description = 'Translates app/Language into the configured languages, keeping what people wrote.';

    /**
     * @var string
     */
    protected $usage = 'icu-i18n:sync [--source en] [--locale de,fr] [--dry-run] [--show-machine] [--retranslate word]';

    /**
     * @var array<string, string>
     */
    protected $options = [
        '--source' => 'The language the files are written in (default: IcuI18n::$source, then App::$defaultLocale).',
        '--locale' => 'The languages to write, separated by commas (default: IcuI18n::$locales, then App::$supportedLocales).',
        '--dry-run' => 'List the files that would be written, translate nothing.',
        '--show-machine' => 'List the keys a provider translated.',
        '--retranslate' => 'Translate the messages with these words, separated by commas, again, but for what people wrote.',
    ];

    /**
     * @return list<string> what an option lists, separated by commas
     */
    private static function listed(string|null $option): array
    {
        return array_values(array_filter(array_map(trim(...), explode(',', $option ?? '')), static fn (string $value): bool => $value !== ''));
    }

    /**
     * @param array<int|string, string|null> $params
     */
    public function run(array $params): int
    {
        $config = config('IcuI18n');
        $config = $config instanceof IcuI18n ? $config : new IcuI18n();
        $source = is_string($params['source'] ?? null) && $params['source'] !== '' ? $params['source'] : $config->sourceLocale();
        $given = self::listed($params['locale'] ?? null);
        $locales = $given !== [] ? $given : $config->targetLocales();
        $dryRun = array_key_exists('dry-run', $params);

        if ($locales === []) {
            CLI::error('Nothing to do: set IcuI18n::$locales or App::$supportedLocales, or pass --locale.');

            return EXIT_ERROR;
        }

        try {
            $result = Services::icuI18nSync()->sync($source, $locales, $dryRun, self::listed($params['retranslate'] ?? null));
        } catch (TranslatorExceptionInterface $exception) {
            CLI::error($exception->getMessage());

            return EXIT_ERROR;
        }

        $report = SyncReport::of($result, $dryRun, array_key_exists('show-machine', $params));

        foreach ($report->lines as $line) {
            CLI::write($line);
        }

        foreach ($report->warnings as $warning) {
            CLI::write($warning, 'yellow');
        }

        if ($report->summary !== null) {
            CLI::write($report->summary, 'green');
        }

        if ($report->error !== null) {
            CLI::error($report->error);

            return EXIT_ERROR;
        }

        return EXIT_SUCCESS;
    }
}
