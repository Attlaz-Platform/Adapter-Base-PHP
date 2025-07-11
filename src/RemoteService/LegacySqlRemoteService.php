<?php
declare(strict_types=1);

namespace Attlaz\Adapter\Base\RemoteService;

use Attlaz\Adapter\Base\Model\SSHTunnelConnection;
use Attlaz\Adapter\Base\RemoteService\Helper\MysqlHelperUpdateEntityCollection;
use Attlaz\Adapter\Base\RemoteService\Helper\Remove\MysqlHelperRemoveEntityCollection;
use Attlaz\Adapter\Base\RemoteService\Helper\Result;
use Attlaz\Adapter\Base\RemoteService\Helper\SqlRemoteServiceHelper;
use Attlaz\Adapter\Base\RemoteService\Helper\SSHTunnel;
use Attlaz\AttlazMonolog\Model\Exception\ContextualException;
use Echron\Tools\StringHelper;
use Laminas\Db\Adapter\Adapter;
use Laminas\Db\Adapter\Driver\ResultInterface;
use Laminas\Db\Adapter\Exception\RuntimeException;
use Laminas\Db\Adapter\Profiler\Profiler;
use Psr\Log\LoggerInterface;

class LegacySqlRemoteService implements RemoteService
{


    protected string|null $lastQuery = null;
    protected bool $connected = false;
    protected int $port;
    protected string $host;
    protected string $password;
    protected string $username;
    protected string $database;

    private Adapter $_client;
    private SqlRemoteServiceHelper|null $_helper = null;

    private LoggerInterface|null $logger = null;
    private bool $_debugQueries = false;


    private SSHTunnel|null $sshTunnel = null;

    private int|null $sshTunnelLocalPort = null;
    private string $sshTunnelLocalHost;
    private int $sshTunnelRemotePort;
    private string $sshTunnelRemoteHost;
    private bool $sshTunnelVerbose = false;

    private array|null $options = null;
    private array|null $driverOptions = null;

    public function __construct(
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

        $this->logger = null;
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

    public function enableDebug(): void
    {
        $this->_debugQueries = true;
        if ($this->_helper !== null) {
            $this->_helper->enableDebugQueries();
        }
    }

    public function disableDebug(): void
    {
        $this->_debugQueries = false;
        if ($this->_helper !== null) {
            $this->_helper->disableDebugQueries();
        }
    }

    public function useSSHTunnel(string $authFile, string $user, string $host, int|null $port = null, bool $verbose = true): void
    {

        $this->sshTunnel = new SSHTunnel($authFile, $user, $host);
        if ($this->logger !== null) {
            $this->sshTunnel->setLogger($this->logger);
        }

        $this->sshTunnelLocalPort = $port;
        $this->sshTunnelLocalHost = '127.0.0.1';
        $this->sshTunnelRemotePort = $this->port;
        $this->sshTunnelRemoteHost = $this->host;
        $this->sshTunnelVerbose = $verbose;
    }

    public function setLogger(LoggerInterface $logger): void
    {
        $this->logger = $logger;
        if (!\is_null($this->_helper)) {
            $this->_helper->setLogger($logger);
        }
        if (!\is_null($this->sshTunnel)) {
            $this->sshTunnel->setLogger($logger);
        }
    }

    public function getSSHTunnel(): ?SSHTunnel
    {
        return $this->sshTunnel;
    }

    /**
     * @param string $query
     * @param array $bind
     * @return Result
     * @throws \Throwable
     */
    public function query(string $query, array $bind = []): Result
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
            }

