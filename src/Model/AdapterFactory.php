<?php

declare(strict_types=1);

namespace Attlaz\Adapter\Base\Model;

interface AdapterFactory
{
    public function has(string $key): bool;

    public function getDefinitions(ConfigProvider $config = null): array;
}
