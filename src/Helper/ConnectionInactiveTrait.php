<?php
declare(strict_types=1);

namespace Attlaz\Adapter\Base\Helper;


trait ConnectionInactiveTrait
{
    private bool $connected = false;
    private int|null $lastCommand = null;
    private int $reconnectAfterInactivitySeconds = 5 * 60;

    public function hasBeenInactiveForTooLong(): bool
    {
        if ($this->lastCommand === null) {
            return true;
        }
        $secondsSinceLastCommand = (int)gmdate('U') - (int)$this->lastCommand;

        return $secondsSinceLastCommand > $this->reconnectAfterInactivitySeconds;
    }

    public function updateLastCommandTime(): void
    {
        $this->lastCommand = (int)gmdate('U');
    }

    public function unsetLastCommandTime(): void
    {
        $this->lastCommand = null;
    }

    public function setReconnectAfterInactivitySeconds(int $reconnectAfterInactivitySeconds): void
    {
        $this->reconnectAfterInactivitySeconds = $reconnectAfterInactivitySeconds;
    }
}
