<?php
declare(strict_types=1);

namespace Attlaz\Adapter\Base\RemoteService\Helper;

use Attlaz\Adapter\Base\Model\Sql\InsertResult;
use Attlaz\Adapter\Base\Model\Sql\RemoveResult;
use Attlaz\Adapter\Base\Model\Sql\UpdateResult;
use Attlaz\Adapter\Base\RemoteService\Helper\Remove\MysqlHelperRemoveEntity;
use Attlaz\Adapter\Base\RemoteService\Helper\Remove\MysqlHelperRemoveEntityCollection;
use Attlaz\AttlazMonolog\Model\Exception\ContextualException;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Result;
use Echron\Tools\VarHelper;
use Psr\Log\LoggerAwareInterface;
use Psr\Log\LoggerInterface;

class SqlRemoteServiceHelper implements LoggerAwareInterface
{
    private LoggerInterface|null $logger = null;


    private bool $_debugQueries = false;


    public function __construct(
        private readonly Connection $connection
    )
    {
    }

    public function fetchOne(string $query, array $bind = []): mixed
    {
        return $this->query($query, $bind)->fetchOne();
    }


    public function query(string $query, array $bind = []): Result
    {

        $statement = $this->connection->prepare($query);
        $result = null;

        $this->_debugQuery($query, $bind);
        try {

            // TODO: we should introduce named parameters
            $i = 1;
            foreach ($bind as $b) {
                $statement->bindValue($i, $b);
                $i++;
            }

            $result = $statement->executeQuery();
        } catch (\Throwable $ex) {
            if ($this->logger !== null) {
                $this->logger->error('Unable to execute query', ['ex' => $ex]);
            }

            $this->_debugQuery($query);
            // output($query);
            throw $ex;
        }

        return $result;
    }

    public function fetchAll(string $query, array $bind = []): array
    {
        $result = [];
        $rows = $this->query($query, $bind);
        return $rows->fetchAllAssociative();
//        foreach ($rows as $row) {
//            $result[] = $row;
//        }
//
//        return $result;
    }

    public function insert(string $table, array $entries, bool $addIgnoreFlag = false): InsertResult
    {
        if (count($entries) === 0) {
            throw new  \Exception('Entries are empty');
        }

        /*
         * Format table
         */
        $table = $this->quoteIdentifier($table);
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
                    $quotedFields[] = $this->quoteIdentifier($field);
                }
            }
            $q = [];
            foreach ($fields as $field) {
                if (array_key_exists($field, $entry)) {
                    $value = $entry[$field];
                    // TODO: use prepared statement instead
                    $q[] = $this->quoteValue($value);


                } else {
                    throw new ContextualException('Unable to build query, field `' . $field . '` not found in entry', ['entry' => $entry]);
                }
            }
            $values[] = '(' . implode(',', $q) . ')';
        }
        $strValues = implode(',', $values);

        if ($addIgnoreFlag) {
            $query = 'INSERT IGNORE INTO ' . $table . ' (' . implode(',', $quotedFields) . ') VALUES ' . $strValues . ';';
        } else {
            $query = 'INSERT INTO ' . $table . ' (' . implode(',', $quotedFields) . ') VALUES ' . $strValues . ';';
        }

        //''
        // '.$table.'  ('.$strFields.') VALUES '.$strValues.';';

        $this->_debugQuery($query);

        try {
            $affected = $this->connection->executeStatement($query);
            $res = new InsertResult();
            $res->affectedRows = (int)$affected;
            $res->lastInsertedId = $this->connection->lastInsertId();

            return $res;
        } catch (\Exception $ex) {
            if (str_starts_with($ex->getMessage(), 'Duplicate entry')) {
                // TODO: insert entries individually (what if some where already inserted?)
            }
            if ($this->logger) {
                $this->logger->error('Unable to insert entries', [
                    'table' => $table,
                    'entries' => $entries,
                    'ex' => $ex,
                ]);
            }
            $this->_debugQuery($query);
            throw $ex;
        }
    }

    public function quoteIdentifier(string $identifier): string
    {
        return $this->connection->quoteIdentifier($identifier);
    }

    public function quoteValue(string|null|bool|int|float $value): string
    {
        if ($value === null) {
            return 'NULL';
        }
        if (\is_bool($value)) {
            if ($value) {
                return '1';
            } else {
                return '0';
            }
        }
        if (is_numeric($value)) {
            // TODO: won't this be bad for rounding?
            return (string)$value;
        }
        return AbstractPlatform::quoteStringLiteral($value);
        // return $this->connection->quote($value);

    }

    public function remove(MysqlHelperRemoveEntityCollection $removeEntries): RemoveResult
    {
        if (count($removeEntries) === 0) {
            if ($this->logger) {
                $this->logger->warning('No entities to remove');
            }
            return new RemoveResult(0);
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

            $result = null;
            try {
                //TODO: do something with the result
                $result = $this->connection->executeStatement($query);
            } catch (\Throwable $ex) {
                if ($this->logger) {
                    $this->logger->error('Unable to remove entries', [
                        'entries' => $removeEntries->jsonSerialize(),
                        'query' => $query,
                        'ex' => $ex,
                    ]);
                }
                $this->_debugQuery($query);

                throw $ex;
            }
        }
        // TODO: can we get the removed count from the result?
        return new RemoveResult(1);
    }

    public function quoteIdentifiers(array $identifiers): array
    {
        foreach ($identifiers as &$identifier) {
            $identifier = $this->connection->quoteIdentifier($identifier);
        }

        return $identifiers;
    }

    public function quoteValues(array $values): array
    {
        return array_map(function ($x) {
            return $this->connection->quote($x);
        }, $values);
//        foreach ($values as &$value) {
//            $value = $this->quoteValue($value);
//        }
//
//        return $values;
    }

    public function update(MysqlHelperUpdateEntityCollection $updateEntries): UpdateResult
    {
        if (count($updateEntries) === 0) {
            if ($this->logger) {
                $this->logger->warning('No entities to update');
            }
            return new UpdateResult();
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

            $result = null;
            try {
                //TODO: do something with the result
                $result = $this->connection->executeStatement($query);
            } catch (\Throwable $ex) {
                if ($this->logger !== null) {
                    $this->logger->error('Unable to update entries', [
                        'entries' => $updateEntries->jsonSerialize(),
                        'query' => $query,
                        'ex' => $ex,
                    ]);
                }
                $this->_debugQuery($query);

                throw $ex;
            }

            $chunkIndex++;
        }

        return new UpdateResult();
    }

    public function enableDebugQueries(): void
    {
        $this->_debugQueries = true;
    }

    public function disableDebugQueries(): void
    {
        $this->_debugQueries = false;
    }

    public function setLogger(LoggerInterface $logger): void
    {
        $this->logger = $logger;
    }

    private function _debugQuery(string $query, array $binds = []): void
    {
        if ($this->_debugQueries && $this->logger !== null) {
            if (count($binds) !== 0) {
                $query = str_replace('?', '`%s`', $query);
                $query = vsprintf($query, $binds);
            }

            $b = PHP_EOL . '    ';
            //            $query = str_replace('VALUES', $b . 'VALUES', $query);
            $query = str_replace(['VALUES', 'WHEN', 'WHERE', 'AND'], [$b . 'VALUES', $b . 'WHEN', $b . 'WHERE', $b . 'AND'], $query);

            $this->logger->debug($query);
        }
    }
}
