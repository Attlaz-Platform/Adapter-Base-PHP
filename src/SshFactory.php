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


    public function __construct(private readonly AdapterConnectionPool|null $connectionPool = null)
    {

    }


    public function createAdapterConnection(AdapterConnection $adapterConfiguration): AdapterConnectionInstance|null
    {
        $hostname = $adapterConfiguration->getConfiguration('hostname');

        $port = (int)$adapterConfiguration->getConfiguration('port');
        $username = $adapterConfiguration->getConfiguration('username');

        $ssh = new SSH2RemoteService($adapterConfiguration->getId(), $adapterConfiguration->getName(), $hostname, $port);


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
