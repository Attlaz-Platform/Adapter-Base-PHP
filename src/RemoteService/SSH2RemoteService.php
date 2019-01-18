<?php
declare(strict_types=1);

namespace Attlaz\Adapter\Base\RemoteService;

use Echron\Tools\ExceptionHelper;
use phpseclib\Crypt\RSA;
use phpseclib\Net\SCP;
use phpseclib\Net\SSH2;

class SSH2RemoteService
{

    private $client;

    public function __construct(string $host, int $port = 22, int $timeout = 10)
    {
        $this->client = new SSH2($host, $port, $timeout);
    }

    public function authenticate(string $username, string $password)
    {
        $success = $this->client->login($username, $password);
        if (!$success) {
            throw new \Exception('Unable to authenticate (unknown reason)');
        }
    }

    public function authenticateWithKeyFile(string $username, string $keyFilePath)
    {
        $key = new RSA();

        if (!\file_exists($keyFilePath)) {
            throw new \Exception('Unable to authenticate: key file does not exist');
        }

        $key->loadKey(\file_get_contents($keyFilePath));
        $success = $this->client->login($username, $key);
        if (!$success) {
            throw new \Exception('Unable to authenticate (unknown reason)');
        }
    }

    public function download(string $remoteFile, string $localFile): bool
    {
        $scp = new SCP($this->client);

        return $scp->get($remoteFile, $localFile);
    }

    public function upload(string $localFile, string $remoteFile): bool
    {
        $scp = new SCP($this->client);

        return $scp->put($remoteFile, $localFile, SCP::SOURCE_LOCAL_FILE);
    }

    public function execute(string $command, callable $outputCallback = null): string
    {
        $output = '';

        $exception = null;
        $old = error_reporting(0);

        try {
            $result = $this->client->exec($command, function ($line) use (&$output, $outputCallback) {
                $line = $this->cleanLine($line);
                if ($line !== '') {
                    $output .= $line;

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
        error_reporting($old);

        if (!\is_null($exception)) {
            throw  $exception;
        }

        return $output;
    }

    private function cleanLine(string $input): string
    {
        $input = addcslashes($input, "\0..\37!@\177..\377");
        $input = \str_replace([
            '\b',
            '\n',
        ], '', $input);

        $input = trim($input);

        return $input;
    }
}
