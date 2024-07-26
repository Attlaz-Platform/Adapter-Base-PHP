<?php
declare(strict_types=1);

namespace Attlaz\Adapter\Base;

use Attlaz\Adapter\Base\Model\Connection\AdapterConnectionDefinition;
use Attlaz\Adapter\Base\Model\Connection\AdapterConnectionFactory;
use Attlaz\Adapter\Base\Model\Connection\AdapterConnectionInstance;
use Attlaz\Adapter\Base\Model\Connection\AdapterConnectionPool;

class SftpFactory implements AdapterConnectionFactory
{


    public function __construct(private readonly AdapterConnectionPool|null $connectionPool = null)
    {

    }


    public function createAdapterConnection(AdapterConnectionDefinition $adapterConnectionDefinition): AdapterConnectionInstance|null
    {
        $hostname = $adapterConnectionDefinition->getConfiguration('hostname');

        $port = $adapterConnectionDefinition->getConfigurationInt('port', SftpConnection::PORT_DEFAULT);
        $username = $adapterConnectionDefinition->getConfiguration('username');
        $timeout = $adapterConnectionDefinition->getConfigurationInt('timeout', SftpConnection::TIMEOUT_DEFAULT);

        $ssh = new SftpConnection($adapterConnectionDefinition->getId(), $adapterConnectionDefinition->getName(), $hostname, $port, $timeout);


        $keyfile = $adapterConnectionDefinition->getConfiguration('keyfile');

        if (str_starts_with($keyfile, 'file:')) {
            $ssh->authenticateWithKeyFile($username, $keyfile);
        } else {
            $password = $keyfile;
            //$adapterConnectionDefinition->getConfiguration('password');
            if (\is_null($password)) {
                throw new \Exception('Unable to authenticate, no password defined');
            }
            $ssh->authenticate($username, $password);
        }
//        if (!empty($keyfile)) {
//
//        } else {
//
//        }

//        $publicKey = $adapterConfiguration->getConfiguration('public_key');
        return $ssh;
    }
}
