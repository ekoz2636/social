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
    private const string BUCKET = 'social-avatars-test';

    protected function setUp(): void
    {
        parent::setUp();

        $this->ensureWorkingDataIsNotUsed();
        Storage::fake(config()->string('filesystems.default'));
    }

    /**
     * Tests create and delete rows, documents and files, so they must never run against the working data.
     */
    private function ensureWorkingDataIsNotUsed(): void
    {
        $connection = config()->string('database.default');
        $database = config()->string("database.connections.{$connection}.database");
        $index = config()->string('elasticsearch.indices.messages');
        $bucket = config()->string('filesystems.disks.s3.bucket');

        if ($database !== self::DATABASE || $index !== self::MESSAGES_INDEX || $bucket !== self::BUCKET) {
            throw new \RuntimeException("Tests must use database social_test, index messages_test and bucket social-avatars-test, got {$database}, {$index} and {$bucket}. Check phpunit.xml.");
        }
    }
}
