<?php

declare(strict_types=1);

namespace Tests\Support;

use EugeneErg\CodeIgniterIcuI18nTranslator\Config\IcuI18n;
use EugeneErg\IcuI18nTranslator\Testing\DictionaryTranslator;
use EugeneErg\IcuI18nTranslator\TranslatorInterface;

/**
 * An app/Config/IcuI18n of a test: SQLite in memory, a dictionary as the provider.
 */
final class TestConfig extends IcuI18n
{
    public string|null $url = 'pdo-sqlite:///:memory:';

    /**
     * @param array<string, string> $dictionary
     * @param list<TranslatorInterface> $first providers asked before the dictionary
     */
    public function __construct(public array $dictionary = [], public array $first = [])
    {
        parent::__construct();
    }

    public function providers(): array
    {
        return [...$this->first, new DictionaryTranslator($this->dictionary)];
    }
}
