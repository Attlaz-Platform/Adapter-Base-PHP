<?php
declare(strict_types=1);

namespace Attlaz\Adapter\Base\RemoteService;

use Psr\Log\LoggerAwareInterface;

interface RemoteService extends LoggerAwareInterface
{
    public function connect(): bool;

    public function isConnected(): bool;

    public function getName(): string;
}
