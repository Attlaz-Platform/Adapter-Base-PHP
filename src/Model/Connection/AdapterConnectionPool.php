<?php
declare(strict_types=1);

namespace Attlaz\Adapter\Base\Model\Connection;


interface AdapterConnectionPool
{
    public function getConnection(string $key): AdapterConnectionInstance|null;

    public function getConnectionDefinition(string $connectionKey): AdapterConnectionDefinition|null;
}
