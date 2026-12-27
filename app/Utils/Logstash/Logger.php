<?php

declare(strict_types=1);

namespace App\Utils\Logstash;

use Monolog\Formatter\LogstashFormatter;
use Monolog\Handler\FallbackGroupHandler;
use Monolog\Handler\RotatingFileHandler;
use Monolog\Handler\SocketHandler;
use Monolog\Logger as MonologLogger;
use Psr\Log\LoggerInterface;

class Logger
{
    private const int FALLBACK_DAYS = 14;
    private const float TIMEOUT = 2.0;

    /**
     * Logging must not break the application, so records go to a file while Logstash is unavailable.
     *
     * @param array{protocol: string, host: string, port: int|string, fallback_path: string} $config
     */
    public function __invoke(array $config): LoggerInterface
    {
        $handler = new FallbackGroupHandler([
            new SocketHandler(
                "{$config['protocol']}://{$config['host']}:{$config['port']}",
                writingTimeout: self::TIMEOUT,
                connectionTimeout: self::TIMEOUT,
            ),
            // writable for all, because the web server and the queue worker are different users
            new RotatingFileHandler($config['fallback_path'], self::FALLBACK_DAYS, filePermission: 0o666),
        ]);
        $handler->setFormatter(new LogstashFormatter(config()->string('app.name')));

        return new MonologLogger('logstash.main', [$handler]);
    }
}
