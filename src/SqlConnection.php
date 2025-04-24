<?php
declare(strict_types=1);

namespace Attlaz\Adapter\Base;

use Attlaz\Adapter\Base\Model\Connection\AdapterConnectionInstance;
use Attlaz\Adapter\Base\Model\Connection\Capability\Capability;
use Attlaz\Adapter\Base\Model\Connection\ConnectionStatusInfo;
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

    public function hasCapability(Capability $capability): bool
    {
        foreach ($this->getCapabilities() as $cap) {
            if ($cap->equals($capability)) {
                return true;
            }
        }
        return false;
    }

    public function getCapabilities(): array
    {
        return [];
    }

    public function getInfo(): ConnectionStatusInfo
    {
        $result = new ConnectionStatusInfo();
        $details = $this->fetchAll('SHOW VARIABLES WHERE Variable_name = "version" OR Variable_name = "version_comment";');


        foreach ($details as $detail) {
            // $this->logger->info('SQL variable ' . $detail['Variable_name'], ['Value' => $detail['Value']]);
            if ($detail['Variable_name'] === 'version') {
                $result->info[] = ['key' => 'sql_version', 'label' => 'SQL Version', 'value' => $detail['Value']];
            } else if ($detail['Variable_name'] === 'version_comment') {
                $result->info[] = ['key' => 'sql_version_comment', 'label' => 'SQL Version (details)', 'value' => $detail['Value']];
            } else {
//    $result->info[] = ['key' => 'sql_version', 'label' => 'SQL Version', 'value' => $connection->fetchOne('SELECT version() as version;')['version'] . ''];
            }
        }

        $result->connected = true;
        $result->capabilities = $this->getCapabilities();
        $result->version = '1.14.1';
        return $result;
    }
}
