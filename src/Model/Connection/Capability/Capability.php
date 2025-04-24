<?php
declare(strict_types=1);

namespace Attlaz\Adapter\Base\Model\Connection\Capability;

class Capability
{
    public function __construct(private readonly string $name) {
    }

    public function getName(): string {
        return $this->name;
    }

    // Allow comparison between capability objects
    public function equals(Capability $other): bool {
        return $this->name === $other->getName();
    }

    // Common capabilities as static properties
    public static function STORAGE_METRICS(): self {
        return new self('STORAGE_METRICS');
    }

    public static function SYSTEM_HEALTH(): self {
        return new self('SYSTEM_HEALTH');
    }
}
