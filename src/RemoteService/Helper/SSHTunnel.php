<?php
declare(strict_types=1);

namespace Attlaz\Adapter\Base\RemoteService\Helper;

use Attlaz\Adapter\Base\Helper\PortHelper;
use Echron\Tools\FileSystem;
use Echron\Tools\StringHelper;

class SSHTunnel
{
    private string $hostname;
    private string $username;
    private string $authFile;

    public function __construct(string $authFile, string $username, string $hostname)
    {
        $this->authFile = $authFile;
        $this->username = $username;
        $this->hostname = $hostname;
    }

    private function copyAuthFileToTempDirectory(): string
    {
        if (!\file_exists($this->authFile)) {
            throw new \Exception('Unable to authenticate: auth file "' . $this->authFile . '" does not exist');
        }
        // TODO: this is not secure!!!
        $tmpDir = $this->getTempDir();

        $authFile2 = $tmpDir . \DIRECTORY_SEPARATOR . 'id_rsa_attlaz';
        copy($this->authFile, $authFile2);

        $x = chmod($authFile2, 0400);

        return $authFile2;
    }

    private function getTempDir(): string
    {
        $rand = StringHelper::generateGuid();
        $tmpDir = \sys_get_temp_dir() . \DIRECTORY_SEPARATOR . $rand;
        if (!\is_dir($tmpDir)) {
            FileSystem::createDir($tmpDir);

            return $tmpDir;
        }

        return $this->getTempDir();
    }

    public function close()
    {
        // TODO: how can we close the tunnel?
    }

    public function open(int $localPort, string $remoteHost, int $remotePort, bool $verbose = false)
    {
        if ($verbose) {
            echo 'Open SSH tunnel 127.0.0.1:' . $localPort . ' > ' . $remoteHost . ':' . $remotePort . \PHP_EOL;
        }
        if (!PortHelper::isPortAvailable('127.0.0.1', $localPort)) {
            throw new \Exception('Local port "' . $localPort . '" is already in use');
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
        $cmdParts[] = '-i ' . $authFile . '';
        $cmdParts[] = '-4 -f';
        $cmdParts[] = '-L  ' . $localPort . ':' . $remoteHost . ':' . $remotePort . ' ' . $this->username . '@' . $this->hostname . '';
        $cmdParts[] = 'sleep 10  > /dev/null';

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
                break;
            default:
                throw new \Exception('Unable to open SSH tunnel: unknown error');
                break;
        }
        \unlink($authFile);
    }


}
