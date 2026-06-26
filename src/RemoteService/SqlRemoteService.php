<?php
declare(strict_types=1);

namespace Attlaz\Adapter\Base\RemoteService;

use Attlaz\Adapter\Base\Helper\PortHelper;
use Attlaz\Adapter\Base\Model\Sql\InsertResult;
use Attlaz\Adapter\Base\Model\Sql\RemoveResult;
use Attlaz\Adapter\Base\Model\Sql\UpdateResult;
use Attlaz\Adapter\Base\Model\Ssh\SSHTunnelConnection;
use Attlaz\Adapter\Base\RemoteService\Helper\MysqlHelperUpdateEntityCollection;
use Attlaz\Adapter\Base\RemoteService\Helper\Remove\MysqlHelperRemoveEntityCollection;
use Attlaz\Adapter\Base\RemoteService\Helper\Result;
use Attlaz\Adapter\Base\RemoteService\Helper\SqlRemoteServiceHelper;
use Attlaz\Adapter\Base\RemoteService\Helper\SSHTunnel;
use Attlaz\AttlazMonolog\Model\Exception\ContextualException;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Exception\ConnectionLost;
use Doctrine\DBAL\Exception\DeadlockException;
use Doctrine\DBAL\Exception\LockWaitTimeoutException;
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

    /** Details of the currently open SSH tunnel, kept across database reconnects */
    private SSHTunnelConnection|null $sshTunnelConnection = null;

    /**
     * How long the database connection may sit idle before we proactively reconnect it.
     * Kept well above typical long-running-job gaps; the reactive "MySQL server has gone
     * away" retry in query() is the safety net for anything longer.
     */
    private int $reconnectAfterInactivitySeconds = 600;

    private int $maxQueryRetries = 2;
    // Deadlocks are cheap and common to retry (MySQL already rolled back the loser), so they
    // get a higher ceiling than connection-loss retries, paired with exponential backoff.
    private int $maxDeadlockRetries = 5;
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
        return (int)$this->executeResilient(fn() => $this->connection->delete($table, $criteria));
    }

    public function executeQuery(string $sql, array $params = [])
    {
        return $this->executeResilient(fn() => $this->connection->executeQuery($sql, $params));
    }

    /**
     * @param string $query
     * @param array $bind
     * @return Result
     * @throws \Throwable
     */
    public function query(string $query, array $bind = []): Result
    {
        try {
            // executeResilient reconnects + retries if the connection was lost
            return $this->executeResilient(fn() => $this->_formatResult($this->_helper->query($query, $bind)));
        } catch (\Throwable $ex) {
            if ($this->logger) {
                $this->logger->warning('Something went wrong while executing query: ' . $ex->getMessage());
            }
            throw new ContextualException('Unable to perform query', ['query' => $query, 'parameters' => $bind], 0, $ex);
        }
    }

    public function connect(): bool
    {
        if ($this->connected) {
            $secondsSinceLastQuery = \time() - $this->lastQuery;

            if ($secondsSinceLastQuery > $this->reconnectAfterInactivitySeconds) {
                if ($this->logger) {
                    $this->logger->info('Last query was ' . $secondsSinceLastQuery . ' seconds ago, reconnecting database connection');
                }
                // Reconnect only the database connection. We deliberately keep the SSH
                // tunnel open (see ensureSSHTunnel()) so an idle gap doesn't spawn a new
                // ssh process / SSH handshake every time.
                $this->connected = false;
                $this->connection->close();
            }
        }

        if (!$this->connected) {
            try {
                $sshTunnelConnection = $this->ensureSSHTunnel();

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
        return $this->executeResilient(function () use ($query, $bind) {
            $x = $this->connection->fetchAllAssociative($query, $bind);

            if (count($x) === 1) {
                return $x[0];
            }
            return null;
        });
    }

    /**
     * @throws \Exception
     */
    public function fetchAll(string $query, array $bind = []): array
    {
        return $this->executeResilient(fn() => $this->connection->fetchAllAssociative($query, $bind));
    }

    /**
     * @throws \Exception
     */
    public function insert(string $table, array $entries, bool $addIgnoreFlag = false): InsertResult
    {
        return $this->executeResilient(fn() => $this->_helper->insert($table, $entries, $addIgnoreFlag));
    }

    /**
     * @throws \Exception|\Throwable
     */
    public function update(MysqlHelperUpdateEntityCollection $entries): UpdateResult
    {
        return $this->executeResilient(fn() => $this->_helper->update($entries));
    }

    /**
     * @throws \Exception
     */
    public function remove(MysqlHelperRemoveEntityCollection $entries): RemoveResult
    {
        return $this->executeResilient(fn() => $this->_helper->remove($entries));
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
        return $this->executeResilient(fn() => $this->_helper->quoteValue($value));
    }

    /**
     * @throws \Exception
     */
    public function quoteValues(array $values): array
    {
        return $this->executeResilient(fn() => $this->_helper->quoteValues($values));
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

    public function setMaxDeadlockRetries(int $maxDeadlockRetries): void
    {
        $this->maxDeadlockRetries = $maxDeadlockRetries;
    }

    public function setCharset(string $charset): void
    {
        $this->charset = $charset;
    }

    public function setReconnectAfterInactivitySeconds(int $seconds): void
    {
        $this->reconnectAfterInactivitySeconds = $seconds;
    }

    /**
     * Run a database operation, transparently reconnecting and retrying it if the
     * connection turns out to be dead (e.g. during a long-running job where MySQL or the
     * SSH tunnel dropped while idle). The operation runs again only after a healthy
     * connection has been re-established; if it can't be, the original error propagates.
     *
     * @param callable():mixed $operation
     * @return mixed
     * @throws \Throwable
     */
    private function executeResilient(callable $operation, int $attempt = 0): mixed
    {
        try {
            // connect() is inside the try so a failed (re)connect during a transient
            // outage is retried too, not just a mid-operation connection loss.
            $this->connect();

            return $operation();
        } catch (\Throwable $ex) {
            if ($this->isRetryableConnectionError($ex) && $attempt < $this->maxQueryRetries) {
                if ($this->logger !== null) {
                    $this->logger->warning('Database connection problem, reconnecting and retrying', [
                        'attempt' => $attempt + 1,
                        'max' => $this->maxQueryRetries,
                        'reason' => $ex->getMessage(),
                    ]);
                }

                // Drop the dead DB connection; connect() will reuse the SSH tunnel if
                // it's still alive, or transparently reopen it if it died too.
                $this->reconnectDatabase();

                // Brief, growing backoff so a DB/tunnel that needs a moment recovers.
                \usleep(250000 * ($attempt + 1));

                return $this->executeResilient($operation, $attempt + 1);
            }

            if ($this->isDeadlock($ex) && $attempt < $this->maxDeadlockRetries) {
                // A deadlock victim's transaction was rolled back by MySQL, but the
                // connection is fine. Do NOT reconnect; just wait and retry the statement.
                // NOTE: only safe because these are self-contained statements. If a
                // caller wraps several statements in its own transaction, that whole
                // transaction must be retried at the caller level, not here.

                // Equal Jitter backoff: an exponentially growing floor (so each attempt
                // waits at least as long as the previous one) plus a random half on top
                // (so two deadlock victims don't keep colliding in lock-step). Capped at
                // 2s so the total retry budget stays bounded.
                $backoffMicros = (int) \min(2_000_000, 50_000 * (2 ** $attempt));
                $sleepMicros = \intdiv($backoffMicros, 2) + \random_int(0, \intdiv($backoffMicros, 2));

                if ($this->logger !== null) {
                    $this->logger->warning('Deadlock detected, retrying', [
                        'attempt' => $attempt + 1,
                        'max' => $this->maxDeadlockRetries,
                        'wait_ms' => \intdiv($sleepMicros, 1000),
                        'reason' => $ex->getMessage(),
                    ]);
                }

                \usleep($sleepMicros);

                return $this->executeResilient($operation, $attempt + 1);
            }

            throw $ex;
        }
    }

    private function reconnectDatabase(): void
    {
        if ($this->connected) {
            $this->connected = false;
            try {
                $this->connection->close();
            } catch (\Throwable) {
                // The connection is already gone; nothing to clean up
            }
        }
    }

    /**
     * Distinguish a connection-level problem (worth reconnecting + retrying) from a normal
     * SQL error (which we must not retry). Walks the exception chain because DBAL wraps the
     * driver error, and our own connect() wraps it again in a ContextualException.
     *
     * Deliberately conservative: only connection-establishment / connection-lost signals,
     * never things like syntax errors, constraint violations or query timeouts.
     */
    private function isRetryableConnectionError(\Throwable $ex): bool
    {
        $needles = [
            'gone away',            // MySQL server has gone away
            'Lost connection',      // Lost connection to MySQL server
            'Error while sending',  // Error while sending QUERY packet
            'Broken pipe',
            'Connection refused',   // DB briefly down / restarting
            'Too many connections', // rode out a connection spike
            'Connection timed out',
        ];

        $current = $ex;
        while ($current !== null) {
            if ($current instanceof ConnectionLost) {
                return true;
            }

            $message = $current->getMessage();
            if ($message !== '') {
                foreach ($needles as $needle) {
                    if (\stripos($message, $needle) !== false) {
                        return true;
                    }
                }
            }

            $current = $current->getPrevious();
        }

        return false;
    }

    /**
     * Detect a deadlock / lock-wait-timeout. These are transient: MySQL rolled back the
     * losing transaction, so the right response is a short wait + retry, not a crash.
     */
    private function isDeadlock(\Throwable $ex): bool
    {
        $current = $ex;
        while ($current !== null) {
            if ($current instanceof DeadlockException || $current instanceof LockWaitTimeoutException) {
                return true;
            }

            $message = $current->getMessage();
            if ($message !== ''
                && (\stripos($message, 'Deadlock found') !== false
                    || \stripos($message, 'Lock wait timeout') !== false)) {
                return true;
            }

            $current = $current->getPrevious();
        }

        return false;
    }

    /**
     * Open the SSH tunnel if needed and return its connection details (or null when no
     * tunnel is configured). The tunnel is kept open across database reconnects; we only
     * (re)open it when it was never opened or its local port is no longer listening.
     */
    private function ensureSSHTunnel(): ?SSHTunnelConnection
    {
        if ($this->sshTunnel === null) {
            return null;
        }

        // Reuse the existing tunnel while its local port is still listening
        if ($this->sshTunnelConnection !== null) {
            $localPort = $this->sshTunnelConnection->localPort;
            if ($localPort !== null && !PortHelper::isPortAvailable($this->sshTunnelLocalHost, $localPort)) {
                return $this->sshTunnelConnection;
            }
            if ($this->logger !== null) {
                $this->logger->info('SSH tunnel on local port ' . $localPort . ' is no longer open, reopening');
            }
            $this->sshTunnel->close();
            $this->sshTunnelConnection = null;
        }

        $connection = new SSHTunnelConnection();
        $connection->localPort = $this->sshTunnelLocalPort;
        $connection->localHost = $this->sshTunnelLocalHost;
        $connection->remoteHost = $this->sshTunnelRemoteHost;
        $connection->remotePort = $this->sshTunnelRemotePort;

        $this->sshTunnelConnection = $this->sshTunnel->open($connection, $this->sshTunnelVerbose);

        return $this->sshTunnelConnection;
    }

    public function disconnect(): void
    {
        if ($this->connected) {
            $this->connected = false;
            $this->connection->close();
        }

        // Always tear down the tunnel if present (also covers the case where connecting
        // threw after the tunnel was opened but before the DB connection succeeded).
        if ($this->sshTunnel !== null) {
            $this->sshTunnel->close();
            $this->sshTunnelConnection = null;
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
