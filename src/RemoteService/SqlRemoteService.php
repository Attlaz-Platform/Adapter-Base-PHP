<?php
declare(strict_types=1);

namespace Attlaz\Adapter\Base\RemoteService;

use Attlaz\Adapter\Base\Helper\PortHelper;
use Attlaz\Adapter\Base\RemoteService\Helper\MysqlHelperUpdateEntityCollection;
use Attlaz\Adapter\Base\RemoteService\Helper\Remove\MysqlHelperRemoveEntityCollection;
use Attlaz\Adapter\Base\RemoteService\Helper\Result;
use Attlaz\Adapter\Base\RemoteService\Helper\SqlRemoteServiceHelper;
use Attlaz\Adapter\Base\RemoteService\Helper\SSHTunnel;
use Echron\DataTypes\BasicObject;
use Echron\Tools\StringHelper;
use Laminas\Db\Adapter\Adapter;
use Laminas\Db\Adapter\Exception\RuntimeException;
use Laminas\Db\Adapter\Profiler\Profiler;
use Psr\Log\LoggerInterface;

class SqlRemoteService extends BasicObject implements RemoteService
{
    protected $lastQuery = null;
    protected $database, $username, $password, $host, $port, $connected = false;
    /** @var  Adapter */
    private $_client;
    /**
     * @var SqlRemoteServiceHelper
     */
    private $_helper;
    /**
     * @var Profiler
     */
    private $_profiler;
    //
    private $_debugQueries = false;

    /** @var  LoggerInterface */
    private $logger;

    /** @var SSHTunnel */
    private $sshTunnel;

    private $sshTunnelLocalPort;
    private $sshTunnelLocalHost;
    private $sshTunnelRemotePort;
    private $sshTunnelRemoteHost;

    function __construct(
        string $database,
        string $username,
        string $password,
        string $host = 'localhost',
        int    $port = 3306
    )
    {
        $this->database = $database;
        $this->username = $username;
        $this->password = $password;
        $this->host = $host;
        $this->port = $port;
        //
        if (!extension_loaded('mysqli')) {
            throw new \Exception('Mysqli not loaded');
        }
        $this->connected = false;
        $this->_debugQueries = false;
    }

    //    public function __construct(MagentoMysqlRemoteServiceConfig $config)
    //    {
    //        parent::__construct($config);
    //
    //    }
    public function isConnected(): bool
    {
        return $this->connected;
    }

    public function useSSHTunnel(string $authFile, string $user, string $host, int $port = null)
    {
        if (\is_null($port)) {
            $port = PortHelper::getAvailableLocalPort();
        }

        $this->sshTunnel = new SSHTunnel($authFile, $user, $host);

        $this->sshTunnelLocalPort = $port;
        $this->sshTunnelLocalHost = '127.0.0.1';
        $this->sshTunnelRemotePort = $this->port;
        $this->sshTunnelRemoteHost = $this->host;
    }


    /**
     * @param       $query
     * @param array $bind
     *
     * @return Result
     * @throws \Exception
     */
    public function query($query, array $bind = [])
    {
        $this->connect();

        try {
            $queryResult = $this->_helper->query($query, $bind);

            return $this->_formatResult($queryResult);
        } catch (RuntimeException $ex) {
            if ($ex->getMessage() === 'MySQL server has gone away') {
                $this->logger->warning('MySQL server has gone away: closing connection & connecting again');
                //Reconnect & execute query (should we wait a second before reconnecting?
                $this->disconnect();
                //TODO: keep track of retries so we don't get into an infinit loop when we are unable to connect to
                // the server
                //TODO: should we reconnect immediately or wait a second
                return $this->query($query, $bind);
            } else {
                if ($this->logger) {
                    $this->logger->warning('Something went wrong while executing query: ' . $ex->getMessage());
                }
                throw $ex;
            }
        }
    }

    private function disconnect(): void
    {
        $this->connected = false;
        //  $this->sshTunnel->close();
    }

