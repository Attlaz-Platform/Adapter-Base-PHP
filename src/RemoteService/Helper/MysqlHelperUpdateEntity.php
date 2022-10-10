<?php
declare(strict_types=1);

namespace Attlaz\Adapter\Base\RemoteService\Helper;

use Echron\DataTypes\BasicObject;
use Echron\Tools\VarHelper;

class MysqlHelperUpdateEntity extends BasicObject
{
    public const NONE = 'none';
    private array $keys = [];
    private array $data = [];

    /**
     * @param string $field
     * @param string|int|float $value
     * @return void
     * @throws \Exception
     */
    public function setKey(string $field, $value): void
    {
        if (!\is_string($value) && !\is_int($value) && !\is_float($value)) {
            throw new \Exception('Unable to set key: must be string or int|float, ' . VarHelper::getType($value) . ' given');
        }
        $this->keys[$field] = $value;
    }

    public function getKey(string $field)
    {
        if (isset($this->keys[$field])) {
            return $this->keys[$field];
        }

        return self::NONE;
    }

    public function getKeyFields(): array
    {
        return array_keys($this->keys);
    }

    public function setData(string $field, $value): void
    {
        if (\is_object($value)) {
            throw new \Exception('Unable to set data: cannot be object, ' . VarHelper::getType($value) . ' given');
        }
        $this->data[$field] = $value;
    }

    public function getData(string $field)
    {
        if (\array_key_exists($field, $this->data)) {
            return $this->data[$field];
        }

        return self::NONE;
    }

    public function getDataFields(): array
    {
        return array_keys($this->data);
    }
}
