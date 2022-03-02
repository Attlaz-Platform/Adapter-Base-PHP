<?php
declare(strict_types=1);

namespace Attlaz\Adapter\Base;

use Attlaz\Adapter\Base\RemoteService\SqlRemoteService;
use Attlaz\Project\App\Config;
use Attlaz\Project\Connections\AdapterConnectionDefinition;
use Attlaz\Project\Connections\AdapterFactory;
use Attlaz\Project\Connections\ConnectionPool;

class SqlFactory implements AdapterFactory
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
        $hostname = $adapterConfiguration->getConfiguration('hostname');
        if (!\is_null($hostname)) {
            $hostname = $this->connectionPool->patchConfigValue($hostname);
        }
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
