<?php

declare(strict_types=1);

namespace Vatlas\VatLookup\Test\Unit\Model;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\State;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Phrase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Vatlas\VatLookup\Model\Config;

class ConfigTest extends TestCase
{
    /**
     * Store a getter reads without a store ID, by area. Null is the current store.
     *
     * @return array<string,array{string|null,int|null}>
     */
    public static function areas(): array
    {
        return [
            'storefront' => ['frontend', null],
            'REST API' => ['webapi_rest', null],
            'GraphQL' => ['graphql', null],
            'admin' => ['adminhtml', 0],
            'cron' => ['crontab', 0],
            'command line' => [null, 0],
        ];
    }

    /**
     * Without a store ID, the admin, cron and command line read the default scope.
     *
     * @param string|null $area
     * @param int|null $expected
     * @return void
     */
    #[DataProvider('areas')]
    public function testWithoutAStoreTheAreaDecides(?string $area, ?int $expected): void
    {
        self::assertSame([$expected, $expected], $this->scopesRead($area, null));
    }

    /**
     * A store ID given is always used.
     *
     * @return void
     */
    public function testAGivenStoreIsUsed(): void
    {
        self::assertSame([3, 3], $this->scopesRead('adminhtml', 3));
    }

    /**
     * Timeout saved for a configuration scope.
     *
     * @return void
     */
    public function testScopedTimeout(): void
    {
        $scopeConfig = $this->createMock(ScopeConfigInterface::class);
        $scopeConfig->expects(self::once())->method('getValue')
            ->with(Config::XML_TIMEOUT, 'websites', 2)
            ->willReturn('9');

        $config = new Config($scopeConfig, $this->createStub(State::class));

        self::assertSame(9, $config->getScopedTimeout('websites', 2));
    }

    /**
     * Scope IDs the API URL and the "enabled" flag are read with.
     *
     * @param string|null $area null for no area
     * @param int|null $storeId
     * @return array{int|null,int|null}
     */
    private function scopesRead(?string $area, ?int $storeId): array
    {
        $state = $this->createStub(State::class);
        if ($area === null) {
            $state->method('getAreaCode')->willThrowException(new LocalizedException(new Phrase('no area')));
        } else {
            $state->method('getAreaCode')->willReturn($area);
        }

        $read = [];
        $scopeConfig = $this->createStub(ScopeConfigInterface::class);
        $scopeConfig->method('getValue')->willReturnCallback(
            static function (string $path, string $type, $scopeId) use (&$read): string {
                $read[] = $scopeId;

                return 'https://api.vatlas.dev';
            }
        );
        $scopeConfig->method('isSetFlag')->willReturnCallback(
            static function (string $path, string $type, $scopeId) use (&$read): bool {
                $read[] = $scopeId;

                return true;
            }
        );

        $config = new Config($scopeConfig, $state);
        $config->getApiUrl($storeId);
        $config->isEnabled($storeId);

        return $read;
    }
}
