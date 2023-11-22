<?php
declare(strict_types=1);

namespace Attlaz\Adapter\Base\Model\Connection;

use Attlaz\Model\AdapterConnection;

class AdapterConnectionDefinition extends AdapterConnection
{
    private array $configuration = [];

    /**
     * @param string $key
     * @param string|null $default
     * @return string|null
     */
    public function getConfiguration(string $key, string $default = null): string|null
    {
        return $this->configuration[$key] ?? $default;
    }

    public function setConfiguration(string $key, string $value): void
    {
        $this->configuration[$key] = $value;
    }

    public function getConfigurationKeys(): array
    {
        return array_keys($this->configuration);
    }
}
