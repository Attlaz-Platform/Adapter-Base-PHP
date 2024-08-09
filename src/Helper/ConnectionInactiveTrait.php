<?php
declare(strict_types=1);

namespace Attlaz\Adapter\Base\Helper;


trait ConnectionInactiveTrait
{
    private bool $isConnected = false;
    private int|null $lastCommandTime = null;
    private int $reconnectAfterInactivitySeconds = 5 * 60;

    public function hasBeenInactiveForTooLong(): bool
    {
        $secondsSinceLastCommand = $this->getSecondsSinceLastCommand();
        if ($secondsSinceLastCommand === null) {
            return true;
        }
        return $secondsSinceLastCommand > $this->reconnectAfterInactivitySeconds;
    }

    public function updateLastCommandTime(): void
    {
        $this->lastCommandTime = time();
    }

    public function unsetLastCommandTime(): void
    {
        $this->lastCommandTime = null;
    }

    public function setReconnectAfterInactivitySeconds(int $reconnectAfterInactivitySeconds): void
    {
        $this->reconnectAfterInactivitySeconds = $reconnectAfterInactivitySeconds;
    }

    /**
     * Get seconds since last command was run, returns null if command was never executed or was unset
     * @return int|null
     */
    public function getSecondsSinceLastCommand(): int|null
    {
        if ($this->lastCommandTime === null) {
            return null;
        }
        return time() - $this->lastCommandTime;
    }
}
