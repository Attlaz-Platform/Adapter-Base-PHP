<?php
declare(strict_types=1);

namespace Attlaz\Adapter\Base\Client;

use Attlaz\Adapter\Base\Helper\ConnectionInactiveTrait;
use phpseclib3\Crypt\Common\PrivateKey;
use Psr\Log\LoggerAwareTrait;

class SSH2 extends \phpseclib3\Net\SSH2
{
    use ConnectionInactiveTrait;
    use LoggerAwareTrait;

    private string|null $username = null;
    private array|null|PrivateKey|string $loginArgs = null;

    private readonly string $label;

    public function __construct($host, $port = 22, $timeout = 10)
    {
        parent::__construct($host, $port, $timeout);
        $this->label = $host . ':' . $port;
    }

    public function isConnected($level = 0): bool
    {
        if ($this->hasBeenInactiveForTooLong()) {
            return false;
        }
        return parent::isConnected($level);
    }

    /**
     * This is our "hook" into the SSH client, every function calls this method before running the logic
     * @return bool
     */
    public function isAuthenticated(): bool
    {
        if ($this->getSecondsSinceLastCommand() !== null && $this->hasBeenInactiveForTooLong()) {
            $ok = $this->ping();
            if ($ok) {
                $this->updateLastCommandTime();
            } else {
                $this->reConnect();
            }
        }
        return parent::isAuthenticated();
    }

    public function login($username, ...$args): bool
    {
        if ($this->logger !== null) {
            $this->logger->debug('[SSH2] login', ['Instance' => $this->label, 'Username' => $username, 'Seconds since last command' => $this->getSecondsSinceLastCommand()]);
        }
        if (is_array($args)) {
            $args = $args[0];
        }
        $this->username = $username;
        $this->loginArgs = $args;
        $succes = parent::login($this->username, $this->loginArgs);
        if ($succes !== false) {
            $this->updateLastCommandTime();
        } else {
            throw new \Exception('Unable to connect to SSH2 `' . $this->label . '`');
        }
        return $succes;
    }

    public function disconnect(): void
    {
        parent::disconnect();
        $this->isConnected = false;
        $this->unsetLastCommandTime();
    }

    private function reConnect(): void
    {
        if ($this->logger !== null) {
            $this->logger->debug('[SSH2] reConnect', ['Instance' => $this->label, 'Seconds since last command' => $this->getSecondsSinceLastCommand()]);
        }
        $this->disconnect();
        $this->login($this->username, $this->loginArgs);
    }
}
