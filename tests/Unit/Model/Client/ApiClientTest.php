<?php

declare(strict_types=1);

namespace Vatlas\VatLookup\Test\Unit\Model\Client;

use Exception;
use Magento\Framework\HTTP\ClientFactory;
use Magento\Framework\HTTP\ClientInterface;
use Magento\Framework\Serialize\Serializer\Json;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Vatlas\VatLookup\Exception\ApiException;
use Vatlas\VatLookup\Exception\AuthenticationException;
use Vatlas\VatLookup\Exception\InvalidVatNumberException;
use Vatlas\VatLookup\Exception\NotRegisteredException;
use Vatlas\VatLookup\Exception\QuotaExceededException;
use Vatlas\VatLookup\Exception\SourceUnavailableException;
use Vatlas\VatLookup\Model\Audit\AuditLog;
use Vatlas\VatLookup\Model\Client\ApiClient;
use Vatlas\VatLookup\Model\Config;

// Mocks double as stubs here; expectations are set only where a call count matters.
#[AllowMockObjectsWithoutExpectations]
class ApiClientTest extends TestCase
{
    /**
     * @var ClientInterface|MockObject
     */
    private MockObject $http;

    /**
     * @var Config|MockObject
     */
    private MockObject $config;

    /**
     * @var AuditLog|MockObject
     */
    private MockObject $auditLog;

    /**
     * @var ApiClient
     */
    private ApiClient $client;

    /**
     * @inheritdoc
     */
    protected function setUp(): void
    {
        $this->http = $this->createMock(ClientInterface::class);
        $factory = $this->createMock(ClientFactory::class);
        $factory->method('create')->willReturn($this->http);

        $this->config = $this->createMock(Config::class);
        $this->config->method('getApiUrl')->willReturn('https://api.vatlas.dev');
        $this->config->method('getTimeout')->willReturn(5);
        $this->config->method('getApiKey')->willReturn('vtl_live_saved');

        $this->auditLog = $this->createMock(AuditLog::class);
        $this->client = new ApiClient($factory, $this->config, new Json(), $this->auditLog);
    }

    /**
     * Lookup sends the key and returns the body.
     *
     * @return void
     */
    public function testLookupSendsTheKeyAndReturnsTheBody(): void
    {
        $this->http->expects(self::once())->method('setHeaders')->with(self::callback(
            static fn (array $headers): bool => $headers['Authorization'] === 'Bearer vtl_live_saved'
        ));
        $this->http->expects(self::once())->method('get')
            ->with('https://api.vatlas.dev/v1/lookup/FR40303265045?prefer=proof');
        $this->answer(200, '{"data":{"vatNumber":"FR40303265045"},"meta":{"source":"VIES"}}', [
            'X-RateLimit-Limit' => '100',
            'X-RateLimit-Remaining' => '42',
        ]);

        $response = $this->client->lookup('FR40303265045', true);

        self::assertSame('FR40303265045', $response->getBody()['data']['vatNumber']);
        self::assertSame(42, $response->getQuotaRemaining());
        self::assertSame(100, $response->getQuotaLimit());
    }

    /**
     * The key check uses the key, URL and timeout it is given, not the saved ones.
     *
     * @return void
     */
    public function testTheKeyCheckUsesTheKeyUrlAndTimeoutItIsGiven(): void
    {
        $this->config->expects(self::never())->method('getTimeout');
        $this->http->expects(self::once())->method('setTimeout')->with(9);
        $this->http->expects(self::once())->method('setHeaders')->with(self::callback(
            static fn (array $headers): bool => $headers['Authorization'] === 'Bearer vtl_live_typed'
        ));
        $this->http->expects(self::once())->method('get')->with('https://vatlas.example.com/v1/audit?limit=1');
        $this->answer(200, '{"data":[]}');
        $this->auditLog->expects(self::never())->method('record');

        $this->client->checkKey('vtl_live_typed', 'https://vatlas.example.com', 9);
    }

    /**
     * Every lookup answer goes to the audit trail, errors included, with the body as received.
     *
     * @return void
     */
    public function testLookupAnswersAreRecorded(): void
    {
        $raw = '{"error":{"code":"VAT_NOT_REGISTERED","message":"nope"}}';
        $this->answer(404, $raw);
        $this->auditLog->expects(self::once())->method('record')->with(
            'FR40303265045',
            404,
            ['error' => ['code' => 'VAT_NOT_REGISTERED', 'message' => 'nope']],
            $raw,
            3
        );

        $this->expectException(NotRegisteredException::class);
        $this->client->lookup('FR40303265045', false, 3);
    }

