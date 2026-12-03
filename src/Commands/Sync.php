<?php

declare(strict_types=1);

namespace EugeneErg\CodeIgniterIcuI18nTranslator\Commands;

use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use EugeneErg\CodeIgniterIcuI18nTranslator\Config\IcuI18n;
use EugeneErg\CodeIgniterIcuI18nTranslator\Config\Services;
use EugeneErg\IcuI18nTranslator\Exceptions\TranslatorExceptionInterface;
use EugeneErg\SyncIcuI18nTranslator\SyncAction;
use EugeneErg\SyncIcuI18nTranslator\SyncedFile;

use function array_filter;
use function array_key_exists;
use function array_map;
use function array_sum;
use function array_values;
use function config;
use function count;
use function explode;
use function implode;
use function is_string;
use function sprintf;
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
    protected $usage = 'icu-i18n:sync [--source en] [--locale de,fr] [--dry-run] [--show-machine]';

    /**
     * @var array<string, string>
     */
    protected $options = [
        '--source' => 'The language the files are written in (default: IcuI18n::$source, then App::$defaultLocale).',
        '--locale' => 'The languages to write, separated by commas (default: IcuI18n::$locales, then App::$supportedLocales).',
        '--dry-run' => 'List the files that would be written, translate nothing.',
        '--show-machine' => 'List the keys a provider translated.',
    ];

    /**
     * @param array<int|string, string|null> $params
     */
    public function run(array $params): int
    {
        $config = config('IcuI18n');
        $config = $config instanceof IcuI18n ? $config : new IcuI18n();
        $source = is_string($params['source'] ?? null) && $params['source'] !== '' ? $params['source'] : $config->sourceLocale();
        $given = is_string($params['locale'] ?? null) ? array_values(array_filter(array_map(trim(...), explode(',', $params['locale'])), static fn (string $locale): bool => $locale !== '')) : [];
        $locales = $given !== [] ? $given : $config->targetLocales();
        $dryRun = array_key_exists('dry-run', $params);

        if ($locales === []) {
            CLI::error('Nothing to do: set IcuI18n::$locales or App::$supportedLocales, or pass --locale.');

            return EXIT_ERROR;
        }

        try {
            $results = Services::icuI18nSync()->sync($source, $locales, $dryRun);
        } catch (TranslatorExceptionInterface $exception) {
            CLI::error($exception->getMessage());

            return EXIT_ERROR;
        }

        foreach ($results as $result) {
            $machine = count($result->machineKeys);
            CLI::write(sprintf(
                '%-9s %s%s',
                $dryRun ? 'would be ' . $result->action->value : $result->action->value,
                $result->path,
                $machine === 0 ? '' : " ({$machine} machine)",
            ));

            if ($machine > 0 && array_key_exists('show-machine', $params)) {
                CLI::write('          ' . implode(', ', $result->machineKeys));
            }
        }

        if (!$dryRun) {
            $written = count(array_filter($results, static fn (SyncedFile $result): bool => $result->action !== SyncAction::Unchanged));
            $machine = array_sum(array_map(static fn (SyncedFile $result): int => count($result->machineKeys), $results));
            CLI::write("{$written} file(s) written; {$machine} text(s) translated by a provider" . ($machine > 0 ? ': review them (--show-machine).' : '.'), 'green');
        }

        return EXIT_SUCCESS;
    }
}
