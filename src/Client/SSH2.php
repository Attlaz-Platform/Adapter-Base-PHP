<?php
declare(strict_types=1);

namespace Attlaz\Adapter\Base\Client;

use Attlaz\Adapter\Base\Helper\ConnectionInactiveTrait;

class SSH2 extends \phpseclib3\Net\SSH2
{
    use ConnectionInactiveTrait;

    public function isConnected(): bool
    {
        if ($this->hasBeenInactiveForTooLong()) {
            return false;
        }
        return parent::isConnected();
    }

    public function isAuthenticated(): bool
    {
        $isAuthenticated = parent::isAuthenticated();
        if ($isAuthenticated) {
            $this->updateLastCommandTime();
        }
        return $isAuthenticated;
    }

    public function disconnect(): void
    {
        parent::disconnect();
        $this->connected = false;
    }
}
