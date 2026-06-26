<?php
declare(strict_types=1);

namespace Attlaz\Adapter\Base\RemoteService\Helper;

use Attlaz\Adapter\Base\Helper\PortHelper;
use Attlaz\Adapter\Base\Model\Ssh\SSHTunnelConnection;
use Echron\Tools\FileSystem;
use Echron\Tools\StringHelper;
use Psr\Log\LoggerAwareInterface;
use Psr\Log\LoggerInterface;

class SSHTunnel implements LoggerAwareInterface
{
    private LoggerInterface|null $logger = null;

    /** @var resource|null Handle to the ssh process holding the tunnel open */
    private $process = null;

    /** @var array<int, resource> */
    private array $pipes = [];

    public function __construct(private readonly string $authFile, private readonly string $username, private readonly string $hostname)
    {
    }

    public function __destruct()
    {
        // Safety net: make sure the tunnel process is gone if the object is collected
        // without an explicit close().
        $this->close();
    }

    private function copyAuthFileToTempDirectory(): string
    {
        if (!\file_exists($this->authFile)) {
            throw new \Exception('Unable to authenticate: auth file "' . $this->authFile . '" does not exist');
        }


        // TODO: this is not secure!!!
        $tmpDir = \sys_get_temp_dir();
        if (!\is_dir($tmpDir)) {
            FileSystem::createDir($tmpDir);
        }
        if (!\is_dir($tmpDir)) {
            throw new \Exception('Unable to authenticate: unable to secure auth file');
        }

        $fileName = basename($this->authFile);

        $securedAuthFile = $tmpDir . \DIRECTORY_SEPARATOR . 'id-' . $fileName;

        $shouldCopy = true;
        if (\file_exists($securedAuthFile)) {
            $authFileHash = hash_file('md5', $this->authFile);
            $securedAuthFileHash = hash_file('md5', $securedAuthFile);
            $shouldCopy = $authFileHash !== $securedAuthFileHash;


            // TODO: rotate till we find a file that doesn't exist
        }


        if ($shouldCopy) {
            if ($this->logger !== null) {
                $this->logger->debug('[SSHTunnel] Copy auth file to secure location (' . $securedAuthFile . ')');
            }
            copy($this->authFile, $securedAuthFile);

            $x = chmod($securedAuthFile, 0400);
        }


        return $securedAuthFile;
    }

    private function getTempDir(int $attempt = 0): string
    {
        if ($attempt >= 10) {
            throw new \Exception('Unable to create temporary directory after ' . $attempt . ' attempts');
        }
        $rand = StringHelper::generateGuid();
        $tmpDir = \sys_get_temp_dir() . \DIRECTORY_SEPARATOR . $rand;
        if (!\is_dir($tmpDir)) {
            FileSystem::createDir($tmpDir);

            return $tmpDir;
        }

        return $this->getTempDir($attempt + 1);
    }

    public function close(): void
    {
        if (!\is_resource($this->process)) {
            return;
        }

        try {
            $status = \proc_get_status($this->process);
            if ($status['running'] === true) {
                // Politely ask ssh to stop ...
                \proc_terminate($this->process, 15); // SIGTERM

                // ... and give it a short grace period before forcing it
                $deadline = \microtime(true) + 2;
                while (\microtime(true) < $deadline) {
                    $status = \proc_get_status($this->process);
                    if ($status['running'] === false) {
                        break;
                    }
                    \usleep(50000);
                }

                $status = \proc_get_status($this->process);
                if ($status['running'] === true) {
                    \proc_terminate($this->process, 9); // SIGKILL
                }
            }
        } catch (\Throwable $ex) {
            if ($this->logger !== null) {
                $this->logger->warning('[SSHTunnel] Error while closing tunnel: ' . $ex->getMessage());
            }
        } finally {
            $this->closePipesAndProcess($this->pipes, $this->process);
            $this->pipes = [];
            $this->process = null;
        }
    }

    /**
     * @param array<int, resource> $pipes
     * @param resource $process
     */
    private function closePipesAndProcess(array $pipes, $process): void
    {
        foreach ($pipes as $pipe) {
            if (\is_resource($pipe)) {
                @\fclose($pipe);
            }
        }
        if (\is_resource($process)) {
            @\proc_close($process);
        }
    }

    private bool $allowAutomaticOpenPortAssignation = true;

    public function setAllowAutomaticOpenPortAssignation(bool $allow): void
    {
        $this->allowAutomaticOpenPortAssignation = $allow;
    }

