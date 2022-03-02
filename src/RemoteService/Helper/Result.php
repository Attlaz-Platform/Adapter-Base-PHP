<?php
declare(strict_types=1);

namespace Attlaz\Adapter\Base\RemoteService\Helper;

class Result implements \IteratorAggregate, \Countable
{
    public int $affectedRows = 0;
    public array $data = [];

    public function __construct(int $affectedRows, array $data)
    {
        $this->affectedRows = $affectedRows;
        $this->data = $data;
    }

    public function count(): int
    {
        return count($this->data);
    }

    /**
     * @return [][]
     */
    public function getIterator(): \ArrayIterator
    {
        return new \ArrayIterator($this->data);
    }
}
