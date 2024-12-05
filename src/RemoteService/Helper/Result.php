<?php
declare(strict_types=1);

namespace Attlaz\Adapter\Base\RemoteService\Helper;

class Result implements \IteratorAggregate, \Countable
{

    public string|int|null $lastGeneratedValue = null;

    public function __construct(public readonly int $affectedRows, public readonly array $data = [])
    {

    }

    public function count(): int
    {
        return count($this->data);
    }

    public function getAffectedRows(): int
    {
        return $this->affectedRows;
    }

    /**
     * @return [][]
     */
    public function getIterator(): \ArrayIterator
    {
        return new \ArrayIterator($this->data);
    }
}