    /**
     * A call that never reached vatlas has no answer to record.
     *
     * @return void
     */
    public function testNetworkFailureIsNotRecorded(): void
    {
        $this->http->method('get')->willThrowException(new Exception('Operation timed out'));
        $this->auditLog->expects(self::never())->method('record');

        $this->expectException(SourceUnavailableException::class);
        $this->client->lookup('FR40303265045', false);
    }

    /**
     * Error answers and the exception each becomes.
     *
     * @return array<string,array{int,string,class-string<ApiException>}>
     */
    public static function errors(): array
    {
        return [
            'bad format' => [400, 'INVALID_VAT_FORMAT', InvalidVatNumberException::class],
            'not registered' => [404, 'VAT_NOT_REGISTERED', NotRegisteredException::class],
            'company not found' => [404, 'COMPANY_NOT_FOUND', NotRegisteredException::class],
            'bad key' => [401, 'INVALID_SECRET_KEY', AuthenticationException::class],
            'quota' => [429, 'QUOTA_EXCEEDED', QuotaExceededException::class],
            'vies down' => [503, 'SOURCE_UNAVAILABLE', SourceUnavailableException::class],
            'unknown code' => [400, 'INVALID_QUERY', ApiException::class],
        ];
    }

    /**
     * Error codes become exceptions.
     *
     * @param int $status
     * @param string $code
     * @param class-string<ApiException> $expected
     * @return void
     */
    #[DataProvider('errors')]
    public function testErrorCodesBecomeExceptions(int $status, string $code, string $expected): void
    {
        $this->answer($status, sprintf('{"error":{"code":"%s","message":"nope"}}', $code));

        try {
            $this->client->lookup('FR40303265045', false);
            self::fail('No exception thrown');
        } catch (ApiException $e) {
            self::assertSame($expected, $e::class);
            self::assertSame($code, $e->getErrorCode());
            self::assertSame($status, $e->getHttpStatus());
            self::assertSame('nope', $e->getMessage());
        }
    }

    /**
     * A 5xx without error body is worth a retry.
     *
     * @return void
     */
    public function testA5xxWithoutErrorBodyIsWorthARetry(): void
    {
        $this->answer(502, '<html>Bad gateway</html>');

        $this->expectException(SourceUnavailableException::class);
        $this->client->lookup('FR40303265045', false);
    }

    /**
     * Statuses of answers without a known error code, and the exception each becomes.
     *
     * @return array<string,array{int,class-string<ApiException>}>
     */
    public static function statuses(): array
    {
        return [
            'unauthorized' => [401, AuthenticationException::class],
            'forbidden' => [403, AuthenticationException::class],
            'too many requests' => [429, QuotaExceededException::class],
            'other client error' => [418, ApiException::class],
        ];
    }

    /**
     * An answer without error body, from a proxy for example, is told apart by its status.
     *
     * @param int $status
     * @param class-string<ApiException> $expected
     * @return void
     */
    #[DataProvider('statuses')]
    public function testAnAnswerWithoutErrorBodyIsToldApartByItsStatus(int $status, string $expected): void
    {
        $this->answer($status, '');

        try {
            $this->client->lookup('FR40303265045', false);
            self::fail('No exception thrown');
        } catch (ApiException $e) {
            self::assertSame($expected, $e::class);
            self::assertSame('HTTP_' . $status, $e->getErrorCode());
        }
    }

    /**
     * Network failure is source unavailable.
     *
     * @return void
     */
    public function testNetworkFailureIsSourceUnavailable(): void
    {
        $this->http->method('get')->willThrowException(new Exception('Operation timed out'));

        try {
            $this->client->lookup('FR40303265045', false);
            self::fail('No exception thrown');
        } catch (SourceUnavailableException $e) {
            self::assertSame(ApiException::NETWORK_ERROR, $e->getErrorCode());
        }
    }

    /**
     * No key means no request.
     *
     * @return void
     */
    public function testNoKeyMeansNoRequest(): void
    {
        $config = $this->createMock(Config::class);
        $config->method('getApiKey')->willReturn('');
        $factory = $this->createMock(ClientFactory::class);
        $factory->expects(self::never())->method('create');

        $this->expectException(AuthenticationException::class);
        $this->auditLog->expects(self::never())->method('record');
        (new ApiClient($factory, $config, new Json(), $this->auditLog))->lookup('FR40303265045', false);
    }

    /**
     * Makes the HTTP client return this answer.
     *
     * @param int $status
     * @param string $body
     * @param array $headers
     * @return void
     */
    private function answer(int $status, string $body, array $headers = []): void
    {
        $this->http->method('getStatus')->willReturn($status);
        $this->http->method('getBody')->willReturn($body);
        $this->http->method('getHeaders')->willReturn($headers);
    }
}
