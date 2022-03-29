<?php
declare(strict_types=1);

namespace Attlaz\Adapter\Base\Model\Connection;

use Attlaz\Model\AdapterConnection;

interface AdapterConnectionFactory
{
    public function createAdapterConnection(AdapterConnection $adapterConfiguration): ?AdapterConnectionInstance;
}