    public function open(SSHTunnelConnection $connectionDetails, bool $verbose = false): SSHTunnelConnection
    {
        // Never leave a previous tunnel running when (re)opening on the same instance.
        $this->close();

        $createdConnectionDetails = $connectionDetails;
        if ($createdConnectionDetails->localPort === null) {
            $createdConnectionDetails->localPort = PortHelper::getAvailableLocalPort();
        }
        if ($this->allowAutomaticOpenPortAssignation && !PortHelper::isPortAvailable('127.0.0.1', $createdConnectionDetails->localPort)) {
            $createdConnectionDetails->localPort = PortHelper::getAvailableLocalPort();
        }

        if ($verbose && $this->logger !== null) {
            $this->logger->debug('[SSHTunnel] Open SSH tunnel 127.0.0.1:' . $connectionDetails->localPort . ' > ' . $this->hostname . ':' . $connectionDetails->remotePort);
        }

        if (!PortHelper::isPortAvailable('127.0.0.1', $connectionDetails->localPort)) {
            throw new \Exception('Local port "' . $connectionDetails->localPort . '" is already in use');
        }
        $authFile = $this->copyAuthFileToTempDirectory();

        //TODO: how to handle the host checking (MITM attack) because we skip the hostkeychecking?

        /**
         * Parameters:
         * -f this option “forks” the new SSH connection,
         * sending it to the background and leaving control with the local shell.
         * For port forwarding, this is necessary because we’ll be using local programs to communicate with the remote machine.
         *
         * -L local-port:remote-address:remote-port:
         * The -L option is for “local forwarding.”
         * It means we want SSH to tunnel commands sent via a port on our local machine to a specific port on the remote machine;
         * the colon-separated parameters that follow are the ports and address in question.
         * (There is a -R option that does the opposite — “remote forwarding” — we don’t use it here but can be quite useful in other applications.)
         *
         * -4 Forces connections using IPv4 addresses only.
         */
        //Local forwarding (ssh -L local_port:remote_address:remote_port username@server.com)

        // We launch ssh via proc_open (instead of the shell + `-f`) so we keep a handle to
        // the process and can actually terminate it in close(). Passing the command as an
        // array avoids a wrapping /bin/sh, so proc_terminate() signals ssh itself. We
        // therefore no longer pass `-f` (which would fork ssh away and lose the pid).
        /**
         * BatchMode
         * If set to “yes”, passphrase/password querying will be disabled.
         * This option is useful in scripts and other batch jobs where no user is present to supply the password.
         * The argument must be “yes” or “no”. The default is “no”.
         */
        $cmdParts = [
            'ssh',
            '-o', 'StrictHostKeyChecking=no',
            '-o', 'LogLevel=ERROR',
            '-o', 'BatchMode=yes',
            // Make ssh exit (non-zero) when the port forward can't be established, so we
            // detect the failure instead of keeping a useless tunnel process around.
            '-o', 'ExitOnForwardFailure=yes',
            // Keepalives so a dead remote makes ssh exit (freeing the local port) instead
            // of leaving a half-open tunnel; the connection layer then reopens it.
            '-o', 'ServerAliveInterval=15',
            '-o', 'ServerAliveCountMax=3',
            '-i', $authFile,
            '-4', '-N',
            '-L', (int)$connectionDetails->localPort . ':' . $connectionDetails->remoteHost . ':' . (int)$connectionDetails->remotePort,
            $this->username . '@' . $this->hostname,
        ];
//        $cmdParts[] = 'sleep 10  > /dev/null';

        //Remote forwarding (ssh -R remote_port:local_address:local_port username@server.com)
        // $cmd = 'ssh -o StrictHostKeyChecking=no -o LogLevel=ERROR  -i ' . $authFile . ' -4 -f -R  ' . $remotePort .
        // ':10.5.4.248:' . $localPort . ' ' . $this->username . '@' . $this->hostname . ' sleep 10  > /dev/null';
        //        if ($verbose) {
        // $cmd = $cmd . ' -v';
        //

        $descriptors = [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];

        $pipes = [];
        $process = \proc_open($cmdParts, $descriptors, $pipes);
        if (!\is_resource($process)) {
            throw new \Exception('Unable to start SSH tunnel process');
        }

        // We never write to ssh; close stdin and make the output pipes non-blocking so a
        // full pipe buffer can never stall the tunnel.
        if (isset($pipes[0]) && \is_resource($pipes[0])) {
            \fclose($pipes[0]);
            unset($pipes[0]);
        }
        foreach ($pipes as $pipe) {
            \stream_set_blocking($pipe, false);
        }

        // Wait until the local port is actually listening (tunnel ready), or ssh exits.
        $timeoutSeconds = 15;
        $start = \microtime(true);
        while (true) {
            $status = \proc_get_status($process);
            if ($status['running'] === false) {
                $stderr = isset($pipes[2]) && \is_resource($pipes[2]) ? (string)\stream_get_contents($pipes[2]) : '';
                $this->closePipesAndProcess($pipes, $process);
                throw new \Exception('Unable to open SSH tunnel (ssh exited with code ' . $status['exitcode'] . '): ' . \trim($stderr));
            }

            if (!PortHelper::isPortAvailable('127.0.0.1', $createdConnectionDetails->localPort)) {
                //Tunnel is open!
                break;
            }

            if ((\microtime(true) - $start) > $timeoutSeconds) {
                \proc_terminate($process, 15);
                $this->closePipesAndProcess($pipes, $process);
                throw new \Exception('Timeout (' . $timeoutSeconds . 's) waiting for SSH tunnel on local port ' . $createdConnectionDetails->localPort);
            }

            \usleep(100000);
        }
//        \unlink($authFile);

        $this->process = $process;
        $this->pipes = $pipes;

        return $createdConnectionDetails;
    }

    public function setLogger(LoggerInterface $logger): void
    {
        $this->logger = $logger;
    }

}
