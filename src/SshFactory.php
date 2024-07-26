<?php
declare(strict_types=1);

namespace Attlaz\Adapter\Base;

use Attlaz\Adapter\Base\Model\Connection\AdapterConnectionDefinition;
use Attlaz\Adapter\Base\Model\Connection\AdapterConnectionFactory;
use Attlaz\Adapter\Base\Model\Connection\AdapterConnectionInstance;
use Attlaz\Adapter\Base\Model\Connection\AdapterConnectionPool;

class SshFactory implements AdapterConnectionFactory
{


    public function __construct(
        private readonly AdapterConnectionPool|null $connectionPool = null
    )
    {

    }


    public function createAdapterConnection(AdapterConnectionDefinition $adapterConnectionDefinition): AdapterConnectionInstance|null
    {
        $hostname = $adapterConnectionDefinition->getConfiguration('hostname');
        // TODO: check if configuration is defined, if not, use default value
        $port = (int)$adapterConnectionDefinition->getConfiguration('port');
        $timeout = (int)$adapterConnectionDefinition->getConfiguration('timeout');
        $username = $adapterConnectionDefinition->getConfiguration('username');


        $ssh = new SshConnection($adapterConnectionDefinition->getId(), $adapterConnectionDefinition->getName(), $hostname, $port, $timeout);


        $keyfile = $adapterConnectionDefinition->getConfiguration('keyfile');
        if (!empty($keyfile)) {
            $ssh->authenticateWithKeyFile($username, $keyfile);
        } else {
            $password = $adapterConnectionDefinition->getConfiguration('password');
            if (\is_null($password)) {
                throw new \Exception('Unable to authenticate, no password defined');
            }
            $ssh->authenticate($username, $password);
        }

//        $publicKey = $adapterConfiguration->getConfiguration('public_key');
        return $ssh;
    }
}
