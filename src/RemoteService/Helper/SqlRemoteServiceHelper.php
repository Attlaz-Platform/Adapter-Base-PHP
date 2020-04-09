<?php
declare(strict_types=1);

namespace Attlaz\Adapter\Base\RemoteService\Helper;

use Attlaz\Adapter\Base\RemoteService\Helper\Remove\MysqlHelperRemoveEntity;
use Attlaz\Adapter\Base\RemoteService\Helper\Remove\MysqlHelperRemoveEntityCollection;
use Echron\Tools\VarHelper;
use Laminas\Db\Adapter\Adapter;
use Psr\Log\LoggerAwareInterface;
use Psr\Log\LoggerInterface;

class SqlRemoteServiceHelper implements LoggerAwareInterface
{
    /**
     * Database adapter
     * @var Adapter
     */
    private $_connection;

    /** @var  LoggerInterface */
    private $logger;

    public function __construct(Adapter $connection)
    {
        $this->_connection = $connection;
    }

    public function fetchOne(string $query, array $bind = [])
    {
        $result = $this->query($query, $bind);
        //        $statement = $this->_connection->createStatement($query);
        //        $result = $statement->execute($bind);
        $return = $result->current();

        return $return;
    }

    /**
     * @param       $query
     * @param array $bind
     *
     * @return Result
     * @throws \Exception
     */
    public function query(string $query, array $bind = [])
    {
        $statement = $this->_connection->createStatement($query);
        $result = null;

        $this->_debugQuery($query, $bind);
        try {
            /** @var Result $result */
            $result = $statement->execute($bind);
        } catch (\Throwable $ex) {
            if ($this->logger) {
                $this->logger->error('Unable to execute query', ['ex' => $ex]);
            }

            $this->_debugQuery($query);
            // output($query);
            throw $ex;
        }

        return $result;
    }

    private function _debugQuery(string $query, array $binds = [])
    {
        if ($this->logger) {
            if (count($binds) !== 0) {
                $query = str_replace('?', '`%s`', $query);
                $query = vsprintf($query, $binds);
            }

            $b = PHP_EOL . '    ';
            $query = str_replace('VALUES', $b . 'VALUES', $query);
            $query = str_replace('WHEN', $b . 'WHEN', $query);
            $query = str_replace('WHERE', $b . 'WHERE', $query);
            //            $query = str_replace('VALUES', $b . 'VALUES', $query);
            $query = str_replace('AND', $b . 'AND', $query);

            $this->logger->debug($query);
        }
    }

    public function fetchAll(string $query, array $bind = [])
    {
        $result = [];
        $rows = $this->query($query, $bind);
        foreach ($rows as $row) {
            $result[] = $row;
        }

        return $result;
    }

    public function insert(string $table, array $entries)
    {
        if (count($entries) === 0) {
            throw new  \Exception('Entries are empty');
        }
        //Create query
        $platform = $this->_connection->getPlatform();
        /*
         * Format table
         */
        $table = $platform->quoteIdentifier($table);
        /*
         * Format fields
         */
        $fields = null;
        $quotedFields = [];
        /*
         * Format values
         */

        $values = [];
        foreach ($entries as $entry) {
            if (!is_array($entry)) {
                throw new \Exception('Entry should be array, ' . VarHelper::getType($entry) . ' given (' . json_encode($entry) . ')');
            }
            if ($fields === null) {
                $fields = array_keys($entry);
                $quotedFields = [];
                foreach ($fields as $field) {
                    $quotedFields[] = $platform->quoteIdentifier($field);
                }
            }
            $q = [];
            foreach ($fields as $field) {
                if (array_key_exists($field, $entry)) {
                    $value = $entry[$field];
                    if ($value === null) {
                        $q[] = 'NULL';
                    } else {
                        $q[] = $platform->quoteValue($value);
                    }
                } else {
                    throw new \Exception('Unable to build query, field `' . $field . '` not found in entry');
                }
            }
            $values[] = '(' . implode(',', $q) . ')';
        }
        $strValues = implode(',', $values);
        $addIgnoreFlag = false;
        if ($addIgnoreFlag) {
            $query = 'INSERT IGNORE INTO ' . $table . ' (' . implode(',', $quotedFields) . ') VALUES ' . $strValues . ';';
        } else {
            $query = 'INSERT INTO ' . $table . ' (' . implode(',', $quotedFields) . ') VALUES ' . $strValues . ';';
        }

        //''
        // '.$table.'  ('.$strFields.') VALUES '.$strValues.';';

        $this->_debugQuery($query);
        $statement = $this->_connection->createStatement($query);
        try {
            return $statement->execute();
        } catch (\Exception $ex) {
            if ($this->logger) {
                $this->logger->error('Unable to insert entries', [
                    'table'   => $table,
                    'entries' => $entries,
                    'ex'      => $ex,
                ]);
            }
            $this->_debugQuery($query);
            throw $ex;
        }
    }

    public function quoteIdentifiers(array $identifiers): array
    {
        foreach ($identifiers as &$identifier) {
            $identifier = $this->_connection->getPlatform()
                                            ->quoteIdentifier($identifier);
        }

        return $identifiers;
    }

    public function quoteValues(array $values): array
    {
        foreach ($values as &$value) {
            $value = $this->_connection->getPlatform()
                                       ->quoteValue($value);
        }

        return $values;
    }

