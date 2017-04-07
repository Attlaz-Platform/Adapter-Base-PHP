<?php
declare(strict_types=1);

namespace Attlaz\Adapter\Base\RemoteService;

use Attlaz\Adapter\Base\RemoteService\Helper\MysqlHelperUpdateEntityCollection;
use Attlaz\Adapter\Base\RemoteService\Helper\Result;
use Attlaz\Adapter\Base\RemoteService\Helper\SqlRemoteServiceHelper;
use Echron\DataTypes\BasicObject;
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
                //echo 'LAST QUERY MORE THAN ' . readableSeconds($reconnectAfter) . ': ' . readableSeconds($secondsSinceLaste) . PHP_EOL;
                //MySQL server has gone away
                //Reconnect
                $this->connected = false;
                $this->_client->getDriver()
                              ->getConnection()
                              ->disconnect();
            }

            //            if ($secondsSinceLaste > 300) {
            //                $this->_client->getDriver()
            //                              ->getConnection()
            //                              ->disconnect();
            //
            //                $this->connected = false;
            //            }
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
            // var_dump($cnf);

            try {
                $this->_client = new Adapter($cnf);
                $this->_client->getDriver()
                              ->getConnection()
                              ->connect();

                // var_dump($this->_client->getDriver()->getConnection()->isConnected());

                $this->_profiler = new Profiler();
                $this->_client->setProfiler($this->_profiler);
                $this->_helper = new SqlRemoteServiceHelper($this->_client);
                $this->_helper->setLogger($this->logger);
                $this->connected = true;
            } catch (\Exception $ex) {
                //  dump($ex->getMessage());
                $this->connected = false;
                throw new \Exception('Unable to connect to MYSQL `' . $this->database . '@' . $this->host . ':' . $this->port . ' as ' . $this->username . ' (pw ' . maskPassword($this->password) . ')`');
            }
            //  die('Connected');
            //$this->_debug('Connected');

        }
        $this->lastQuery = gmdate('U');

        return $this->connected;
    }

    private function _formatResult($mysqlResult)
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

    public function fetchOne($query, array $bind = [])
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
    public function fetchAll($query, array $bind = [])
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
    public function insert($table, array $entries)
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

    public function quoteIdentifier($identifier)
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
