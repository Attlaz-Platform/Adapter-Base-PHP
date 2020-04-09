<?php
declare(strict_types=1);

namespace Attlaz\Adapter\Base\RemoteService;

use Echron\DataTypes\BasicObject;
use Echron\IO\Client\Base;
use Echron\IO\Data\FileStatCollection;
use Psr\Log\LoggerInterface;

abstract class IORemoteService extends BasicObject implements RemoteService
{

    protected $connected = false;
    /** @var  Base */
    protected $client;
    /** @var  LoggerInterface */
    protected $logger;

    public function __construct(Base $client)
    {
        $this->client = $client;
        $this->connected = false;
    }

    public function isConnected(): bool
    {
        return $this->connected;
    }

    public function pullFile(string $remotePath, string $localPath): string
    {
        if ($this->logger) {
            $this->logger->debug('Pull file: "' . $remotePath . '" > "' . $localPath . '"');
        }

        $this->connect();

        //TODO: make lazy
        $this->client->pull($remotePath, $localPath);

        return $localPath;
    }

    public function connect(): bool
    {

        if (!$this->connected) {
            //TODO: needed to connect client?
        }

        return $this->connected;
    }

    public function pushFile(string $localPath, string $remotePath = null, bool $lazy = true): int
    {
        if ($this->logger) {
            $this->logger->debug('Push file: "' . $localPath . '" > "' . $remotePath . '" (lazy: ' . $lazy . ')');
        }

        $this->connect();

        $bytes = 0;

        if ($lazy) {

            $uploaded = $this->client->pushLazy($localPath, $remotePath);
        } else {
            $uploaded = $this->client->push($localPath, $remotePath);
        }

        if ($uploaded) {
            $bytes = 1;
        }

        return $bytes;
    }

    public function exist(string $remotePath): bool
    {
        $this->connect();

        if ($remotePath !== '') {
            return $this->client->remoteFileExists($remotePath);
        } else {
            throw new \Exception('RemotePath should not be empty');
        }
    }

    public function list(string $remotePath, bool $recursive = false): FileStatCollection
    {
        return $this->client->list($remotePath, $recursive);
    }
    public function deleteFile(string $remotePath): bool
    {
        return $this->client->deleteFile($remotePath);
    }

    public function setLogger(LoggerInterface $logger)
    {
        $this->logger = $logger;
    }
}
