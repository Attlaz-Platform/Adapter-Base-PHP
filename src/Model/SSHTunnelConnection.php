<?php
declare(strict_types=1);

namespace Attlaz\Adapter\Base\Model;

class SSHTunnelConnection
{
    public string $localHost;
    public int|null $localPort = null;

    public string $remoteHost;
    public int $remotePort;
}
