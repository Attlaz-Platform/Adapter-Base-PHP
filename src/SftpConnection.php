<?php
declare(strict_types=1);

namespace Attlaz\Adapter\Base;

use Attlaz\Adapter\Base\Model\Connection\AdapterConnectionInstance;
use Attlaz\Adapter\Base\RemoteService\SSH2RemoteService;
use Echron\IO\Client\SFTP;

class SftpConnection extends SSH2RemoteService implements AdapterConnectionInstance
{
    public function __construct(
        private readonly string $id,
        private readonly string $name,
        string                  $host,
        int                     $port = 22,
        int                     $timeout = 10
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

    public function getIO(): SFTP
    {
        $this->connect();
        $sftp = new SFTP('');
        $sftp->setClient($this->getSFTPClient());
        return $sftp;
    }
}