    public function connect(): bool
    {
        if ($this->connected) {
            $reconnectAfter = 20;
            $secondsSinceLaste = gmdate('U') - $this->lastQuery;

            if ($secondsSinceLaste > $reconnectAfter) {
                if ($this->logger) {
                    $this->logger->info('Last query was ' . $secondsSinceLaste . ' seconds ago, reconnecting');
                }
                //Reconnect
                $this->connected = false;
                $this->_client->getDriver()
                    ->getConnection()
                    ->disconnect();
            }
        }
        //TODO: when using a SSH tunnel, test if the tunnel is still open

        if (!$this->connected) {
            try {
                if (!\is_null($this->sshTunnel)) {
                    $this->sshTunnel->open($this->sshTunnelLocalPort, $this->sshTunnelRemoteHost, $this->sshTunnelRemotePort);
                }

                $cnf = [
                    'driver'   => 'mysqli',
                    'database' => $this->database,
                    'username' => $this->username,
                    'password' => $this->password,
                    'hostname' => $this->host,
                    'port'     => $this->port,
                    'charset'  => 'utf8',
                ];

                //                var_dump($this->sshTunnelLocalHost);
                //                var_dump($this->sshTunnelRemoteHost);
                if (!\is_null($this->sshTunnel)) {
                    $cnf['port'] = $this->sshTunnelLocalPort;
                    $cnf['hostname'] = $this->sshTunnelLocalHost;
                }
                //                var_dump($cnf);
                //                die('--');

                $this->_client = new Adapter($cnf);
                $this->_client->getDriver()
                    ->getConnection()
                    ->connect();

                $this->_profiler = new Profiler();
                $this->_client->setProfiler($this->_profiler);
                $this->_helper = new SqlRemoteServiceHelper($this->_client);
                if ($this->logger) {
                    $this->_helper->setLogger($this->logger);
                }
                $this->connected = true;
            } catch (\Exception $ex) {
                $this->connected = false;
                throw new \Exception('Unable to connect to MYSQL `' . $this->database . '@' . $this->host . ':' . $this->port . ' as ' . $this->username . ' (pw ' . StringHelper::mask($this->password) . ')`', 0, $ex);
            }
        }
        $this->lastQuery = gmdate('U');

        return $this->connected;
    }

    private function _formatResult($mysqlResult): Result
    {
        $affectedRows = 0;
        $data = [];
        if (is_array($mysqlResult)) {
            $data = $mysqlResult;
        } else {
            if ($mysqlResult instanceof \Laminas\Db\Adapter\Driver\Mysqli\Result) {
                $affectedRows = $mysqlResult->getAffectedRows();
                if ($mysqlResult->isQueryResult()) {
                    foreach ($mysqlResult as $resultItem) {
                        $data[] = $resultItem;
                    }
                }
            }
        }

        return new Result($affectedRows, $data);
    }

    public function getName(): string
    {
        return 'Magento MySQL `' . $this->username . '@' . $this->host . ':' . $this->port . '/' . $this->database . '`';
    }

    public function fetchOne(string $query, array $bind = [])
    {
        $result = $this->fetchAll($query, $bind);
        if (count($result->data) === 1) {
            return $result->data[0];
        }

        return null;
    }

    /**
     * @param       $query
     * @param array $bind
     *
     * @return Result
     * @throws \Exception
     */
    public function fetchAll(string $query, array $bind = []): Result
    {
        $this->connect();
        //
        $queryResult = $this->_helper->fetchAll($query, $bind);

        return $this->_formatResult($queryResult);
    }

    /**
     * @param string $table
     * @param array $entries
     *
     * @return Result
     */
    public function insert(string $table, array $entries): Result
    {
        $this->connect();
        //
        $queryResult = $this->_helper->insert($table, $entries);

        return $this->_formatResult($queryResult);
    }

    public function update(MysqlHelperUpdateEntityCollection $entries)
    {
        $this->connect();
        //
        $queryResult = $this->_helper->update($entries);

        return $this->_formatResult($queryResult);
    }

    public function remove(MysqlHelperRemoveEntityCollection $entries)
    {
        $this->connect();
        $queryResult = $this->_helper->remove($entries);

        return $this->_formatResult($queryResult);
    }

    public function quoteIdentifier(string $identifier)
    {
        $this->connect();

        return $this->_helper->quoteIdentifier($identifier);
    }

    public function quoteIdentifiers(array $identifiers)
    {
        $this->connect();

        return $this->_helper->quoteIdentifiers($identifiers);
    }

    public function quoteValue($value)
    {
        $this->connect();

        return $this->_helper->quoteValue($value);
    }

    public function quoteValues(array $values)
    {
        $this->connect();

        return $this->_helper->quoteValues($values);
    }

    public function getLastInsertId()
    {
        $this->connect();

        return $this->_client->getDriver()
            ->getLastGeneratedValue();
    }

    public function getPlaceHolders(int $count): string
    {
        if ($count < 1) {
            throw new \Exception('Placeholder count must be larger than one, ' . $count . ' given');
        }

        return '?' . str_repeat(',?', $count - 1);
    }

    //    public function debug()
    //    {
    //        return $this->_profiler->getProfiles();
    //    }
    public function setLogger(LoggerInterface $logger)
    {
        $this->logger = $logger;
        if ($this->_helper) {
            $this->_helper->setLogger($logger);
        }
    }

    public function getClient(): Adapter
    {
        return $this->_client;
    }
}