            if ($this->logger) {
                $this->logger->warning('Something went wrong while executing query: ' . $ex->getMessage());
            }
            throw new ContextualException('Unable to perform query', ['query' => $query, 'parameters' => $bind], 0, $ex);
        } catch (\Exception $ex) {
            throw new ContextualException('Unable to perform query', ['query' => $query, 'parameters' => $bind], 0, $ex);
        }
    }

    public function connect(): bool
    {
        if ($this->connected) {
            $reconnectAfter = 20;
            $secondsSinceLastQuery = gmdate('U') - $this->lastQuery;

            if ($secondsSinceLastQuery > $reconnectAfter) {
                if ($this->logger) {
                    $this->logger->info('Last query was ' . $secondsSinceLastQuery . ' seconds ago, reconnecting');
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
                $sshTunnelConnection = null;
                if (!\is_null($this->sshTunnel)) {
                    $connection = new SSHTunnelConnection();
                    $connection->localPort = $this->sshTunnelLocalPort;
                    $connection->localHost = $this->sshTunnelLocalHost;
                    $connection->remoteHost = $this->sshTunnelRemoteHost;
                    $connection->remotePort = $this->sshTunnelRemotePort;

                    $sshTunnelConnection = $this->sshTunnel->open($connection, $this->sshTunnelVerbose);
                }

                $cnf = [
                    'driver' => 'mysqli',
                    'database' => $this->database,
                    'username' => $this->username,
                    'password' => $this->password,
                    'hostname' => $this->host,
                    'port' => $this->port,
                    'charset' => 'utf8',
                ];

                if ($this->options !== null) {
                    $cnf['options'] = $this->options;
                }
                if ($this->driverOptions !== null) {
                    $cnf['driver_options'] = $this->driverOptions;
                }


                if (!\is_null($sshTunnelConnection)) {
                    $cnf['port'] = $sshTunnelConnection->localPort;
                    $cnf['hostname'] = $sshTunnelConnection->localHost;
                }


                $this->_client = new Adapter($cnf);
                $this->_client->getDriver()
                    ->getConnection()
                    ->connect();

                $_profiler = new Profiler();
                $this->_client->setProfiler($_profiler);
                // TODO: do we need to dispose of previous helpers?
                $this->_helper = new SqlRemoteServiceHelper($this->_client);
                if ($this->logger !== null) {
                    $this->_helper->setLogger($this->logger);
                }
                if ($this->_debugQueries) {
                    $this->_helper->enableDebugQueries();
                } else {
                    $this->_helper->disableDebugQueries();
                }
                $this->connected = true;
            } catch (\Throwable $ex) {
                $this->connected = false;
                throw new ContextualException('Unable to connect to SQL `' . $this->database . '@' . $this->host . ':' . $this->port . ' as ' . $this->username . ' (pw ' . StringHelper::mask($this->password) . ')`', [], 0, $ex);
            }
        }
        $this->lastQuery = gmdate('U');

        return $this->connected;
    }

    public function getName(): string
    {
        return 'SQL `' . $this->username . '@' . $this->host . ':' . $this->port . '/' . $this->database . '`';
    }

    /**
     * @param string $query
     * @param array $bind
     * @return mixed
     * @throws \Exception
     */
    public function fetchOne(string $query, array $bind = []): mixed
    {
        $result = $this->fetchAll($query, $bind);
        if (count($result->data) === 1) {
            return $result->data[0];
        }

        return null;
    }

    /**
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
     * @throws \Exception
     */
    public function insert(string $table, array $entries, bool $addIgnoreFlag = false): Result
    {
        $this->connect();
        //
        $queryResult = $this->_helper->insert($table, $entries, $addIgnoreFlag);

        return $this->_formatResult($queryResult);
    }

    /**
     * @throws \Exception|\Throwable
     */
    public function update(MysqlHelperUpdateEntityCollection $entries): Result
    {
        $this->connect();
        //
        $queryResult = $this->_helper->update($entries);

        return $this->_formatResult($queryResult);
    }

    /**
     * @throws \Exception
     */
    public function remove(MysqlHelperRemoveEntityCollection $entries): Result
    {
        $this->connect();
        $queryResult = $this->_helper->remove($entries);

        return $this->_formatResult($queryResult);
    }

    /**
     * @throws \Exception
     */
    public function quoteIdentifier(string $identifier): string
    {
        $this->connect();

        return $this->_helper->quoteIdentifier($identifier);
    }

    /**
     * @throws \Exception
     */
    public function quoteIdentifiers(array $identifiers): array
    {
        $this->connect();

        return $this->_helper->quoteIdentifiers($identifiers);
    }

    /**
     * @throws \Exception
     */
    public function quoteValue(string $value): string
    {
        $this->connect();

        return $this->_helper->quoteValue($value);
    }

    /**
     * @throws \Exception
     */
    public function quoteValues(array $values): array
    {
        $this->connect();

        return $this->_helper->quoteValues($values);
    }

    /**
     * @throws \Exception
     */
    public function getLastInsertId(): mixed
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

    public function getClient(): Adapter
    {
        return $this->_client;
    }

    public function setOptions(array $options): void
    {
        $this->options = $options;
    }

    public function setDriverOptions(array $driverOptions): void
    {
        $this->driverOptions = $driverOptions;
    }

    private function disconnect(): void
    {
        $this->connected = false;
        $this->sshTunnel->close();
    }

    /**
     * @param array|ResultInterface|bool $mysqlResult
     * @return Result
     */
    private function _formatResult(array|ResultInterface|bool $mysqlResult): Result
    {
        $affectedRows = 0;
        $data = [];
        if (is_array($mysqlResult)) {
            return new Result($affectedRows, $mysqlResult);
        }
        if ($mysqlResult instanceof ResultInterface) {
            $affectedRows = $mysqlResult->getAffectedRows();
            if ($mysqlResult->isQueryResult()) {
                foreach ($mysqlResult as $resultItem) {
                    $data[] = $resultItem;
                }
            }
            $result = new Result($affectedRows, $data);
            $result->lastGeneratedValue = $mysqlResult->getGeneratedValue();
            return $result;
        }

        return new Result($affectedRows, $data);
    }


}