    public function remove(MysqlHelperRemoveEntityCollection $removeEntries)
    {
        if (count($removeEntries) === 0) {
            if ($this->logger) {
                $this->logger->warning('No entities to remove');
            }

            return;
            throw new \Exception('No entities to remove');
        }

        $chunkSize = 10000;

        $arrEntries = [];
        foreach ($removeEntries as $entry) {
            $arrEntries[] = $entry;
        }

        $arrEntriesChunks = array_chunk($arrEntries, $chunkSize);
        $chunkIndex = 0;
        /** @var MysqlHelperRemoveEntity[] $entries */
        foreach ($arrEntriesChunks as $entries) {
            $fields = $removeEntries->getFields();
            $fields = $this->quoteIdentifiers($fields);

            $whereFields = '(' . \implode(',', $fields) . ')';

            $queryParts = [];
            foreach ($entries as $entry) {
                $fieldValues = $entry->getFieldValues();

                $fieldValues = $this->quoteValues($fieldValues);

                $queryParts[] = '(' . \implode(',', $fieldValues) . ')';
            }

            $query = 'DELETE FROM `' . $removeEntries->getTable() . '` WHERE ' . $whereFields . ' IN(' . implode(', ', $queryParts) . ');';

            $this->_debugQuery($query);
            $statement = $this->_connection->createStatement($query);
            $result = null;
            try {
                //TODO: do something with the result
                $result = $statement->execute();
            } catch (\Throwable $ex) {
                if ($this->logger) {
                    $this->logger->error('Unable to remove entries', [
                        'table'   => $removeEntries->getTable(),
                        'entries' => $removeEntries->getIterator()
                                                   ->getArrayCopy(),
                        'ex'      => $ex,
                    ]);
                }
                $this->_debugQuery($query);

                throw $ex;
            }
        }
    }

    public function update(MysqlHelperUpdateEntityCollection $updateEntries)
    {
        if (count($updateEntries) === 0) {
            if ($this->logger) {
                $this->logger->warning('No entities to update');
            }

            return;
            throw new \Exception('No entities to update');
        }

        //TODO: make this dependable on the amount of fields to update ($chunksize = $maxupdatesperquery/$fieldstoupdate)
        $chunkSize = 5000;

        //$quotedKeyField = $this->quoteIdentifier($keyField);
        /*
         * Validate collection
         */
        $arrEntries = [];
        foreach ($updateEntries as $entry) {
            $arrEntries[] = $entry;
        }
        $arrEntriesChunks = array_chunk($arrEntries, $chunkSize);
        $chunkIndex = 0;
        /** @var MysqlHelperUpdateEntity[] $entries */
        foreach ($arrEntriesChunks as $entries) {
            $dataFields = null;
            $keyFields = null;
            $delimiter_fieldvalues = [];
            foreach ($entries as $entry) {
                if ($dataFields === null) {
                    $fields = $entry->getDataFields();
                    $dataFields = [];
                    foreach ($fields as $field) {
                        $dataFields[$field] = $this->quoteIdentifier($field);
                    }
                    $keys = $entry->getKeyFields();
                    $keyFields = [];
                    foreach ($keys as $key) {
                        $keyFields[$key] = $this->quoteIdentifier($key);
                        $delimiter_fieldvalues[$key] = [];
                    }
                }
            }

            $query = 'UPDATE `' . $updateEntries->getTable() . '` SET ';
            $i = 0;
            foreach ($dataFields as $dataField => $quotedDataField) {
                $query .= ' ' . $quotedDataField . ' = CASE ';
                foreach ($entries as $entry) {
                    $value = $entry->getData($dataField);
                    if ($value !== MysqlHelperUpdateEntity::NONE) {
                        $quotedValue = $this->quoteValue($value);
                        $delimiters = [];
                        foreach ($keyFields as $keyField => $quotedKeyField) {
                            $keyValue = $entry->getKey($keyField);
                            $quotedKeyValue = $this->quoteValue($keyValue);
                            if (!in_array($quotedKeyValue, $delimiter_fieldvalues[$keyField])) {
                                $delimiter_fieldvalues[$keyField][] = $quotedKeyValue;
                            }
                            $delimiters[] = $quotedKeyField . ' = ' . $quotedKeyValue;
                        }
                        $query .= ' WHEN ' . implode(' AND ', $delimiters) . ' THEN ' . $quotedValue . ' ' . PHP_EOL;
                    } else {
                        throw new \Exception('Unable to build update query, field `' . $dataField . '` not found in entry');
                    }
                }
                $query .= 'ELSE ' . $quotedDataField . '  END ';
                $i++;
                if ($i < count($dataFields)) {
                    $query .= ',';
                }
            }
            //LIMIT QUERY else the whole table is matched (BETA)
            $delimiters = [];
            foreach ($keyFields as $keyField => $quotedKeyField) {
                $quotedKeyFieldValues = $delimiter_fieldvalues[$keyField];
                $delimiters[] = $quotedKeyField . ' IN (' . implode(',', $quotedKeyFieldValues) . ')';
            }
            $query .= ' WHERE ' . implode(' AND ', $delimiters) . ';';
            $this->_debugQuery($query);
            $statement = $this->_connection->createStatement($query);

            $result = null;
            try {
                //TODO: do something with the result
                $result = $statement->execute();
            } catch (\Throwable $ex) {
                if ($this->logger) {
                    $this->logger->error('Unable to updat entries', [
                        'table'   => $updateEntries->getTable(),
                        'entries' => $updateEntries->getIterator()
                                                   ->getArrayCopy(),
                        'ex'      => $ex,
                    ]);
                }
                $this->_debugQuery($query);

                throw $ex;
            }

            $chunkIndex++;
        }

        return true;
    }

    public function quoteIdentifier(string $identifier): string
    {
        return $this->_connection->getPlatform()
                                 ->quoteIdentifier($identifier);
    }

    public function quoteValue($value)
    {
        return $this->_connection->getPlatform()
                                 ->quoteValue($value);
    }

    public function setLogger(LoggerInterface $logger)
    {
        $this->logger = $logger;
    }
}
