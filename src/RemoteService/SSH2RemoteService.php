<?php
declare(strict_types=1);

namespace Attlaz\Adapter\Base\RemoteService;


use Attlaz\Adapter\Base\Client\SFTP;
use Attlaz\Adapter\Base\Client\SSH2;
use Attlaz\Adapter\Base\Model\DiskInformation;
use Echron\Tools\ExceptionHelper;
use phpseclib3\Crypt\RSA;
use Psr\Log\LoggerAwareInterface;
use Psr\Log\LoggerAwareTrait;
use Psr\Log\LoggerInterface;

class SSH2RemoteService implements LoggerAwareInterface
{
    use LoggerAwareTrait;

    private SSH2|null $sshClient = null;
    private SFTP|null $sftpClient = null;

    private string $host;
    private int $port;
    private int $timeout;

    private string|null $username = null;
    private string|null $password = null;
    private bool $passwordIsKeyFile = false;
    private string|null $keyFilePassPhrase = null;

    private int|null $reconnectAfterInactivitySeconds = null;

    public function __construct(string $host, int $port = 22, int $timeout = 10)
    {

//        if (!\defined('NET_SSH2_CHANNEL_KEEP_ALIVE')) {
//            \define('NET_SSH2_CHANNEL_KEEP_ALIVE', 100);
//        }
        if (!\defined('NET_SSH2_LOGGING')) {
            \define('NET_SSH2_LOGGING', 2);
//            echo 'SET logging to 3' . \PHP_EOL;
        }
        if ($timeout < 10) {
            $timeout = 10;
        }

        $this->host = $host;
        $this->port = $port;
        $this->timeout = $timeout;
    }

    public function authenticate(string $username, string $password): void
    {
        $this->username = $username;
        $this->password = $password;
        $this->passwordIsKeyFile = false;
    }

    public function authenticateWithKeyFile(string $username, string $keyFilePath, string|null $passphrase = null): void
    {
        if (!\file_exists($keyFilePath)) {
            throw new \Exception('Unable to authenticate: key file "' . $keyFilePath . '" does not exist');
        }

        $this->username = $username;
        $this->password = $keyFilePath;
        $this->passwordIsKeyFile = true;
        $this->keyFilePassPhrase = $passphrase;
    }

    public function disconnect(): void
    {
        $this->disconnectSSH();
        $this->disconnectSFTP();
    }

    public function download(string $remoteFile, string $localFile): bool
    {
        $this->connect();
        $downloaded = $this->sftpClient->get($remoteFile, $localFile);

        if (!$downloaded) {
            throw new \Exception('File not downloaded: ' . $this->sftpClient->getLastSFTPError());
        }

        return $downloaded;
    }

    public function connect(): bool
    {
        if ($this->sshClient !== null && $this->sshClient->hasBeenInactiveForTooLong()) {
            $this->disconnectSSH();
        }
        if ($this->sftpClient !== null && $this->sftpClient->hasBeenInactiveForTooLong()) {
            $this->disconnectSFTP();
        }

        $authSSH = false;
        $authSFTP = false;
        if ($this->sshClient === null) {
            $this->sshClient = new SSH2($this->host, $this->port, $this->timeout);
            if ($this->reconnectAfterInactivitySeconds !== null) {
                $this->sshClient->setReconnectAfterInactivitySeconds($this->reconnectAfterInactivitySeconds);
            }
            if ($this->logger !== null) {
                $this->sshClient->setLogger($this->logger);
            }
            $authSSH = true;
        }
        if ($this->sftpClient === null) {
            $this->sftpClient = new SFTP($this->host, $this->port, $this->timeout);
            if ($this->reconnectAfterInactivitySeconds !== null) {
                $this->sftpClient->setReconnectAfterInactivitySeconds($this->reconnectAfterInactivitySeconds);
            }
            if ($this->logger !== null) {
                $this->sftpClient->setLogger($this->logger);
            }
            $authSFTP = true;
        }

        if ($authSSH || $authSFTP) {
            $this->auth($authSSH, $authSFTP);
        }

        return true;
    }

    public function setLogger(LoggerInterface $logger): void
    {
        if ($this->sshClient !== null) {
            $this->sshClient->setLogger($logger);
        }
        if ($this->sftpClient !== null) {
            $this->sftpClient->setLogger($logger);
        }
        $this->logger = $logger;
    }

    public function upload(string $localFile, string $remoteFile): bool
    {
        $this->connect();

        $uploaded = $this->sftpClient->put($remoteFile, $localFile, SFTP::SOURCE_LOCAL_FILE);

        if (!$uploaded) {
            throw new \Exception('File not uploaded: ' . $this->sftpClient->getLastSFTPError());
        }
        return $uploaded;
    }

