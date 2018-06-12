<?php
declare(strict_types=1);

namespace Attlaz\Adapter\Base\RemoteService\Helper;

use Echron\DataTypes\BasicObject;

class MysqlHelperUpdateEntity extends BasicObject
{
    const NONE = 'none';
    private $keys, $data;

    public function setKey(string $field, $value)
    {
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

    public function setData(string $field, $value)
    {
        $this->data[$field] = $value;
    }

    public function getData(string $field)
    {
        if (isset($this->data[$field])) {
            return $this->data[$field];
        }

        return self::NONE;
    }

    public function getDataFields(): array
    {
        return array_keys($this->data);
    }
}
