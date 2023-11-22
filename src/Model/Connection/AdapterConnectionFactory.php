<?php
declare(strict_types=1);

namespace Attlaz\Adapter\Base\Model\Connection;

interface AdapterConnectionFactory
{
    public function createAdapterConnection(AdapterConnectionDefinition $adapterConnectionDefinition): AdapterConnectionInstance|null;
}
