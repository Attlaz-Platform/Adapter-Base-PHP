<?php

namespace Attlaz\Adapter\Base\Model\Connection;

interface AdapterConnectionPool
{
    public function getConnection(string $key): ?AdapterConnectionInstance;
}
