<?php

declare(strict_types=1);

namespace Tests\Unit\Utils\Logstash;

use App\Utils\Logstash\Logger;
use Tests\TestCase;

class LoggerTest extends TestCase
{
    private string $directory;

    public function setUp(): void
    {
        parent::setUp();

        $this->directory = \sys_get_temp_dir() . '/logstash_logger_' . \uniqid();
    }

    public function tearDown(): void
    {
        \array_map('unlink', $this->fallbackFiles());
        if (\is_dir($this->directory)) {
            \rmdir($this->directory);
        }

        parent::tearDown();
    }

    public function testRecordIsSentToLogstash(): void
    {
        $server = \stream_socket_server('tcp://127.0.0.1:0');
        $this->assertIsResource($server);
        $port = (int) \substr((string) \strrchr((string) \stream_socket_get_name($server, false), ':'), 1);

        $this->log($port, 'delivered');

        $connection = \stream_socket_accept($server, 1);
        $this->assertIsResource($connection);
        $this->assertStringContainsString('"message":"delivered"', (string) \fgets($connection));
        $this->assertSame([], $this->fallbackFiles());
    }

    public function testRecordIsWrittenToFileWhenLogstashIsUnavailable(): void
    {
        $this->log(1, 'not delivered');

        $files = $this->fallbackFiles();
        $this->assertCount(1, $files);
        $this->assertStringContainsString('not delivered', (string) \file_get_contents($files[0]));
        // the web server and the queue worker are different users
        $this->assertSame(0o666, \fileperms($files[0]) & 0o777);
    }

    private function log(int $port, string $message): void
    {
        $logger = new Logger()([
            'protocol' => 'tcp',
            'host' => '127.0.0.1',
            'port' => $port,
            'fallback_path' => "{$this->directory}/fallback.log",
        ]);
        $logger->error($message);
    }

    /**
     * @return list<string>
     */
    private function fallbackFiles(): array
    {
        return \glob("{$this->directory}/*") ?: [];
    }
}
