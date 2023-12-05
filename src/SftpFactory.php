<?php
declare(strict_types=1);

namespace Attlaz\Adapter\Base;

use Attlaz\Adapter\Base\Model\Connection\AdapterConnectionDefinition;
use Attlaz\Adapter\Base\Model\Connection\AdapterConnectionFactory;
use Attlaz\Adapter\Base\Model\Connection\AdapterConnectionInstance;
use Attlaz\Adapter\Base\Model\Connection\AdapterConnectionPool;
use Echron\Tools\StringHelper;

class SftpFactory implements AdapterConnectionFactory
{


    public function __construct(private readonly AdapterConnectionPool|null $connectionPool = null)
    {

    }


    public function createAdapterConnection(AdapterConnectionDefinition $adapterConnectionDefinition): AdapterConnectionInstance|null
    {
        $hostname = $adapterConnectionDefinition->getConfiguration('hostname');

        $port = (int)$adapterConnectionDefinition->getConfiguration('port');
        $username = $adapterConnectionDefinition->getConfiguration('username');

        $ssh = new SftpConnection($adapterConnectionDefinition->getId(), $adapterConnectionDefinition->getName(), $hostname, $port);


        $keyfile = $adapterConnectionDefinition->getConfiguration('keyfile');

        if (StringHelper::startsWith($keyfile, 'file:')) {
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
