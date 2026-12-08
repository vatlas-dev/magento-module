<?php

declare(strict_types=1);

namespace Vatlas\VatLookup\Test\Unit\Model;

use Magento\Framework\Serialize\Serializer\Json;
use Magento\Framework\Stdlib\DateTime\DateTime;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use RuntimeException;
use Vatlas\VatLookup\Api\Data\CompanyInterface;
use Vatlas\VatLookup\Api\Data\CompanyInterfaceFactory;
use Vatlas\VatLookup\Exception\InvalidVatNumberException;
use Vatlas\VatLookup\Exception\NotRegisteredException;
use Vatlas\VatLookup\Exception\SourceUnavailableException;
use Vatlas\VatLookup\Model\Cache\Type as CacheType;
use Vatlas\VatLookup\Model\Client\ApiClient;
use Vatlas\VatLookup\Model\Client\Response;
use Vatlas\VatLookup\Model\Company;
use Vatlas\VatLookup\Model\Config;
use Vatlas\VatLookup\Model\LookupService;
use Vatlas\VatLookup\Model\VatNumber;
use Vatlas\VatLookup\Model\VatNumberRegistry;

// Mocks double as stubs here; expectations are set only where a call count matters.
#[AllowMockObjectsWithoutExpectations]
class LookupServiceTest extends TestCase
{
    /**
     * @var ApiClient|MockObject
     */
    private MockObject $client;

    /**
     * @var CacheType|MockObject
     */
    private MockObject $cache;

    /**
     * @var VatNumberRegistry|MockObject
     */
    private MockObject $registry;

    /**
     * @var LookupService
     */
    private LookupService $service;

    /**
     * @var array<string,string>
     */
    private array $stored = [];

    /**
     * @inheritdoc
     */
    protected function setUp(): void
    {
        $this->client = $this->createMock(ApiClient::class);

        $this->cache = $this->createMock(CacheType::class);
        $this->cache->method('load')->willReturnCallback(fn (string $key) => $this->stored[$key] ?? false);
        $this->cache->method('save')->willReturnCallback(function (string $data, string $key): bool {
            $this->stored[$key] = $data;

            return true;
        });

        $this->registry = $this->createMock(VatNumberRegistry::class);

        $this->service = $this->service(true);
    }

    /**
     * The service, adding new numbers to the registry or not.
     *
     * @param bool $trackNewNumbers
     * @param array<int,string> $storeUrls API URL of some store views; the others use the default one
     * @return LookupService
     */
    private function service(bool $trackNewNumbers, array $storeUrls = []): LookupService
    {
        $config = $this->createMock(Config::class);
        $config->method('getApiUrl')->willReturnCallback(
            static fn (?int $storeId = null): string => $storeUrls[$storeId] ?? 'https://api.vatlas.dev'
        );
        $config->method('getCacheTtlSeconds')->willReturn(3600);
        $config->method('preferProof')->willReturn(false);

        $companyFactory = $this->createMock(CompanyInterfaceFactory::class);
        $companyFactory->method('create')->willReturnCallback(
            static fn (array $args): Company => new Company($args['data'], $args['meta'], $args['checkedAt'])
        );

        $dateTime = $this->createMock(DateTime::class);
        $dateTime->method('gmtDate')->willReturn('2026-12-08 10:00:00');

        return new LookupService(
            $this->client,
            $config,
            $this->cache,
            new Json(),
            $this->registry,
            new NullLogger(),
            new VatNumber(),
            $companyFactory,
            $dateTime,
            $trackNewNumbers
        );
    }

    /**
     * A second lookup comes from the cache.
     *
     * @return void
     */
    public function testASecondLookupComesFromTheCache(): void
    {
        $this->client->expects(self::once())->method('lookup')->with('FR40303265045')->willReturn(
            new Response(200, ['data' => ['vatNumber' => 'FR40303265045', 'status' => 'active'], 'meta' => []])
        );

        $first = $this->service->lookup('fr 40 303 265 045');
        $second = $this->service->lookup('FR40303265045');

        self::assertTrue($first->isActive());
        self::assertSame($first->toArray(), $second->toArray());
        self::assertSame('2026-12-08 10:00:00', $second->getCheckedAt());
    }

    /**
     * Not registered is cached too.
     *
     * @return void
     */
    public function testNotRegisteredIsCachedToo(): void
    {
        $this->client->expects(self::once())->method('lookup')
            ->willThrowException(new NotRegisteredException('Not registered', 'VAT_NOT_REGISTERED', 404));

        foreach ([1, 2] as $attempt) {
            try {
                $this->service->lookup('FR00000000000');
                self::fail('No exception on attempt ' . $attempt);
            } catch (NotRegisteredException $e) {
                self::assertSame('VAT_NOT_REGISTERED', $e->getErrorCode());
            }
        }
    }

