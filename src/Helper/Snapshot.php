<?php

namespace Attlaz\Adapter\Base\Helper;

class Snapshot implements \JsonSerializable
{
    private $name;
    private $data;

    public function __construct(string $name, array $data)
    {
        $this->name = $name;
        $this->data = $data;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getTableNames(): array
    {
        return \array_keys($this->data);
    }

    public function getTableHash(string $tableName): string
    {
        $tableData = $this->getTableData($tableName);
        if (\is_null($tableData)) {
            return '';
        }

        return (string)count($tableData);
    }

    public function getTableData(string $tableName): ?array
    {
        if (\array_key_exists($tableName, $this->data)) {
            return $this->data[$tableName];
        }

        return null;
    }

    public function jsonSerialize(): array
    {
        return [
            'name' => $this->name,
            'data' => $this->data,
        ];
    }

}
