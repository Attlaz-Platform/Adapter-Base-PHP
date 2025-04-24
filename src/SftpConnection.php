<?php
declare(strict_types=1);

namespace Attlaz\Adapter\Base;

use Attlaz\Adapter\Base\Model\Connection\AdapterConnectionInstance;
use Attlaz\Adapter\Base\Model\Connection\Capability\Capability;
use Attlaz\Adapter\Base\Model\Connection\ConnectionStatusInfo;
use Attlaz\Adapter\Base\RemoteService\SSH2RemoteService;

class SftpConnection extends SSH2RemoteService implements AdapterConnectionInstance
{
    public const PORT_DEFAULT = 22;
    public const TIMEOUT_DEFAULT = 10;

    public function __construct(
        private readonly string $id,
        private readonly string $name,
        string                  $host,
        int                     $port = self::PORT_DEFAULT,
        int                     $timeout = self::TIMEOUT_DEFAULT
    )
    {
        parent::__construct($host, $port, $timeout);
    }

    public function getId(): string
    {
        return $this->id;
    }

    public function getName(): string
    {
        return $this->name;
    }

//    public function getIO(): SFTP
//    {
//        $this->connect();
//        $sftp = new SFTP('');
//        $sftp->setClient($this->getSFTPClient());
//        return $sftp;
//    }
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
        $workingDirectory = $this->getSFTPClient()->pwd();
        $result->info[] = ['key' => 'path', 'label' => 'Current path (PWD)', 'value' => $workingDirectory];

        $result->connected = true;
        $result->capabilities = $this->getCapabilities();
        $result->version = '1.14.1';
        return $result;
    }
}