    public function ping(): bool
    {
        $this->connect();

        return $this->sshClient->ping();
    }

    public function getDiskInformation(string $mountPoint): ?DiskInformation
    {
        $disksInformation = $this->getAllDisksInformation();
        foreach ($disksInformation as $diskInformation) {
            if ($diskInformation->mountedOn === $mountPoint) {
                return $diskInformation;
            }
        }
        return null;

    }

    /**
     * @return DiskInformation[]
     * @throws \Throwable
     */
    public function getAllDisksInformation(): array
    {

        $result = [];
        $totalOutput = $this->execute('df -k');

        $totalOutputLines = \explode(\PHP_EOL, $totalOutput);

        $keys = null;
        foreach ($totalOutputLines as $totalOutputLine) {
            $totalOutputLine = \str_replace('Mounted on', 'Mounted-on', $totalOutputLine);
            $totalOutputLine = preg_replace('/\s+/', '---', $totalOutputLine);
            $totalOutputLine = \str_replace('Mounted-on', 'Mounted on', $totalOutputLine);
            $data = \explode('---', $totalOutputLine);

            if (\is_null($keys)) {
                $keys = $data;
            } else {
                if (count($keys) === count($data)) {


                    $rawDiskInformation = \array_combine($keys, $data);


                    $diskInformation = new DiskInformation();
                    $diskInformation->fileSystem = $rawDiskInformation['Filesystem'];
                    $diskInformation->mountedOn = $rawDiskInformation['Mounted on'];

                    if (isset($rawDiskInformation['1K-blocks'])) {
                        $diskInformation->sizeBytes = (int)$rawDiskInformation['1K-blocks'] * 1024;
                    } else {
                        throw new \Exception('Unable to calculate correct disk size');
                    }

                    // Percentage might be more accurate
                    $diskInformation->usedBytes = (int)$rawDiskInformation['Used'] * 1024;

                    $used = $rawDiskInformation['Use%'];
                    $used = \str_replace('%', '', $used);
                    $used = \floatval($used);

                    $diskInformation->percentageUsed = $used;

                    $result[] = $diskInformation;
                } else {
//                    \var_dump($keys);
//                    \var_dump($data);
                }
            }


        }

        return $result;
    }

    public function execute(
        string        $command,
        callable|null $outputCallback = null,
        string        $lineSeparator = '',
        bool          $pty = false,
        int|null      $timeout = null
    ): string
    {
        if ($this->logger !== null) {
            $this->logger->debug('[SSH] execute: ' . $command);
        }
        //echo 'X [' . $command . ']' . \PHP_EOL;
//        if($timeout === 0 ||$timeout === -1)
//        {
//            $timeout = 100000;
//        }
        $this->connect();
        $output = [];

        $exception = null;
        $old = error_reporting(0);

//$this->sshClient->send

        $this->sshClient->setKeepAlive(20);
        if (!\is_null($timeout)) {
//            \var_dump('Set timeout ' . $timeout);
            $this->sshClient->setTimeout($timeout);
        } else {
            $this->sshClient->setTimeout(0);
        }
        if ($pty) {
            $this->sshClient->enablePTY();
        }
        try {
//            $time = time();

//            $this->sshClient->read()

//            $this->sshClient->enableQuietMode();


            $callback = function (string $line) use (&$output, $outputCallback) {
                //TODO: only send ping on certain intervals, not every time
//                echo 'RAW ' . $line . \PHP_EOL;
//                if ($time < (time() - (30))) {
//                    $p = $this->sshClient->ping();
//                    \var_dump($p);
//                    $time = time();
//                }

//                if (false) {
//                    $err = $this->sshClient->getStdError();
//                    if ($err !== '') {
//                        \var_dump('ERR: ' . $err);
//                    }
//                }


                $line = $this->cleanLine($line);
                if ($line !== '') {
                    //echo 'L: ' . $line . PHP_EOL;
                    $output[] = $line;

                    if (!is_null($outputCallback) && \is_callable($outputCallback)) {
                        $outputCallback($line);
                    }
                }
            };


            $result = $this->sshClient->exec($command, $callback);

            //var_dump($this->sshClient->isTimeout());
            if ($pty) {
                $hasMore = true;
                while ($hasMore) {
                    $data = $this->sshClient->read();
                    //\var_dump($data);
//                    $hasMore = $data !== null;
//                    echo 'X ' . $data . \PHP_EOL;

                    // echo 'D ' . $data . PHP_EOL;
                    if (!is_null($outputCallback) && \is_callable($outputCallback)) {
                        $outputCallback($data);
                    }

                    $hasMore = false;

                }
            }


            if ($this->sshClient->isTimeout()) {
                $exception = new \Exception('Unable to execute command (Timeout error)');
            }

            if (!$result) {
                if (ExceptionHelper::hasLastError()) {
                    $exception = ExceptionHelper::getLastError();
                } else {
                    $sshError = $this->sshClient->getLastError();
                    if (!\is_null($sshError) && !empty($sshError)) {
                        $exception = new \Exception('Unable to execute command (' . $sshError . ')');
                    } else {
                        $exception = new \Exception('Unable to execute command');
                    }

                }
            }
        } catch (\Throwable $ex) {
            $exception = $ex;
        }

        $err = $this->sshClient->getStdError();
        if ($err !== '') {
//            \var_dump($err);
//            die('---');
//            $exception = new \Exception($err);
//            \var_dump('ERR: ' . $err);
        }

        if ($pty) {
            $this->sshClient->disablePTY();
        }
        $this->sshClient->setTimeout($this->timeout);

        error_reporting($old);

        if (!\is_null($exception)) {
//            var_dump($this->sshClient->getLog());
            throw  $exception;
        }

        return \implode($lineSeparator, $output);
    }

