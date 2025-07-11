<?php
declare(strict_types=1);

namespace Attlaz\Adapter\Base\Model;


interface AdapterDefinitionsCollector
{
    public function getDefinitions(ConfigProvider|null $config = null): array;
}
