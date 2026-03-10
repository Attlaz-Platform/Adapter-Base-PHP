<?php
declare(strict_types=1);

namespace Attlaz\Adapter\Base\RemoteService\Helper;

use Attlaz\Adapter\Base\Helper\PortHelper;
use Attlaz\Adapter\Base\Model\SSHTunnelConnection;
use Echron\Tools\FileSystem;
use Echron\Tools\StringHelper;
use Psr\Log\LoggerAwareInterface;
use Psr\Log\LoggerInterface;

class SSHTunnel implements LoggerAwareInterface
{
    private LoggerInterface|null $logger = null;

    public function __construct(private readonly string $authFile, private readonly string $username, private readonly string $hostname)
    {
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
        // TODO: how can we close the tunnel?
    }

    private bool $allowAutomaticOpenPortAssignation = true;

    public function setAllowAutomaticOpenPortAssignation(bool $allow): void
    {
        $this->allowAutomaticOpenPortAssignation = $allow;
    }

    public function open(SSHTunnelConnection $connectionDetails, bool $verbose = false): SSHTunnelConnection
    {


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

        $cmdParts = ['ssh'];

        $cmdParts[] = '-o StrictHostKeyChecking=no';
        $cmdParts[] = '-o LogLevel=ERROR';
        /**
         * BatchMode
         * If set to “yes”, passphrase/password querying will be disabled.
         * This option is useful in scripts and other batch jobs where no user is present to supply the password.
         * The argument must be “yes” or “no”. The default is “no”.
         */
        $cmdParts[] = '-o BatchMode=yes';
        $cmdParts[] = '-i ' . \escapeshellarg($authFile);
        $cmdParts[] = '-4 -f -N';
        $cmdParts[] = '-L  ' . (int)$connectionDetails->localPort . ':' . \escapeshellarg($connectionDetails->remoteHost) . ':' . (int)$connectionDetails->remotePort . ' ' . \escapeshellarg($this->username . '@' . $this->hostname);
//        $cmdParts[] = 'sleep 10  > /dev/null';

        $cmd = \implode(' ', $cmdParts);
        //Remote forwarding (ssh -R remote_port:local_address:local_port username@server.com)
        // $cmd = 'ssh -o StrictHostKeyChecking=no -o LogLevel=ERROR  -i ' . $authFile . ' -4 -f -R  ' . $remotePort .
        // ':10.5.4.248:' . $localPort . ' ' . $this->username . '@' . $this->hostname . ' sleep 10  > /dev/null';
        //        if ($verbose) {
        // $cmd = $cmd . ' -v';
        //


        $returnVar = 1;

        $res = exec($cmd, $output, $returnVar);

        switch ($returnVar) {
            case 0:

                //Tunnel is open!
                break;
            case 255:

                throw new \Exception('Unable to open SSH tunnel: connection refused');
            default:
                throw new \Exception('Unable to open SSH tunnel: unknown error');
        }
//        \unlink($authFile);

        return $createdConnectionDetails;
    }

    public function setLogger(LoggerInterface $logger): void
    {
        $this->logger = $logger;
    }

}
