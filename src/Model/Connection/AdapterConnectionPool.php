<?php
declare(strict_types=1);

namespace Attlaz\Adapter\Base\Model\Connection;

use Attlaz\Model\AdapterConnection as AdapterConnectionDefinition;

interface AdapterConnectionPool
{
    public function getConnection(string $key): AdapterConnectionInstance|null;

    public function getConnectionDefinition(string $connectionKey): AdapterConnectionDefinition|null;
}
