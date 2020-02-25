<?php
declare(strict_types=1);

namespace Attlaz\Adapter\Base\RemoteService;

use Echron\Tools\ExceptionHelper;
use phpseclib3\Crypt\RSA;
use phpseclib3\Net\SFTP;
use phpseclib3\Net\SSH2;

class SSH2RemoteService
{
    /** @var SSH2 */
    private $client;

    private $host;
    private $port;
    private $timeout;

    private $connected = false;
    private $lastCommand = null;

    private $reconnectAfterSeconds = 5 * 60;

    private $username;
    private $password;
    private $passwordIsKeyFile = false;
    private $keyFilePassPhrase = null;

    public function __construct(string $host, int $port = 22, int $timeout = 10)
    {
        if (!\defined('NET_SSH2_CHANNEL_KEEP_ALIVE')) {
            \define('NET_SSH2_CHANNEL_KEEP_ALIVE', 100);
        }

        $this->host = $host;
        $this->port = $port;
        $this->timeout = $timeout;
    }

    public function authenticate(string $username, string $password)
    {
        $this->username = $username;
        $this->password = $password;
        $this->passwordIsKeyFile = false;
    }

    public function authenticateWithKeyFile(string $username, string $keyFilePath, string $passphrase = null)
    {
        if (!\file_exists($keyFilePath)) {
            throw new \Exception('Unable to authenticate: key file "' . $keyFilePath . '" does not exist');
        }

        $this->username = $username;
        $this->password = $keyFilePath;
        $this->passwordIsKeyFile = true;
        $this->keyFilePassPhrase = $passphrase;
    }

    private function auth(): bool
    {
        $username = $this->username;

        $password = null;
        if ($this->passwordIsKeyFile) {
            if (!\is_null($this->keyFilePassPhrase)) {
                $password = RSA::load(\file_get_contents($this->password), $this->keyFilePassPhrase);
            } else {
                $password = RSA::load(\file_get_contents($this->password));
            }
        } else {
            $password = $this->password;
        }

        $success = $this->client->login($username, $password);
        if (!$success) {
            throw new \Exception('Unable to authenticate (unknown reason)');
        }

        return true;
    }

    private function connect(): bool
    {
        if ($this->connected) {
            $secondsSinceLaste = gmdate('U') - $this->lastCommand;

            if ($secondsSinceLaste > $this->reconnectAfterSeconds) {
                //Reconnect
                $this->connected = false;

                if (!\is_null($this->client)) {
                    $this->client->disconnect();
                    $this->client = null;
                }
            }
        }

        if (!$this->connected) {
            $this->client = new SSH2($this->host, $this->port, $this->timeout);

            //TODO: check if credentials are provided
            $this->connected = $this->auth();
        }

        $this->lastCommand = gmdate('U');

        return $this->connected;
    }

    public function download(string $remoteFile, string $localFile): bool
    {
        $this->connect();
        $scp = new SFTP($this->client);

        return $scp->get($remoteFile, $localFile);
    }

    public function upload(string $localFile, string $remoteFile): bool
    {
        $this->connect();
        $scp = new SFTP($this->client);

        return $scp->put($remoteFile, $localFile, SFTP::SOURCE_LOCAL_FILE);
    }

    public function ping(): bool
    {
        $this->connect();

        return $this->client->ping();
    }

    public function execute(
        string $command,
        callable $outputCallback = null,
        string $lineSeparator = '',
        bool $pty = false
    ): string {
        $this->connect();
        $output = [];

        $exception = null;
        $old = error_reporting(0);

        if ($pty) {
            //   $this->client->disablePTY();
            $this->client->enablePTY();
        }
        try {
            $result = $this->client->exec($command, function ($line) use (&$output, $outputCallback) {
                $line = $this->cleanLine($line);
                if ($line !== '') {
                    $output[] = $line;

                    if (!is_null($outputCallback) && \is_callable($outputCallback)) {
                        $outputCallback($line);
                    }
                }
            });
            if (!$result) {
                if (ExceptionHelper::hasLastError()) {
                    $exception = ExceptionHelper::getLastError();
                } else {
                    $exception = new \Exception('Unable to execute command');
                }
            }
        } catch (\Throwable $ex) {
            $exception = $ex;
        }
        if ($pty) {
            $this->client->disablePTY();
        }

        //        \var_dump($this->client->getLog());
        //        \var_dump($this->client->getLastError());
        error_reporting($old);

        if (!\is_null($exception)) {
            throw  $exception;
        }

        return \implode($lineSeparator, $output);
    }

    private function cleanLine(string $input): string
    {
        //Remove colors
        $input = addcslashes($input, "\0..\37!@\177..\377");
        $input = \str_replace([
            //            '\b',
            '\n',
        ], \PHP_EOL, $input);

        $input = trim($input);

        return $input;
    }
}
