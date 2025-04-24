<?php
declare(strict_types=1);

namespace Attlaz\Adapter\Base\Model\Connection;

class ConnectionStatusInfo
{
    public bool $connected = false;
    public array $info = [];
    public string|null $error = null;
}
