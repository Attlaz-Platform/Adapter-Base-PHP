<?php
declare(strict_types=1);

namespace Attlaz\Adapter\Base\RemoteService;

use Attlaz\Adapter\Base\Model\Sql\InsertResult;
use Attlaz\Adapter\Base\Model\Sql\RemoveResult;
use Attlaz\Adapter\Base\Model\Sql\UpdateResult;
use Attlaz\Adapter\Base\Model\SSHTunnelConnection;
use Attlaz\Adapter\Base\RemoteService\Helper\MysqlHelperUpdateEntityCollection;
use Attlaz\Adapter\Base\RemoteService\Helper\Remove\MysqlHelperRemoveEntityCollection;
use Attlaz\Adapter\Base\RemoteService\Helper\Result;
use Attlaz\Adapter\Base\RemoteService\Helper\SqlRemoteServiceHelper;
use Attlaz\Adapter\Base\RemoteService\Helper\SSHTunnel;
use Attlaz\AttlazMonolog\Model\Exception\ContextualException;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Result as DBALResult;
use Echron\Tools\StringHelper;
use Psr\Log\LoggerInterface;

class SqlRemoteService implements RemoteService
{


    protected int|null $lastQuery = null;
    protected bool $connected = false;
    protected int $port;
    protected string $host;
    protected string $password;
    protected string $username;
    protected string $database;

    private Connection $connection;
    private SqlRemoteServiceHelper|null $_helper = null;

    private LoggerInterface|null $logger = null;
    private bool $_debugQueries = false;


    private SSHTunnel|null $sshTunnel = null;

    private int|null $sshTunnelLocalPort = null;
    private string $sshTunnelLocalHost;
    private int $sshTunnelRemotePort;
    private string $sshTunnelRemoteHost;
    private bool $sshTunnelVerbose = false;

    private int $maxQueryRetries = 2;
    private string $charset = 'utf8mb4';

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
        if (!\extension_loaded('mysqli')) {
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
        if ($this->_helper !== null) {
            $this->_helper->setLogger($logger);
        }
        if ($this->sshTunnel !== null) {
            $this->sshTunnel->setLogger($logger);
        }
    }

    public function getSSHTunnel(): ?SSHTunnel
    {
        return $this->sshTunnel;
    }

    public function delete(string $table, array $criteria): int
    {
        $this->connect();

        $result = $this->connection->delete($table, $criteria);


        return (int)$result;
    }

    public function executeQuery(string $sql, array $params = [])
    {
        $this->connect();
        return $this->connection->executeQuery($sql, $params);
    }

    /**
     * @param string $query
     * @param array $bind
     * @return Result
     * @throws \Throwable
     */
    public function query(string $query, array $bind = [], int $retryCount = 0): Result
    {
        $this->connect();

        try {

            $queryResult = $this->_helper->query($query, $bind);

            return $this->_formatResult($queryResult);
        } catch (\Exception $ex) {
            // TODO: this might be a different error when switching to Doctrine
            if ($retryCount < $this->maxQueryRetries && $ex->getMessage() === 'MySQL server has gone away') {
                if ($this->logger) {
                    $this->logger->warning('MySQL server has gone away: closing connection & connecting again', ['retry count' => $retryCount]);
                }
                $this->disconnect();
                return $this->query($query, $bind, $retryCount + 1);
            }

            if ($this->logger) {
                $this->logger->warning('Something went wrong while executing query: ' . $ex->getMessage());
            }
            throw new ContextualException('Unable to perform query', ['query' => $query, 'parameters' => $bind], 0, $ex);
        }
    }

