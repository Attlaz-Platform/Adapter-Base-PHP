<?php
declare(strict_types=1);

namespace Attlaz\Adapter\Base\Model;

class SSHTunnelConnection
{
    public string $localHost;
    public ?int $localPort = null;

    public string $remoteHost;
    public int $remotePort;
}
