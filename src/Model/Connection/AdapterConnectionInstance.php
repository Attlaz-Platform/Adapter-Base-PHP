<?php
declare(strict_types=1);

namespace Attlaz\Adapter\Base\Model\Connection;

use Attlaz\Adapter\Base\Model\Connection\Capability\Capability;

interface AdapterConnectionInstance
{
    public function getId(): string;

    public function getName(): string;

    public function hasCapability(Capability $capability): bool;

    /**
     * @return Capability[]
     */
    public function getCapabilities(): array;

    /**
     * Provides connection information
     * @return ConnectionStatusInfo
     */
    public function getInfo(): ConnectionStatusInfo;

    /**
     * Disconnects the connection if open
     * @return void
     */
    public function disconnect(): void;
}
