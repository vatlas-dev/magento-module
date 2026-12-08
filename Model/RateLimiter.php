<?php

declare(strict_types=1);

namespace Vatlas\VatLookup\Model;

use Magento\Framework\App\CacheInterface;
use Magento\Framework\Stdlib\DateTime\DateTime;

/**
 * Caps the checks visitors can trigger from the storefront, so nobody can spend the
 * shop's quota by scripting the "Check" button. Counts per hour, in the cache.
 *
 * The hour slides: the count of the previous hour weighs as much as the part of it still
 * inside the last 60 minutes, so a visitor cannot double the limit across the hour.
 * The cache has no atomic increment: checks sent at the very same time can each pass.
 */
class RateLimiter
{
    private const CACHE_PREFIX = 'vatlas_rate_';
    private const WINDOW_SECONDS = 3600;

    /**
     * Constructor.
     *
     * @param CacheInterface $cache
     * @param DateTime $dateTime
     */
    public function __construct(
        private readonly CacheInterface $cache,
        private readonly DateTime $dateTime
    ) {
    }

    /**
     * Counts one attempt against each of these limits, if none is reached yet.
     *
     * @param array<string,int> $limits attempts allowed per hour, by counter name
     * @return bool false, and nothing counted, when any counter is at its limit
     */
    public function hit(array $limits): bool
    {
        $now = $this->dateTime->gmtTimestamp();
        $window = intdiv($now, self::WINDOW_SECONDS);
        $previousWeight = 1 - ($now % self::WINDOW_SECONDS) / self::WINDOW_SECONDS;

        $counts = [];
        foreach ($limits as $counter => $limit) {
            $current = (int) $this->cache->load($this->key($counter, $window));
            $previous = (int) $this->cache->load($this->key($counter, $window - 1));
            if ($current + $previous * $previousWeight >= $limit) {
                return false;
            }
            $counts[$counter] = $current;
        }

        foreach ($counts as $counter => $current) {
            // Kept two windows: the next one still reads this one.
            $this->cache->save((string) ($current + 1), $this->key($counter, $window), [], 2 * self::WINDOW_SECONDS);
        }

        return true;
    }

    /**
     * Cache key of a counter in a window.
     *
     * @param string $counter
     * @param int $window
     * @return string
     */
    private function key(string $counter, int $window): string
    {
        return self::CACHE_PREFIX . sha1($counter . '|' . $window);
    }
}
