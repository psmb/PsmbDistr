<?php
namespace Sfi\Site\Cache;

use Sandstorm\OptimizedRedisCacheBackend\OptimizedRedisCacheBackend;

/**
 * Prevents permanent orphan `tags:<entryIdentifier>` sets in Redis when entries expire by TTL.
 */
class ExpiringRedisCacheBackend extends OptimizedRedisCacheBackend
{
    /**
     * {@inheritdoc}
     */
    public function set($entryIdentifier, $data, array $tags = [], $lifetime = null)
    {
        parent::set($entryIdentifier, $data, $tags, $lifetime);

        $effectiveLifetime = $lifetime === null ? $this->defaultLifetime : (int)$lifetime;
        if ($effectiveLifetime > 0 && !empty($tags)) {
            $this->redis->expire($this->cacheIdentifier . ':tags:' . $entryIdentifier, $effectiveLifetime);
        }
    }
}