    public function dirExists(string $path): bool
    {
        $this->connect();
        return $this->sftpClient->file_exists($path) && $this->sftpClient->is_dir($path);
    }

    public function linkExists(string $path): bool
    {
        $this->connect();
        return $this->sftpClient->file_exists($path) && $this->sftpClient->is_link($path);
    }

    public function delete(string $path, bool $recurse = false): bool
    {
        $this->connect();
        return $this->sftpClient->delete($path, $recurse);
    }

    public function setReconnectAfterInactivitySeconds(int $reconnectAfterInactivitySeconds): void
    {
        if ($this->sshClient !== null) {
            $this->sshClient->setReconnectAfterInactivitySeconds($reconnectAfterInactivitySeconds);
        }
        if ($this->sftpClient !== null) {
            $this->sftpClient->setReconnectAfterInactivitySeconds($reconnectAfterInactivitySeconds);
        }

        $this->reconnectAfterInactivitySeconds = $reconnectAfterInactivitySeconds;
    }

    public function getSSHClient(): SSH2
    {
        if ($this->sshClient === null) {
            $this->connect();
        }
        return $this->sshClient;
    }

    public function getSFTPClient(): SFTP
    {
        if ($this->sftpClient === null) {
            $this->connect();
        }
        return $this->sftpClient;
    }

    private function disconnectSSH(): void
    {
        if ($this->sshClient !== null) {
            $this->sshClient->disconnect();
            $this->sshClient = null;
        }
    }

    private function disconnectSFTP(): void
    {
        if ($this->sftpClient !== null) {
            $this->sftpClient->disconnect();
            $this->sftpClient = null;
        }
    }

    private function auth(bool $authSSH = true, bool $authSFTP = true): bool
    {
        if (!$authSSH && !$authSFTP) {
            return true;
        }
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
        if ($username === null) {
            throw new \Exception('Unable to authenticate (no username defined)');
        }
        if ($password === null) {
            throw new \Exception('Unable to authenticate (no password defined)');
        }
        if ($authSSH) {
            $success = $this->sshClient->login($username, $password);
            if (!$success) {
                $this->getLoginError($this->sshClient);
            }
        }
        if ($authSFTP) {
            $success = $this->sftpClient->login($username, $password);
            if (!$success) {
                $this->getLoginError($this->sftpClient);
            }
        }


        return true;
    }

    private function getLoginError(SSH2|SFTP $x): void
    {
        $error = $x->getLastError();

//            $log = $this->sshClient->getLog();
//            \var_dump($log);
        if ($error !== null) {
            if (str_starts_with($error, 'SSH_MSG_USERAUTH_FAILURE')) {
                throw new \Exception('Unable to authenticate (unknown reason: ' . $error . ')');
            }

            throw new \Exception('Unable to authenticate (unknown reason: ' . $error . ')');
        }
        throw new \Exception('Unable to authenticate (unknown reason)');
    }

    private function cleanLine(string $input): string
    {
        //Remove colors
        $input = addcslashes($input, "\0..\37!@\177..\377");
        $input = \str_replace([
            //            '\b',
            '\n',
        ], \PHP_EOL, $input);

        return trim($input);
    }
}
