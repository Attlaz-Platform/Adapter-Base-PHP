<?php
declare(strict_types=1);

namespace Attlaz\Adapter\Base\Repository;

use Attlaz\Adapter\Base\RemoteService\IRemoteService;
use Echron\DataTypes\BasicObject;
use Psr\Log\LoggerAwareInterface;
use Psr\Log\LoggerInterface;
use Psr\SimpleCache\CacheInterface;

abstract class BaseRepository extends BasicObject implements LoggerAwareInterface
{
    protected $_remoteService;
    /**
     * Cache repository
     * @var CacheInterface
     */
    protected $_cacheRepository;

    /**
     * Reporter
     * @var LoggerInterface
     */
    protected $logger;

    public function __construct(IRemoteService $remoteService, CacheInterface $cache = null, LoggerInterface $logger = null)
    {
        $this->_remoteService = $remoteService;
        $this->_cacheRepository = $cache;
        $this->logger = $logger;

    }

    public final function getRemoteService(): IRemoteService
    {
        return $this->_remoteService;
    }

    public final function getCacheRepository(): CacheInterface
    {
        return $this->_cacheRepository;
    }

    public function setLogger(LoggerInterface $logger)
    {
        $this->logger = $logger;
    }

    public function setCache(CacheInterface $cache)
    {
        $this->_cacheRepository = $cache;
    }
}
