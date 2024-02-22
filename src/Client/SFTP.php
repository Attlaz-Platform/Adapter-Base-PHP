<?php
declare(strict_types=1);

namespace Attlaz\Adapter\Base\Client;

use Attlaz\Adapter\Base\Helper\ConnectionInactiveTrait;

class SFTP extends \phpseclib3\Net\SFTP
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

    public function realpath($path)
    {
        if ($this->hasBeenInactiveForTooLong()) {
            // TODO: reconnect
        }
        $realpath = parent::realpath($path);
        if ($realpath !== false) {
            $this->updateLastCommandTime();
        }
        return $realpath;
    }

    public function disconnect(): void
    {
        parent::disconnect();
        $this->connected = false;
    }
}
