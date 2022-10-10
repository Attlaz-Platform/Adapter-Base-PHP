<?php
declare(strict_types=1);

namespace Attlaz\Adapter\Base\Repository;

use Attlaz\Adapter\Base\RemoteService\RemoteService;
use Echron\DataTypes\BasicObject;
use Psr\Log\LoggerAwareInterface;
use Psr\Log\LoggerAwareTrait;
use Psr\Log\LoggerInterface;
use Psr\SimpleCache\CacheInterface;

abstract class BaseRepository extends BasicObject implements LoggerAwareInterface
{
    use LoggerAwareTrait;

    protected $_remoteService;
    /**
     * Cache repository
     * @var CacheInterface
     */
    protected $_cacheRepository;

    public function __construct(RemoteService $remoteService, CacheInterface $cache = null, LoggerInterface $logger = null)
    {
        $this->_remoteService = $remoteService;
        $this->_cacheRepository = $cache;
        $this->logger = $logger;
    }

    final public function getRemoteService(): RemoteService
    {
        return $this->_remoteService;
    }

    final public function getCacheRepository(): CacheInterface
    {
        return $this->_cacheRepository;
    }


    public function setCache(CacheInterface $cache): void
    {
        $this->_cacheRepository = $cache;
    }
}
