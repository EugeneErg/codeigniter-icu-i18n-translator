<?php

declare(strict_types=1);

namespace EugeneErg\CodeIgniterIcuI18nTranslator\Config;

use CodeIgniter\Config\BaseConfig;
use Config\App;
use EugeneErg\IcuI18nTranslator\FormatterInterface;
use EugeneErg\IcuI18nTranslator\MessageTranslatorInterface;
use EugeneErg\IcuI18nTranslator\TranslatorInterface;
use EugeneErg\PhpArrayFormatterIcuI18nTranslator\PhpArrayFormatter;
use EugeneErg\SyncIcuI18nTranslator\FilePattern;

use function array_filter;
use function array_values;
use function config;

/**
 * The settings of the translator. Copy it into app/Config/IcuI18n.php as a class extending this one and
 * change what you need: CodeIgniter takes app/Config first. Providers and formatters are objects, so they are
 * given by the methods providers() and formatters().
 */
class IcuI18n extends BaseConfig
{
    /**
     * The translator's tables are in this database group of app/Config/Database.php.
     */
    public string $dbGroup = 'default';

    /**
     * A Doctrine DBAL URL ("pdo-mysql://user:secret@localhost/app") used instead of the group, for a
     * driver the group cannot describe.
     */
    public string|null $url = null;

    public string $tablePrefix = 'icu_i18n_';

    /**
     * The language app/Language is written in; null: App::$defaultLocale.
     */
    public string|null $source = null;

    /**
     * The languages `spark icu-i18n:sync` writes; empty: App::$supportedLocales.
     *
     * @var list<string>
     */
    public array $locales = [];

    /**
     * The folder the sync patterns are relative to; null: app/.
     */
    public string|null $syncRoot = null;

    /**
     * What messages are about, for texts that need more than one translation, by their keys: "*" is any part of one,
     * and the first that fits counts: 'Orders.status.*' => 'state of an order'.
     *
     * @var array<string, string>
     */
    public array $contexts = [];

    /**
     * Names no translation changes, whatever the provider: ['Acme Pay'].
     *
     * @var list<string>
     */
    public array $keep = [];

    /**
     * Words with a translation of their own, given to the providers that can follow them:
     * ['checkout' => ['ru' => 'оформление заказа']].
     *
     * @var array<string, array<string, string>>
     */
    public array $terms = [];

    private static function app(): App
    {
        return config(App::class);
    }

    /**
     * The language app/Language is written in.
     */
    public function sourceLocale(): string
    {
        return $this->source ?? self::app()->defaultLocale;
    }

    /**
     * The languages to write: $locales, else the supported locales of App but the source.
     *
     * @return list<string>
     */
    public function targetLocales(): array
    {
        if ($this->locales !== []) {
            return $this->locales;
        }

        $source = $this->sourceLocale();

        return array_values(array_filter(self::app()->supportedLocales, static fn (string $locale): bool => $locale !== $source));
    }

    /**
     * The providers, tried in order: language models (MessageTranslatorInterface) first, then text
     * translators (DeepL, Google Cloud …). None by default: texts nobody translated stay as they are.
     *
     * @return list<MessageTranslatorInterface|TranslatorInterface>
     */
    public function providers(): array
    {
        return [];
    }

    /**
     * The file formats by name; "php" reads CodeIgniter's language files, whose messages are ICU already.
     *
     * @return array<string, FormatterInterface>
     */
    public function formatters(): array
    {
        return ['php' => new PhpArrayFormatter()];
    }

    /**
     * Where `spark icu-i18n:sync` finds the files of every language, relative to syncRoot: by default
     * app/Language/{locale}/…/*.php, kept by the translator as "Language/….php".
     *
     * @return list<FilePattern>
     */
    public function patterns(): array
    {
        return [new FilePattern('Language/{locale}/{path}.php', 'php', 'Language/{path}.php', keys: '{path}.')];
    }
}
