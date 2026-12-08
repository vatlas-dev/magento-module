<?php

declare(strict_types=1);

namespace Vatlas\VatLookup\Test\Unit\Model;

use Magento\Framework\App\CacheInterface;
use Magento\Framework\Stdlib\DateTime\DateTime;
use PHPUnit\Framework\TestCase;
use Vatlas\VatLookup\Model\RateLimiter;

class RateLimiterTest extends TestCase
{
    /**
     * @var array<string,string>
     */
    private array $stored = [];

    /**
     * @var int
     */
    private int $now = 1765188000; // The start of an hour.

    /**
     * Allows up to the limit per counter.
     *
     * @return void
     */
    public function testAllowsUpToTheLimitPerCounter(): void
    {
        $limiter = $this->limiter();

        self::assertTrue($limiter->hit(['session:a' => 2]));
        self::assertTrue($limiter->hit(['session:a' => 2]));
        self::assertFalse($limiter->hit(['session:a' => 2]));
        self::assertTrue($limiter->hit(['session:b' => 2]));
    }

    /**
     * A counter at its limit blocks the attempt, and the other counters do not count it.
     *
     * @return void
     */
    public function testAnyCounterAtItsLimitBlocksAndNothingIsCounted(): void
    {
        $limiter = $this->limiter();
        self::assertTrue($limiter->hit(['ip:203.0.113.7' => 1]));

        self::assertFalse($limiter->hit(['session:a' => 5, 'ip:203.0.113.7' => 1]));
        self::assertTrue($limiter->hit(['session:a' => 1]));
    }

    /**
     * The previous hour still counts, less and less as it slides out.
     *
     * @return void
     */
    public function testThePreviousHourSlidesOut(): void
    {
        $limiter = $this->limiter();
        for ($i = 0; $i < 4; $i++) {
            self::assertTrue($limiter->hit(['session:a' => 4]));
        }

        // A quarter past the next hour, the four attempts still weigh three: one more fits.
        $this->now += 3600 + 900;
        self::assertTrue($limiter->hit(['session:a' => 4]));
        self::assertFalse($limiter->hit(['session:a' => 4]));

        // Half an hour later they weigh one: two more fit.
        $this->now += 1800;
        self::assertTrue($limiter->hit(['session:a' => 4]));
        self::assertTrue($limiter->hit(['session:a' => 4]));
        self::assertFalse($limiter->hit(['session:a' => 4]));
    }

    /**
     * A limiter on an in-memory cache and a clock set by the test.
     *
     * @return RateLimiter
     */
    private function limiter(): RateLimiter
    {
        $cache = $this->createStub(CacheInterface::class);
        $cache->method('load')->willReturnCallback(fn (string $key) => $this->stored[$key] ?? false);
        $cache->method('save')->willReturnCallback(function (string $data, string $key): bool {
            $this->stored[$key] = $data;

            return true;
        });
        $dateTime = $this->createStub(DateTime::class);
        $dateTime->method('gmtTimestamp')->willReturnCallback(fn (): int => $this->now);

        return new RateLimiter($cache, $dateTime);
    }
}
