<?php
declare(strict_types=1);

namespace Attlaz\Adapter\Base\RemoteService;

use Psr\Log\LoggerAwareTrait;

abstract class BaseRemoteService implements RemoteService
{
    use LoggerAwareTrait;

    protected bool $connected = false;

    abstract public function getName(): string;

    abstract public function connect(): bool;

    public function isConnected(): bool
    {
        return $this->connected;
    }

}
