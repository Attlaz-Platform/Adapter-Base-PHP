<?php
declare(strict_types=1);

namespace Attlaz\Adapter\Base\Model\Connection;

use Attlaz\Adapter\Base\Model\Connection\Capability\Capability;

class ConnectionStatusInfo
{
    public bool $connected = false;
    public array $info = [];
    public string|null $error = null;
    /**
     * @var Capability[]
     */
    public array $capabilities = [];
    public string $version;

    public function addInfo(string $key, string $label, string|float|int|bool|null $value): void
    {
        $this->info[] = ['key' => $key, 'label' => $label, 'value' => $value];
    }
}
