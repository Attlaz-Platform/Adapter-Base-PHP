<?php
declare(strict_types=1);

namespace Attlaz\Adapter\Base\Model\Connection;

use Attlaz\Model\AdapterConnection as AdapterConnectionDefinition;

interface AdapterConnectionFactory
{
    public function createAdapterConnection(AdapterConnectionDefinition $adapterConfiguration): AdapterConnectionInstance|null;
}