    public function connect(): bool
    {
        if ($this->connected) {
            $reconnectAfter = 20;
            $secondsSinceLastQuery = \time() - $this->lastQuery;

            if ($secondsSinceLastQuery > $reconnectAfter) {
                if ($this->logger) {
                    $this->logger->info('Last query was ' . $secondsSinceLastQuery . ' seconds ago, reconnecting');
                }
                //Reconnect: fully disconnect (incl. the SSH tunnel) before opening a new
                // connection, otherwise the old tunnel process would be orphaned.
                $this->disconnect();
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
                    'dbname' => $this->database,
                    'user' => $this->username,
                    'password' => $this->password,
                    'host' => $this->host,
                    'port' => $this->port,
                    'charset' => $this->charset,
                ];

                if ($this->options !== null) {
                    $cnf['options'] = $this->options;
                }
                if ($this->driverOptions !== null) {
                    $cnf['driverOptions'] = $this->driverOptions;
                }


                if (!\is_null($sshTunnelConnection)) {
                    $cnf['port'] = $sshTunnelConnection->localPort;
                    $cnf['host'] = $sshTunnelConnection->localHost;
                }


                $this->connection = DriverManager::getConnection($cnf);

                // This method makes sure the connection is opened (else the connection is lazy opened, which is maybe better?)
                $this->connection->getServerVersion();
//                $this->_client->getDriver()
//                    ->getConnection()
//                    ->connect();

//                $_profiler = new Profiler();
//                $this->_client->setProfiler($_profiler);
                // TODO: do we need to dispose of previous helpers?
                $this->_helper = new SqlRemoteServiceHelper($this->connection);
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
        $this->lastQuery = \time();

        return $this->connected;
    }

    public function getName(): string
    {
        return 'SQL `' . $this->username . '@' . $this->host . ':' . $this->port . '/' . $this->database . '`';
    }

    /**
     * @param string $query
     * @param array $bind
     * @return array|null
     * @throws ContextualException
     */
    public function fetchOne(string $query, array $bind = []): array|null
    {
        $this->connect();

        $x = $this->connection->fetchAllAssociative($query, $bind);

        if (count($x) === 1) {
            return $x[0];
        }
        return null;
    }

    /**
     * @throws \Exception
     */
    public function fetchAll(string $query, array $bind = []): array
    {
        $this->connect();

        return $this->connection->fetchAllAssociative($query, $bind);

    }

    /**
     * @throws \Exception
     */
    public function insert(string $table, array $entries, bool $addIgnoreFlag = false): InsertResult
    {
        $this->connect();

        return $this->_helper->insert($table, $entries, $addIgnoreFlag);

    }

    /**
     * @throws \Exception|\Throwable
     */
    public function update(MysqlHelperUpdateEntityCollection $entries): UpdateResult
    {
        $this->connect();

        return $this->_helper->update($entries);
    }

    /**
     * @throws \Exception
     */
    public function remove(MysqlHelperRemoveEntityCollection $entries): RemoveResult
    {
        $this->connect();
        return $this->_helper->remove($entries);

    }

    /**
     * @param string $identifier
     * @return string
     * @throws \Exception
     */
    public function quoteIdentifier(string $identifier): string
    {
        $this->connect();
        return $this->connection->quoteIdentifier($identifier);
    }

    /**
     * @param string[] $identifiers
     * @return string[]
     * @throws ContextualException
     */
    public function quoteIdentifiers(array $identifiers): array
    {
        $this->connect();

        return array_map(function ($x) {
            return $this->connection->quoteIdentifier($x);
        }, $identifiers);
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
    public function getLastInsertId(): int|string
    {
        $this->connect();

        return $this->connection->lastInsertId();
    }

    public function getPlaceHolders(int $count): string
    {
        if ($count < 1) {
            throw new \Exception('Placeholder count must be larger than one, ' . $count . ' given');
        }

        return '?' . str_repeat(',?', $count - 1);
    }

    public function getConnection(): Connection
    {
        return $this->connection;
    }

    public function setOptions(array $options): void
    {
        $this->options = $options;
    }

    public function setDriverOptions(array $driverOptions): void
    {
        $this->driverOptions = $driverOptions;
    }

    public function setMaxQueryRetries(int $maxQueryRetries): void
    {
        $this->maxQueryRetries = $maxQueryRetries;
    }

    public function setCharset(string $charset): void
    {
        $this->charset = $charset;
    }

    public function disconnect(): void
    {
        if (!$this->connected) {
            return;
        }

        $this->connected = false;
        $this->connection->close();

        if ($this->sshTunnel !== null) {
            $this->sshTunnel->close();
        }
    }

    /**
     * @param array|DBALResult|bool $mysqlResult
     * @return Result
     */
    private function _formatResult(array|DBALResult|bool $mysqlResult): Result
    {
        // echo 'Format result' . PHP_EOL;
        // TODO: this is not a good method, the result can be anything, there is a lot of overhead
        $affectedRows = 0;
        $data = [];
        if (\is_array($mysqlResult)) {
            // var_dump($mysqlResult);
            return new Result($affectedRows, $mysqlResult);
        }
        if ($mysqlResult instanceof DBALResult) {


            $affectedRows = $mysqlResult->rowCount();
            if (\is_numeric($affectedRows)) {
                return new Result($affectedRows, []);
            }
            // var_dump($affectedRows);
            //  echo get_class($mysqlResult);
            // var_dump($mysqlResult);
            //  $affectedRows = 0;// $mysqlResult->getAffectedRows();
            // if ($mysqlResult->isQueryResult()) {
//            foreach ($mysqlResult as $resultItem) {
//                $data[] = $resultItem;
//            }
            //}
            $result = new Result($affectedRows, $mysqlResult->fetchAllAssociative());
            //   $result->lastGeneratedValue = $this->getLastInsertId();
            return $result;
        }

        return new Result($affectedRows, $data);
    }


}
