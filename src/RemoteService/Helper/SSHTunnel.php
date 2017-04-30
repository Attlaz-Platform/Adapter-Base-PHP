<?php

namespace Attlaz\Adapter\Base\RemoteService\Helper;

use Echron\Tools\StringHelper;

class SSHTunnel
{
    private $authFile, $username, $hostname;

    public function __construct(string $authFile, string $username, string $hostname)
    {
        $this->authFile = $authFile;
        $this->username = $username;
        $this->hostname = $hostname;
    }

    private function copyAuthFileToTempDirectory(): string
    {
        //TODO: this is not secure!!!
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
            mkdir($tmpDir);

            return $tmpDir;
        }

        return $this->getTempDir();
    }

    public function open(int $localPort, int $remotePort, bool $verbose = false)
    {
        //   $oldErrorReporting = error_reporting(0);

//        ob_start();

        $authFile = $this->copyAuthFileToTempDirectory();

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
//        $cmd = 'ssh -o StrictHostKeyChecking=no -i ' . $authFile . ' -4 -f -L  3307:localhost:3306 ' . $this->username . '@' . $this->hostname . ' sleep 10  > /dev/null';
        $cmd = 'ssh -o StrictHostKeyChecking=no -i ' . $authFile . ' -4 -f -L  ' . $localPort . ':localhost:' . $remotePort . ' ' . $this->username . '@' . $this->hostname . ' sleep 10  > /dev/null';
//        if ($verbose) {
//            $cmd = $cmd . ' -v';
//        }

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

//        var_dump($output);
//
//        restore_error_handler();
//        error_reporting($oldErrorReporting);
        //TODO: workaround for sleep
        // sleep(1);

//        $out2 = ob_get_contents();
//
//        ob_end_clean();

//        var_dump($res);
//        var_dump($out2);
        //echo $out2;
    }

}