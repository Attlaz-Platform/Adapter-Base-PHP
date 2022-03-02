<?php
declare(strict_types=1);

namespace Attlaz\Adapter\Base;

use Attlaz\Adapter\Base\RemoteService\SSH2RemoteService;
use Attlaz\Project\App\Config;
use Attlaz\Project\Connections\AdapterConnectionDefinition;
use Attlaz\Project\Connections\AdapterFactory;
use Attlaz\Project\Connections\ConnectionPool;

class SshFactory implements AdapterFactory
{
    private ?ConnectionPool $connectionPool;

    public function __construct(?ConnectionPool $connectionPool = null)
    {
        $this->connectionPool = $connectionPool;
    }

    public function getDefinitions(Config $config = null): array
    {
        return [];
    }

    public function createAdapterConnection(AdapterConnectionDefinition $adapterConfiguration)
    {
        // TODO: move this to the connection module itself
        $hostname = $adapterConfiguration->getConfiguration('hostname');
        if (!\is_null($hostname)) {
            $hostname = $this->connectionPool->patchConfigValue($hostname);
        }

        $port = (int)$adapterConfiguration->getConfiguration('port');
//        $port = $this->config->patchConfigValue($port);

        $username = $adapterConfiguration->getConfiguration('username');
//        $username = $this->config->patchConfigValue($username);

        $ssh = new SSH2RemoteService($hostname, $port);


        $keyfile = $adapterConfiguration->getConfiguration('keyfile');
        if (!\is_null($keyfile)) {
            $keyfile = $this->connectionPool->patchConfigValue($keyfile);
            $ssh->authenticateWithKeyFile($username, $keyfile);
        } else {
            $password = $adapterConfiguration->getConfiguration('password');
            if (!\is_null($password)) {
                $password = $this->connectionPool->patchConfigValue($password);
            } else {
                throw new \Exception('Unable to authenticate, no password defined');
            }
            $ssh->authenticate($username, $password);
        }

//        $publicKey = $adapterConfiguration->getConfiguration('public_key');
        return $ssh;
    }
}
