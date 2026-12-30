# codeigniter-icu-i18n-translator

[eugene-erg/icu-i18n-translator](https://github.com/EugeneErg/icu-i18n-translator) in CodeIgniter 4:

- `php spark icu-i18n:sync` translates `app/Language` into every language of the app. A file someone already
  wrote is written over itself: what a person changed is kept, and only what is missing is translated.
- `service('icuI18nTranslator')` translates ICU messages and text at run time, remembering every translation
  in your database so nothing is sent to a provider twice.
- `php spark icu-i18n:install` creates the translator's tables in the database CodeIgniter already uses.

CodeIgniter's language files hold ICU messages already (`{name}`, `{count, plural, …}`), so `lang()` reads the
written files as they are.

## Installation

```bash
composer require eugene-erg/codeigniter-icu-i18n-translator
php spark icu-i18n:install
```

CodeIgniter finds the commands and services of the package by itself (`Config\Modules::$discoverInComposer`,
on by default). The tables go in the `default` database group through
[Doctrine DBAL](https://github.com/EugeneErg/dbal-icu-i18n-translator), so the PDO extension of your
database must be installed: `pdo_mysql`, `pdo_pgsql` or
`pdo_sqlite`. When the group is on SQL Server or Oracle, which the translator has no tables for, set `$url` to a database
of another kind: an SQLite file will do. To write them into a
migration of your own instead, print the statements with `php spark icu-i18n:install --dump-sql`.

## Configuration

Create `app/Config/IcuI18n.php` extending the package's config; CodeIgniter takes it first:

```php
<?php

namespace Config;

use EugeneErg\CodeIgniterIcuI18nTranslator\Config\IcuI18n as BaseIcuI18n;
use EugeneErg\DeepLIcuI18nTranslator\DeepLTranslator;

class IcuI18n extends BaseIcuI18n
{
    public string $dbGroup = 'default';      // or a group of its own
    public ?string $url = null;              // a Doctrine DBAL URL instead of the group
    public string $tablePrefix = 'icu_i18n_';
    public ?string $source = null;           // null: App::$defaultLocale
    public array $locales = [];              // empty: App::$supportedLocales without the source

    public function providers(): array
    {
        return [
            // tried in order: language models first, text translators after them
            new DeepLTranslator(/* see its README */),
        ];
    }
}
```

There is no provider by default: a text nobody translated stays as it is. Providers:
[llm](https://github.com/EugeneErg/llm-icu-i18n-translator),
[claude](https://github.com/EugeneErg/claude-icu-i18n-translator),
[deepl](https://github.com/EugeneErg/deepl-icu-i18n-translator),
[google-cloud](https://github.com/EugeneErg/google-cloud-icu-i18n-translator).

`formatters()` gives the file formats (`'php'`, CodeIgniter's language files, by default) and `patterns()` where
the files are: `app/Language/{locale}/…/*.php` by default. Add a format and a pattern to translate other files,
for example XLIFF for translators:

```php
public function formatters(): array
{
    return [...parent::formatters(), 'xlf' => new XliffFormatter()];
}

public function patterns(): array
{
    return [...parent::patterns(), new FilePattern('Translations/{locale}/{path}.xlf', 'xlf')];
}
```

A provider that fails (an expired key, a service that is down) is in the log of the application as a warning, though the
next one translates.

## Translating app/Language

```bash
php spark icu-i18n:sync                       # every language of the config
php spark icu-i18n:sync --locale de,fr        # only these
php spark icu-i18n:sync --source en           # the language the files are written in
php spark icu-i18n:sync --dry-run             # which files would be written; translates nothing
php spark icu-i18n:sync --show-machine        # list the keys a provider translated
```

```
created   app/Language/de/Shop.php (2 machine)
updated   app/Language/fr/Shop.php
1 file(s) written; 2 text(s) by a provider to review (--show-machine).
```

What a person changed in a written file becomes theirs and is never asked of a provider again. A text a provider
wrote stays marked as machine until someone approves it: `service('icuI18nTranslator')->approveMachineTranslations($groupId, 'de')`.

A translation that cannot be written, or that no provider made, is left out of its file and listed; the command then exits
with 1, so CI sees it. The next sync asks for it again.

## Contexts

One text may need two translations: "Save" of a document and "Save" of money. Say what a message is about by its key as `lang()` takes it:

```php
public array $contexts = [
    'Orders.status.*' => 'state of an order',
    '*.button' => 'command on a button',
];
```

`*` is any part of a key, dots included, and the first pattern that fits counts. The messages that got a new context are
translated again on the next sync; those a person wrote stay. Patterns no message has are named: a typo, perhaps.

## Glossary

Names no translation changes, and words with a translation of their own:

```php
public array $keep = ['Acme Pay', 'GitHub'];

public array $terms = ['checkout' => ['ru' => 'оформление заказа', 'de' => 'Kasse']];
```

- Names are guaranteed with every provider: they go as placeholders and come back as they were.
- Terms are given to the providers that can follow them: language models, in the case and the number the sentence needs.
  DeepL, Google Cloud Advanced and Amazon take a glossary you made in their service, see their packages.
- What is translated already does not change by itself. Have the messages of a word translated again, but for what people
  wrote:

```bash
php spark icu-i18n:sync --retranslate "checkout,Acme Pay"
```

See [Glossary](https://github.com/EugeneErg/ICU-i18n-translator/blob/main/docs/providers.md#glossary) of the translator.

## At run time

```php
$translator = service('icuI18nTranslator');

$translator->translateMessage('{count, plural, one {# file} other {# files}}', ['count' => 5], 'ru', 'en');
// "5 файлов": translated once, then read from the database

$translator->translateText('Your order has shipped', 'de', 'en');
```

`service('icuI18nStorage')` is the storage (its `connection` and `schema()`), `service('icuI18nSync')` the sync
the command runs.

## Testing

```bash
composer install
composer check      # pint --test, phpstan (level max, strict and deprecation rules), phpunit
```

The tests run CodeIgniter's own test bootstrap on SQLite in memory.

## Upgrading to 2.2

Translations are written in transactions: one that a person saves while a provider is still answering is not lost. The
table of the files has a new column, bring the tables up to date (or by a migration of yours, from `--dump-sql`):

```bash
php spark icu-i18n:install
```

## Upgrading to 2.x

For `eugene-erg/icu-i18n-translator` 5: a sync of 400 keys makes tens of queries instead of thousands. The tables stay as
they were in 1.x.

- Update the providers and formats together with this package: `composer update "eugene-erg/*" -W`.
- A provider of your own has one method for texts, see
  [Upgrading to 5.x](https://github.com/EugeneErg/ICU-i18n-translator/blob/main/docs/upgrading.md#upgrading-to-5x) of the translator.
- The sync now says which translations were left out and fails: before, they were missing without a word.
- `service('icuI18nSync')->sync()` returns a `SyncResult`: what it returned is in its `files`.
- `patterns()` of your own: `keys: '{path}.'` of a `FilePattern` says what stands before its keys in `$contexts`.

## Supported versions

| Version | Since | Bug fixes | Security fixes |
|---|---|---|---|
| 2.x — LTS | 2026-12-22 | until 3.0 | until 2028-12-22 |
| 1.x | 2026-12-03 | — | until 2027-12-03 |

What the rows promise, and how to report a vulnerability: the [support policy](https://github.com/EugeneErg/.github/blob/main/SUPPORT.md) and the [security policy](https://github.com/EugeneErg/.github/blob/main/SECURITY.md).

What changed in each version: [releases](https://github.com/EugeneErg/codeigniter-icu-i18n-translator/releases).

## License

MIT
