<?php
declare(strict_types=1);

namespace Attlaz\Adapter\Base\Model\Connection;


interface AdapterConnectionPool
{
    /**
     * @template T extends AdapterConnectionInstance
     * @param string $connectionId
     * @param class-string<T> $className
     * @return T|null
     * @throws \Exception
     */
    public function getConnection(string $connectionId, string $className): AdapterConnectionInstance|null;

    public function getConnectionDefinition(string $connectionId): AdapterConnectionDefinition|null;

    /**
     * Disconnect all used connections
     * @return void
     */
    public function disconnectAll(): void;
}
