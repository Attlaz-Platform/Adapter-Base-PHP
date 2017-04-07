<?php
declare(strict_types=1);

namespace Attlaz\Adapter\Base\RemoteService;

use Echron\DataTypes\BasicObject;
use Psr\Log\LoggerInterface;

abstract class BaseRemoteService extends BasicObject implements RemoteService
{
    /** @var bool */
    protected $connected = false;
    /** @var  LoggerInterface */
    protected $logger;

    public final function setLogger(LoggerInterface $logger)
    {
        $this->logger = $logger;
    }

    abstract public function getName(): string;

    abstract public function connect(): bool;

    public function isConnected(): bool
    {
        return $this->connected;
    }

}
