<?php
declare(strict_types=1);

namespace Attlaz\Adapter\Base\Helper;

use Attlaz\Adapter\Base\RemoteService\SqlRemoteService;
use Symfony\Component\Console\Helper\Table;
use Symfony\Component\Console\Output\ConsoleOutput;


class SqlChangeDetector
{

    public function __construct(private SqlRemoteService $sql)
    {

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

    private function shouldMonitor(string $tableName): bool
    {
        if (\str_starts_with($tableName, 'catalog_product_entity')) {
            return true;
        }
        if (\str_starts_with($tableName, 'cataloginventory')) {
            return true;
        }

        return false;
    }

    private function getRows(string $tableName): array
    {
        $escapedTableName = $this->sql->quoteIdentifier($tableName);

        // TODO: should we limit this?
        return $this->sql->fetchAll('SELECT * FROM ' . $escapedTableName);
    }

    private function storeSnapshot(Snapshot $snapshot): void
    {
        $data = \json_encode($snapshot);

        \file_put_contents($snapshot->getName() . '.json', $data);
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

                $differences = $this->compareTableData($snapshotA->getTableData($tableName), $snapshotB->getTableData($tableName));

                if (\count($differences) > 0) {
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
                        } elseif ($i === $max) {
                            $table->addRow([
                                '',
                                '... more',
                                '... more',
                            ]);
                        }
                        $i++;
                    }
                }
            }
        }
        $table->render();
    }

    private function readSnapshot(string $name): Snapshot
    {
        $rawData = \file_get_contents($name . '.json');
        if ($rawData === false || !\json_validate($rawData)) {
            throw new \RuntimeException('Unable to read a valid JSON snapshot from ' . $name . '.json');
        }
        $rawSnapshot = \json_decode($rawData, true);

        if (isset($rawSnapshot['data'])) {
            $data = $rawSnapshot['data'];
        } else {
            $data = $rawSnapshot;
        }

        return new Snapshot($name, $data);
    }

    private function compareTableData(array $tableDataA, array $tableDataB): array
    {
        $rows = \max(\count($tableDataA), \count($tableDataB));

        $differences = [];
        for ($i = 0; $i < $rows; $i++) {
            $rowTableA = $tableDataA[$i] ?? null;
            $rowTableB = $tableDataB[$i] ?? null;

            if ($rowTableA !== $rowTableB) {
                $differences[] = [
                    $rowTableA,
                    $rowTableB,
                ];
            }
        }

        return $differences;
    }

}