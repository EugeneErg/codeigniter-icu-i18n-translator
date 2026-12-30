<?php

declare(strict_types=1);

namespace EugeneErg\CodeIgniterIcuI18nTranslator\Config;

use CodeIgniter\Config\BaseService;
use Config\Database;
use Config\Paths;
use Doctrine\DBAL\Exception;
use EugeneErg\CodeIgniterIcuI18nTranslator\Database\ConnectionFactory;
use EugeneErg\DbalIcuI18nTranslator\DbalStorage;
use EugeneErg\DbalIcuI18nTranslator\Tables;
use EugeneErg\IcuI18nTranslator\Glossary;
use EugeneErg\IcuI18nTranslator\Translator;
use EugeneErg\SyncIcuI18nTranslator\CatalogSync;
use InvalidArgumentException;

use function config;
use function get_object_vars;
use function is_array;
use function realpath;

/**
 * service('icuI18nTranslator'), service('icuI18nStorage') and service('icuI18nSync'), found by CodeIgniter
 * in this package.
 */
class Services extends BaseService
{
    /**
     * The translator, its memory in the database of IcuI18n.
     *
     * @throws Exception
     */
    public static function icuI18nTranslator(bool $getShared = true): Translator
    {
        if ($getShared) {
            /** @var Translator */
            return static::getSharedInstance('icuI18nTranslator');
        }

        $config = self::settings();

        return self::icuI18nStorage()->translator($config->providers(), $config->formatters(), glossary: new Glossary($config->keep, $config->terms), logger: static::logger());
    }

    /**
     * The tables and the connection of the translator.
     *
     * @throws Exception
     * @throws InvalidArgumentException
     */
    public static function icuI18nStorage(bool $getShared = true): DbalStorage
    {
        if ($getShared) {
            /** @var DbalStorage */
            return static::getSharedInstance('icuI18nStorage');
        }

        $config = self::settings();

        if ($config->url !== null && $config->url !== '') {
            $connection = ConnectionFactory::fromUrl($config->url);
        } else {
            $connection = ConnectionFactory::fromGroup(self::group($config->dbGroup));
        }

        return new DbalStorage($connection, new Tables($config->tablePrefix));
    }

    /**
     * Keeps app/Language in step with its source language.
     *
     * @throws Exception
     */
    public static function icuI18nSync(bool $getShared = true): CatalogSync
    {
        if ($getShared) {
            /** @var CatalogSync */
            return static::getSharedInstance('icuI18nSync');
        }

        $config = self::settings();

        return new CatalogSync(self::icuI18nTranslator(), $config->syncRoot ?? self::appDirectory(), $config->patterns(), $config->contexts);
    }

    /**
     * @return array<string, mixed>
     *
     * @throws InvalidArgumentException
     */
    private static function group(string $name): array
    {
        $group = get_object_vars(config(Database::class))[$name] ?? null;

        if (!is_array($group)) {
            throw new InvalidArgumentException("No database group \"{$name}\" in app/Config/Database.php.");
        }

        $result = [];

        foreach ($group as $key => $value) {
            $result[(string) $key] = $value;
        }

        return $result;
    }

    /**
     * app/, from app/Config/Paths.php.
     */
    private static function appDirectory(): string
    {
        $directory = (new Paths())->appDirectory;

        $real = realpath($directory);

        return $real === false ? $directory : $real;
    }

    private static function settings(): IcuI18n
    {
        $config = config('IcuI18n');

        return $config instanceof IcuI18n ? $config : new IcuI18n();
    }
}
