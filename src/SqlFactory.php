<?php
declare(strict_types=1);

namespace Attlaz\Adapter\Base;

use Attlaz\Adapter\Base\Model\Connection\AdapterConnectionDefinition;
use Attlaz\Adapter\Base\Model\Connection\AdapterConnectionFactory;
use Attlaz\Adapter\Base\Model\Connection\AdapterConnectionInstance;
use Attlaz\Adapter\Base\Model\Connection\AdapterConnectionPool;
use Psr\Log\LoggerInterface;


class SqlFactory implements AdapterConnectionFactory
{

    public function __construct(
        private readonly AdapterConnectionPool $connectionPool,
        private readonly LoggerInterface       $logger
    )
    {
    }

    public function createAdapterConnection(AdapterConnectionDefinition $adapterConnectionDefinition): AdapterConnectionInstance|null
    {
        $hostname = $adapterConnectionDefinition->getConfiguration('hostname');
        $port = $adapterConnectionDefinition->getConfigurationInt('port', SqlConnection::PORT_DEFAULT);


        $database = $adapterConnectionDefinition->getConfiguration('database');
        $password = $adapterConnectionDefinition->getConfiguration('password');
        $username = $adapterConnectionDefinition->getConfiguration('username');

        $sql = new SqlConnection($adapterConnectionDefinition->getId(), $adapterConnectionDefinition->getName(), $database, $username, $password, $hostname, $port);
        $sql->setLogger($this->logger);

        $sshConnectionKey = $adapterConnectionDefinition->getConfiguration('ssh');

        if (!empty($sshConnectionKey)) {
            try {

                $adapterConnectionDefinition = $this->connectionPool->getConnectionDefinition($sshConnectionKey);
                if ($adapterConnectionDefinition === null) {
                    throw new \Exception('Connection not found');
                }
                // TODO: do we need to add additional validation?
                $hostname = $adapterConnectionDefinition->getConfiguration('hostname');
                $port = $adapterConnectionDefinition->getConfigurationInt('port');
                $username = $adapterConnectionDefinition->getConfiguration('username');
                $keyfile = $adapterConnectionDefinition->getConfiguration('keyfile');
                if ($keyfile === null || $keyfile === '') {
                    throw new \Exception('Key file must be defined to use SSH tunnel');
                }
                $verbose = true;

                $sql->useSSHTunnel($keyfile, $username, $hostname, $port, $verbose);
            } catch (\Throwable $ex) {
                throw new \Exception('Unable to create SQL connection: Unable to get subconnection SSH', 0, $ex);
            }

        }
        return $sql;
    }
}
