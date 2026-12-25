<?php

declare(strict_types=1);

namespace App\Utils\Logstash;

use Monolog\Formatter\LogstashFormatter;
use Monolog\Handler\SocketHandler;
use Monolog\Logger as MonologLogger;
use Psr\Log\LoggerInterface;

class Logger
{
    /**
     * @param array{protocol: string, host: string, port: int|string} $config
     */
    public function __invoke(array $config): LoggerInterface
    {
        $handler = new SocketHandler("{$config['protocol']}://{$config['host']}:{$config['port']}");
        $handler->setFormatter(new LogstashFormatter(config()->string('app.name')));

        return new MonologLogger('logstash.main', [$handler]);
    }
}
