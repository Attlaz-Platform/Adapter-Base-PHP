<?php
declare(strict_types=1);

namespace Attlaz\Adapter\Base\RemoteService\Helper;

class Result implements \Iterator, \Countable
{
    public $affectedRows = 0, $data = [];

    public function __construct($affectedRows, $data)
    {
        $this->affectedRows = $affectedRows;
        $this->data = $data;
    }

    public function count()
    {
        return count($this->data);
    }

    /**
     * (PHP 5 &gt;= 5.0.0)<br/>
     * Return the current element
     * @link http://php.net/manual/en/iterator.current.php
     * @return mixed Can return any type.
     */
    public function current()
    {
        return current($this->data);
    }

    public function next()
    {
        return next($this->data);
    }

    public function key()
    {
        return key($this->data);
    }

    public function valid()
    {
        return key($this->data) !== null;
    }

    public function rewind()
    {
        return reset($this->data);
    }
}
