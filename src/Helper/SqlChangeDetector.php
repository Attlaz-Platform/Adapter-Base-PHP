<?php
declare(strict_types=1);

namespace Attlaz\Adapter\Base\Helper;

use Attlaz\Adapter\Base\RemoteService\SqlRemoteService;
use Echron\Tools\StringHelper;
use Symfony\Component\Console\Helper\Table;
use Symfony\Component\Console\Output\ConsoleOutput;

class SqlChangeDetector
{
    private $sql;

    public function __construct(SqlRemoteService $sql)
    {
        $this->sql = $sql;
    }

    public function createSnapshot(string $name): void
    {
        $snapshotData = [];
        $tables = $this->getTables();
        foreach ($tables as $table) {
            if ($this->shouldMonitor($table)) {
                $rows = $this->getRows($table);

                $snapshotData[$table] = $rows;
            }
        }
        $snapshot = new Snapshot($name, $snapshotData);
        $this->storeSnapshot($snapshot);
    }

    private function storeSnapshot(Snapshot $snapshot): void
    {
        $data = \json_encode($snapshot);

        \file_put_contents($snapshot->getName() . 'json', $data);
    }

    private function readSnapshot(string $name): Snapshot
    {
        $rawData = \file_get_contents($name . 'json');
        $rawSnapshot = \json_decode($rawData, true);

        if (isset($rawSnapshot['data'])) {
            $data = $rawSnapshot['data'];
        } else {
            $data = $rawSnapshot;
        }

        return new Snapshot($name, $data);
    }

    private function shouldMonitor(string $tableName): bool
    {
        return true;
        if (StringHelper::startsWith($tableName, 'catalog_product_entity')) {
            return true;
        }
        if (StringHelper::startsWith($tableName, 'cataloginventory')) {
            return true;
        }

        return false;
    }

    private function getTables(): array
    {
        $rawTables = $this->sql->fetchAll('show tables;');
        $result = [];
        foreach ($rawTables as $rawTable) {
            $rawTable = \array_values($rawTable);
            $result[] = $rawTable[0];
        }

        return $result;
    }

    private function getRows(string $tableName): array
    {
        $escapedTableName = $this->sql->quoteIdentifier($tableName);

        // TODO: shoudl we limit this?
        $result = $this->sql->fetchAll('SELECT * FROM ' . $escapedTableName);

        return $result->data;
    }

    public function compareSnapshots(string $snapshotAName, string $snapshotBName, array $ignoreTables = []): void
    {
        $snapshotA = $this->readSnapshot($snapshotAName);
        $snapshotB = $this->readSnapshot($snapshotBName);

        $tableNames = \array_unique(\array_merge($snapshotA->getTableNames(), $snapshotB->getTableNames()));

        /**
         * Compare tables
         */
        $output = new ConsoleOutput();
        $table = new Table($output);
        $table->setHeaders([
            'Table',
            $snapshotAName,
            $snapshotBName,
        ]);
        foreach ($tableNames as $tableName) {
            if (!\in_array($tableName, $ignoreTables)) {
                $snapshotATableHash = $snapshotA->getTableHash($tableName);
                $snapshotBTableHash = $snapshotB->getTableHash($tableName);

                //if ($snapshotATableHash !== $snapshotBTableHash) {
                $differences = $this->compareTableData($snapshotA->getTableData($tableName), $snapshotB->getTableData($tableName));

                if (count($differences) > 0) {
                    $table->addRow([
                        $tableName,
                        $snapshotATableHash,
                        $snapshotBTableHash,
                    ]);
                    $i = 0;
                    $max = 10;
                    foreach ($differences as $difference) {
                        if ($i < $max) {
                            $table->addRow([
                                '',
                                \json_encode($difference[0], \JSON_PRETTY_PRINT),
                                \json_encode($difference[1], \JSON_PRETTY_PRINT),
                            ]);
                        } else {
                            if ($i === $max) {
                                $table->addRow([
                                    '',
                                    '... more',
                                    '... more',
                                ]);
                            }
                        }
                        $i++;
                    }
                    //  }
                }
            }
        }
        $table->render();
    }

    private function compareTableData(array $tableDataA, array $tableDataB): array
    {
        $rows = \max(count($tableDataA), count($tableDataB));

        $differences = [];
        for ($i = 0; $i <= $rows; $i++) {
            $rowTableA = null;
            if (isset($tableDataA[$i])) {
                $rowTableA = $tableDataA[$i];
            }
            $rowTableB = null;
            if (isset($tableDataB[$i])) {
                $rowTableB = $tableDataB[$i];
            }
            if ((\is_null($rowTableA) && !\is_null($rowTableB)) || !\is_null($rowTableA) && \is_null($rowTableB)) {
                $differences[] = [
                    $rowTableA,
                    $rowTableB,
                ];
            } elseif (\json_encode($rowTableA) !== \json_encode($rowTableB)) {
                $differences[] = [
                    $rowTableA,
                    $rowTableB,
                ];
            }
        }

        return $differences;
    }

}
