<?php
declare(strict_types=1);

namespace Attlaz\Adapter\Base\Model\Connection;

use Attlaz\Model\AdapterConnection;

interface AdapterConnectionPool
{
    public function getConnection(string $key): ?AdapterConnectionInstance;

    public function getConnectionDefinition(string $connectionKey): ?AdapterConnection;
}
