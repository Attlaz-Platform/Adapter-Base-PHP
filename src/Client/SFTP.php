<?php
declare(strict_types=1);

namespace Attlaz\Adapter\Base\Client;

use Attlaz\Adapter\Base\Helper\ConnectionInactiveTrait;
use phpseclib3\Crypt\Common\PrivateKey;

class SFTP extends \phpseclib3\Net\SFTP
{
    use ConnectionInactiveTrait;


    private array|null|PrivateKey|string $loginArgs = null;
    private string|null $username = null;

    public function isConnected($level = 0): bool
    {
        if ($this->hasBeenInactiveForTooLong()) {
            return false;
        }
        return parent::isConnected($level);
    }

    public function isAuthenticated(): bool
    {
        $isAuthenticated = parent::isAuthenticated();
        if ($isAuthenticated) {
            $this->updateLastCommandTime();
        }
        return $isAuthenticated;
    }

    public function realpath($path): mixed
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

    public function login($username, ...$args): bool
    {
        $this->username = $username;
        $this->loginArgs = $args[0];
        $succes = parent::login($this->username, $this->loginArgs);
        if ($succes !== false) {
            $this->updateLastCommandTime();
        }
        return $succes;
    }

    public function disconnect(): void
    {
        parent::disconnect();
        $this->connected = false;
    }

    public function getUsername(): string|null
    {
        return $this->username;
    }

    public function getLoginArgs(): array|null|PrivateKey|string
    {
        return $this->loginArgs;
    }
}
