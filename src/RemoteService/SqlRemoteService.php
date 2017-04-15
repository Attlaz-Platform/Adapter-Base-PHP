<?php
declare(strict_types=1);

namespace Attlaz\Adapter\Base\RemoteService;

use Attlaz\Adapter\Base\RemoteService\Helper\MysqlHelperUpdateEntityCollection;
use Attlaz\Adapter\Base\RemoteService\Helper\Result;
use Attlaz\Adapter\Base\RemoteService\Helper\SqlRemoteServiceHelper;
use Echron\DataTypes\BasicObject;
use Echron\Tools\StringHelper;
use Psr\Log\LoggerInterface;

use Zend\Db\Adapter\Adapter;
use Zend\Db\Adapter\Profiler\Profiler;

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

    function __construct(string $database, string $username, string $password, string $host = 'localhost', int $port = 3306)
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

    public function useSSHTunnel(string $authFile, string $user, string $host, bool $verbose = false)
    {
        //TODO: this is not secure!!!
        $tmpDir = \sys_get_temp_dir() . \DIRECTORY_SEPARATOR . '.ssh';
        mkdir($tmpDir);
        $authFile2 = $tmpDir . \DIRECTORY_SEPARATOR . 'id_rsa_attlaz';
        copy($authFile, $authFile2);

        $x = chmod($authFile2, 0400);

        $this->startSSHTunnel($authFile2, $user, $host, $verbose);

        unlink($authFile2);
        rmdir($tmpDir);
    }

    private function startSSHTunnel(string $authFile, string $user, string $host, bool $verbose = false)
    {
        $cmd = 'ssh -o StrictHostKeyChecking=no -i ' . $authFile . ' -4fNg -L 3307:localhost:3306 ' . $user . '@' . $host . ' sleep 10 > /dev/null';
        if ($verbose) {
            $cmd = $cmd . ' -v';
        }
        $res = shell_exec($cmd);

        //TODO: workaround for sleep
        sleep(1);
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

        //
        $queryResult = $this->_helper->query($query, $bind);

        return $this->_formatResult($queryResult);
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

        if (!$this->connected) {
            $cnf = [
                'driver'   => 'mysqli',
                'database' => $this->database,
                'username' => $this->username,
                'password' => $this->password,
                'hostname' => $this->host,
                'port'     => $this->port,
                'charset'  => 'utf8',
            ];

            try {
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
                throw new \Exception('Unable to connect to MYSQL `' . $this->database . '@' . $this->host . ':' . $this->port . ' as ' . $this->username . ' (pw ' . StringHelper::mask($this->password) . ')`');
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
            if ($mysqlResult instanceof \Zend\Db\Adapter\Driver\Mysqli\Result) {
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
}
