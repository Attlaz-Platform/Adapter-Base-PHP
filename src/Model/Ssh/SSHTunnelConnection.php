<?php
declare(strict_types=1);

namespace Attlaz\Adapter\Base\Model\Ssh;

class SSHTunnelConnection
{
    public string $localHost;
    public int|null $localPort = null;

    public string $remoteHost;
    public int $remotePort;
}
