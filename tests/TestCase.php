<?php

declare(strict_types=1);

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Storage;

abstract class TestCase extends BaseTestCase
{
    use CreatesApplication;

    private const string DATABASE = 'social_test';
    private const string MESSAGES_INDEX = 'messages_test';

    protected function setUp(): void
    {
        parent::setUp();

        $this->ensureWorkingDataIsNotUsed();
        Storage::fake(config()->string('filesystems.default'));
    }

    /**
     * Tests create and delete rows and documents, so they must never run against the working data.
     */
    private function ensureWorkingDataIsNotUsed(): void
    {
        $connection = config()->string('database.default');
        $database = config()->string("database.connections.{$connection}.database");
        $index = config()->string('elasticsearch.indices.messages');

        if ($database !== self::DATABASE || $index !== self::MESSAGES_INDEX) {
            throw new \RuntimeException("Tests must use database social_test and index messages_test, got {$database} and {$index}. Check phpunit.xml.");
        }
    }
}
