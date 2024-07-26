<?php
declare(strict_types=1);

namespace Attlaz\Adapter\Base;

use Attlaz\Adapter\Base\Model\Connection\AdapterConnectionInstance;
use Attlaz\Adapter\Base\RemoteService\SqlRemoteService;

class SqlConnection extends SqlRemoteService implements AdapterConnectionInstance
{
    public const PORT_DEFAULT = 3306;

    public function __construct(
        private readonly string $id,
        private readonly string $name,
        string                  $database,
        string                  $username,
        string                  $password,
        string                  $host = 'localhost',
        int                     $port = self::PORT_DEFAULT
    )
    {
        parent::__construct($database, $username, $password, $host, $port);
    }

    public function getId(): string
    {
        return $this->id;
    }

    public function getName(): string
    {
        return $this->name;
    }
}