    /**
     * Outages are not cached.
     *
     * @return void
     */
    public function testOutagesAreNotCached(): void
    {
        $this->client->expects(self::exactly(2))->method('lookup')
            ->willThrowException(new SourceUnavailableException('VIES down', 'SOURCE_UNAVAILABLE', 503));

        foreach ([1, 2] as $attempt) {
            try {
                $this->service->lookup('FR40303265045');
            } catch (SourceUnavailableException) {
                continue;
            }
            self::fail('No exception on attempt ' . $attempt);
        }
        self::assertSame([], $this->stored);
    }

    /**
     * Refresh skips the cache.
     *
     * @return void
     */
    public function testRefreshSkipsTheCache(): void
    {
        $this->client->expects(self::exactly(2))->method('lookup')->willReturn(
            new Response(200, ['data' => ['vatNumber' => 'FR40303265045', 'status' => 'active'], 'meta' => []])
        );

        $this->service->lookup('FR40303265045');
        $this->service->refresh('FR40303265045');
    }

    /**
     * Every API answer is recorded.
     *
     * @return void
     */
    public function testEveryApiAnswerIsRecorded(): void
    {
        $this->client->method('lookup')->willReturnOnConsecutiveCalls(
            new Response(200, ['data' => ['vatNumber' => 'FR40303265045', 'status' => 'active'], 'meta' => []]),
            self::throwException(new NotRegisteredException('no', 'VAT_NOT_REGISTERED', 404)),
            self::throwException(new SourceUnavailableException('down', 'SOURCE_UNAVAILABLE', 503))
        );
        $this->registry->expects(self::once())->method('recordCompany')
            ->with('FR40303265045', self::isInstanceOf(CompanyInterface::class), true);
        $this->registry->expects(self::once())->method('recordNotRegistered')->with('FR00000000000', true);
        $this->registry->expects(self::once())->method('recordFailure')
            ->with('DE811569869', 'SOURCE_UNAVAILABLE', true);

        $this->service->lookup('FR40303265045');
        foreach (['FR00000000000', 'DE811569869'] as $number) {
            try {
                $this->service->lookup($number);
            } catch (NotRegisteredException | SourceUnavailableException) {
                continue;
            }
        }
    }

    /**
     * A registry failure does not lose the answer.
     *
     * @return void
     */
    public function testARegistryFailureDoesNotLoseTheAnswer(): void
    {
        $this->client->method('lookup')->willReturn(
            new Response(200, ['data' => ['vatNumber' => 'FR40303265045', 'status' => 'active'], 'meta' => []])
        );
        $this->registry->method('recordCompany')->willThrowException(new RuntimeException('database down'));

        self::assertTrue($this->service->lookup('FR40303265045')->isActive());
    }

    /**
     * A malformed number is recorded as such: it is never checked again.
     *
     * @return void
     */
    public function testAMalformedNumberIsRecordedAsMalformed(): void
    {
        $this->client->method('lookup')
            ->willThrowException(new InvalidVatNumberException('bad', 'INVALID_VAT_FORMAT', 400));
        $this->registry->expects(self::once())->method('recordMalformed')->with('FR1', true);

        $this->expectException(InvalidVatNumberException::class);
        $this->service->lookup('FR1');
    }

    /**
     * Without tracking, the registry is told to update known numbers only.
     *
     * @return void
     */
    public function testWithoutTrackingOnlyKnownNumbersAreUpdated(): void
    {
        $this->client->method('lookup')->willReturn(
            new Response(200, ['data' => ['vatNumber' => 'FR40303265045', 'status' => 'active'], 'meta' => []])
        );
        $this->registry->expects(self::once())->method('recordCompany')
            ->with('FR40303265045', self::isInstanceOf(CompanyInterface::class), false);

        $this->service(false)->lookup('FR40303265045');
    }

    /**
     * A store view set to another API URL does not overwrite the registry: it only adds the
     * number, to be checked with the default URL.
     *
     * @return void
     */
    public function testAnotherApiUrlOnlyTracksTheNumber(): void
    {
        $this->client->method('lookup')->willReturnOnConsecutiveCalls(
            self::throwException(new InvalidVatNumberException('bad', 'INVALID_VAT_FORMAT', 400)),
            new Response(200, ['data' => ['vatNumber' => 'FR40303265045', 'status' => 'active'], 'meta' => []])
        );
        $this->registry->expects(self::never())->method('recordMalformed');
        $this->registry->expects(self::never())->method('recordCompany');
        $this->registry->expects(self::once())->method('track')->with('FR40303265045');

        $service = $this->service(true, [2 => 'https://vatlas.test']);
        try {
            $service->lookup('FR40303265045', 2);
        } catch (InvalidVatNumberException) {
            // Expected.
        }
        // The storefront button does not add numbers.
        $this->service(false, [2 => 'https://vatlas.test'])->lookup('FR40303265045', 2);
    }
}
