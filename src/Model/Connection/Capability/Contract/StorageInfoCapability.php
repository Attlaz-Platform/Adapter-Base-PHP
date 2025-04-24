<?php
declare(strict_types=1);

namespace Attlaz\Adapter\Base\Model\Connection\Capability\Contract;

interface StorageInfoCapability
{
    public function getStorageInfo(): array;
}
