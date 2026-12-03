<?php

declare(strict_types=1);

namespace Tests\Support;

use Config\Database;

/**
 * An app/Config/Database with a group of the translator's own.
 */
final class TestDatabase extends Database
{
    /**
     * @var array<string, mixed>
     */
    public array $translations = ['DBDriver' => 'SQLite3', 'database' => ':memory:'];
}
