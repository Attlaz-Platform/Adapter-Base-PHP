<?php
declare(strict_types=1);

namespace Attlaz\Adapter\Base\Model\Connection;

use Attlaz\Model\AdapterConnection;

class AdapterConnectionDefinition extends AdapterConnection
{
    private array $configuration = [];

    public function getConfigurationInt(string $key, int|null $default = null): int|null
    {
        $value = $this->getConfiguration($key, null);
        if ($value === null) {
            return $default;
        }
        return (int)$value;
    }

    /**
     * @param string $key
     * @param string|null $default
     * @return string|null
     */
    public function getConfiguration(string $key, string|null $default = null): string|null
    {
        if (isset($this->configuration[$key]) && $this->configuration[$key] !== null) {
            return $this->configuration[$key];
        }
        return $default;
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
