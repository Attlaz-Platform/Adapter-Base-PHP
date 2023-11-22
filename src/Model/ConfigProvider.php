<?php
declare(strict_types=1);

namespace Attlaz\Adapter\Base\Model;

interface ConfigProvider
{
    public function has(string $key): bool;

    public function get(string $key, string|null $datatype = null): mixed;
}
