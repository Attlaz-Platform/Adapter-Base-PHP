<?php
declare(strict_types=1);

namespace Attlaz\Adapter\Base\Client;

use Attlaz\Adapter\Base\Helper\ConnectionInactiveTrait;
use phpseclib3\Crypt\Common\PrivateKey;
use Psr\Log\LoggerAwareTrait;

class SFTP extends \phpseclib3\Net\SFTP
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

    public function isAuthenticated(): bool
    {
        $isAuthenticated = parent::isAuthenticated();
//        $this->logger->debug('[SFTP] isAuthenticated', [
//            'Is Authenticated' => $isAuthenticated,
//            'Seconds since last command' => $this->getSecondsSinceLastCommand(),
//            'Has been inactive for too long' => $this->hasBeenInactiveForTooLong(),
//        ]);

        //  if ($isAuthenticated) {
        // TODO: this is not correct as there is no call to the server! Should we send a ping command?
        // $this->updateLastCommandTime();
        // }
        return $isAuthenticated;
    }

    /**
     * This is our "hook" into the SFTP client, every function calls this method before running the logic
     * @param $path
     * @return mixed
     */
    public function realpath($path): mixed
    {
        if ($this->logger !== null) {
//            $this->logger->debug('[SFTP] realpath', [
//                'Path' => $path,
//                'Seconds since last command' => $this->getSecondsSinceLastCommand(),
//                'Has been inactive for too long' => $this->hasBeenInactiveForTooLong(),
//            ]);
        }
        if ($this->hasBeenInactiveForTooLong()) {
            $ok = $this->ping();
            if ($ok) {
                $this->updateLastCommandTime();
            } else {
                $this->reConnect();
            }
        }
        $realpath = parent::realpath($path);
        if ($realpath !== false) {
            $this->updateLastCommandTime();
        }
        return $realpath;
    }

    public function login($username, ...$args): bool
    {
        if ($this->logger !== null) {
            $this->logger->debug('[SFTP] login', [
                'Instance' => $this->label,
                'Username' => $username,
                'Seconds since last command' => $this->getSecondsSinceLastCommand(),
            ]);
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
            throw new \Exception('Unable to authenticate to SFTP `' . $this->label . '`');
        }
        return $succes;
    }

    public function disconnect(): void
    {
        if ($this->logger !== null) {
//            $this->logger->debug('[SFTP] disconnect', [
//                'Seconds since last command' => $this->getSecondsSinceLastCommand(),
//            ]);
        }
        parent::disconnect();
        $this->isConnected = false;
        $this->unsetLastCommandTime();
    }

    public function getUsername(): string|null
    {
        return $this->username;
    }

    public function getLoginArgs(): array|null|PrivateKey|string
    {
        return $this->loginArgs;
    }

    private function reConnect(): void
    {
        if ($this->logger !== null) {
            $this->logger->debug('[SFTP] reConnect', [
                'Instance' => $this->label,
                'Seconds since last command' => $this->getSecondsSinceLastCommand(),
            ]);
        }
        $this->disconnect();
        $this->login($this->username, $this->loginArgs);

    }
}
