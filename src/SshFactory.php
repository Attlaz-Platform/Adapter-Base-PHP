<?php
declare(strict_types=1);

namespace Attlaz\Adapter\Base;

use Attlaz\Adapter\Base\Model\Connection\AdapterConnectionFactory;
use Attlaz\Adapter\Base\Model\Connection\AdapterConnectionInstance;
use Attlaz\Adapter\Base\Model\Connection\AdapterConnectionPool;
use Attlaz\Adapter\Base\RemoteService\SSH2RemoteService;
use Attlaz\Model\AdapterConnection;

class SshFactory implements AdapterConnectionFactory
{
    private ?AdapterConnectionPool $connectionPool = null;

    public function __construct(AdapterConnectionPool $connectionPool = null)
    {
        $this->connectionPool = $connectionPool;
    }


    public function createAdapterConnection(AdapterConnection $adapterConfiguration): ?AdapterConnectionInstance
    {
        $hostname = $adapterConfiguration->getConfiguration('hostname');

        $port = (int)$adapterConfiguration->getConfiguration('port');
        $username = $adapterConfiguration->getConfiguration('username');

        $ssh = new SSH2RemoteService($hostname, $port);


        $keyfile = $adapterConfiguration->getConfiguration('keyfile');
        if (!empty($keyfile)) {
            $ssh->authenticateWithKeyFile($username, $keyfile);
        } else {
            $password = $adapterConfiguration->getConfiguration('password');
            if (\is_null($password)) {
                throw new \Exception('Unable to authenticate, no password defined');
            }
            $ssh->authenticate($username, $password);
        }

//        $publicKey = $adapterConfiguration->getConfiguration('public_key');
        return $ssh;
    }
}
