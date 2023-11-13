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


    public function __construct(private readonly AdapterConnectionPool|null $connectionPool = null)
    {
    }

    public function createAdapterConnection(AdapterConnection $adapterConfiguration): ?AdapterConnectionInstance
    {
        $hostname = $adapterConfiguration->getConfiguration('hostname');
        $port = (int)$adapterConfiguration->getConfiguration('port');


        $database = $adapterConfiguration->getConfiguration('database');
        $password = $adapterConfiguration->getConfiguration('password');
        $username = $adapterConfiguration->getConfiguration('username');

        $sql = new SqlRemoteService($adapterConfiguration->getId(), $adapterConfiguration->getName(), $database, $username, $password, $hostname, $port);


        $sshConnectionKey = $adapterConfiguration->getConfiguration('ssh');

        if (!empty($sshConnectionKey)) {
            try {
                /** @var AdapterConnection $adapterConfiguration */
                $adapterConfiguration = $this->connectionPool->getConnectionDefinition($sshConnectionKey);

                // TODO: do we need to add additional validation?
                $hostname = $adapterConfiguration->getConfiguration('hostname');
                $port = (int)$adapterConfiguration->getConfiguration('port');
                $username = $adapterConfiguration->getConfiguration('username');
                $keyfile = $adapterConfiguration->getConfiguration('keyfile');

                $verbose = true;

                $sql->useSSHTunnel($keyfile, $username, $hostname, $port, $verbose);
            } catch (\Throwable $ex) {
                throw new \Exception('Unable to create SQL connection: Unable to get subconnection SSH', 0, $ex);
            }

        }
        return $sql;
    }
}
