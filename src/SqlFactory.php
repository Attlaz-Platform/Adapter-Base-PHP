<?php
declare(strict_types=1);

namespace Attlaz\Adapter\Base;

use Attlaz\Adapter\Base\Model\Connection\AdapterConnectionFactory;
use Attlaz\Adapter\Base\Model\Connection\AdapterConnectionInstance;
use Attlaz\Adapter\Base\Model\Connection\AdapterConnectionPool;
use Attlaz\Adapter\Base\RemoteService\SqlRemoteService;
use Attlaz\Model\AdapterConnection;


class SqlFactory implements AdapterConnectionFactory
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


        $database = $adapterConfiguration->getConfiguration('database');
        $password = $adapterConfiguration->getConfiguration('password');
        $username = $adapterConfiguration->getConfiguration('username');

        $sql = new SqlRemoteService($database, $username, $password, $hostname, $port);

        $useSSH = $adapterConfiguration->getConfiguration('ssh');
        if ($useSSH === 'true' || $useSSH === true) {
            //TODO: get SSH connection details
        }
        return $sql;
    }
}
