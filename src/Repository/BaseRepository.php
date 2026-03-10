<?php
declare(strict_types=1);

namespace Attlaz\Adapter\Base\Repository;

use Attlaz\Adapter\Base\RemoteService\RemoteService;
use Psr\Log\LoggerAwareInterface;
use Psr\Log\LoggerAwareTrait;
use Psr\Log\LoggerInterface;
use Psr\SimpleCache\CacheInterface;

abstract class BaseRepository implements LoggerAwareInterface
{
    use LoggerAwareTrait;


    public function __construct(
        protected RemoteService|null  $_remoteService,
        protected CacheInterface|null $_cacheRepository = null,
        LoggerInterface|null          $logger = null
    )
    {
        $this->logger = $logger;
    }

    final public function getRemoteService(): RemoteService|null
    {
        return $this->_remoteService;
    }

    final public function getCacheRepository(): CacheInterface|null
    {
        return $this->_cacheRepository;
    }


    public function setCache(CacheInterface|null $cache): void
    {
        $this->_cacheRepository = $cache;
    }
}
