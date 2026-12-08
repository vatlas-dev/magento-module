<?php

declare(strict_types=1);

namespace Vatlas\VatLookup\Test\Unit\Model;

use Magento\Framework\App\Config\ScopeConfigInterface;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Vatlas\VatLookup\Api\LookupServiceInterface;
use Vatlas\VatLookup\Exception\NotRegisteredException;
use Vatlas\VatLookup\Exception\SourceUnavailableException;
use Vatlas\VatLookup\Model\Company;
use Vatlas\VatLookup\Model\Config;
use Vatlas\VatLookup\Model\RateLimiter;
use Vatlas\VatLookup\Model\StorefrontCheck;
use Vatlas\VatLookup\Model\VatNumber;
use Vatlas\VatLookup\Model\VatNumberStatus;

// Mocks double as stubs here; expectations are set only where a call count matters.
#[AllowMockObjectsWithoutExpectations]
class StorefrontCheckTest extends TestCase
{
    /**
     * @var LookupServiceInterface|MockObject
     */
    private MockObject $lookup;

    /**
     * @var RateLimiter|MockObject
     */
    private MockObject $rateLimiter;

    /**
     * @var StorefrontCheck
     */
    private StorefrontCheck $check;

    /**
     * @inheritdoc
     */
    protected function setUp(): void
    {
        $this->lookup = $this->createMock(LookupServiceInterface::class);
        $this->lookup->method('isAvailable')->willReturn(true);
        $config = $this->createMock(Config::class);
        $config->method('showFrontendCheck')->willReturn(true);
        $config->method('getFrontendChecksPerHour')->willReturn(10);
        $this->rateLimiter = $this->createMock(RateLimiter::class);
        $scopeConfig = $this->createMock(ScopeConfigInterface::class);
        $scopeConfig->method('getValue')->willReturn('FR');

        $this->check = new StorefrontCheck(
            $this->lookup,
            $config,
            $this->rateLimiter,
            new VatNumber(),
            $scopeConfig,
            new VatNumberStatus()
        );
    }

    /**
     * Valid number returns the company to fill in.
     *
     * @return void
     */
    public function testValidNumberReturnsTheCompanyToFillIn(): void
    {
        $this->rateLimiter->expects(self::once())->method('hit')
            ->with(['session:session-id' => 10, 'ip:203.0.113.7' => 100])
            ->willReturn(true);
        $this->lookup->expects(self::once())->method('lookup')->with('FR40303265045')->willReturn(new Company([
            'name' => 'SODIMAS',
            'status' => 'active',
            'address' => [
                'line1' => '11 RUE AMPERE',
                'postalCode' => '26600',
                'city' => "PONT-DE-L'ISERE",
                'country' => 'FR',
            ],
        ]));

        $answer = $this->check->check('40303265045', '', '203.0.113.7', 'session-id');

        self::assertSame(StorefrontCheck::VALID, $answer['status']);
        self::assertSame('SODIMAS', $answer['company']['name']);
        self::assertSame(['11 RUE AMPERE'], $answer['company']['street']);
        self::assertSame('FR', $answer['company']['country_id']);
    }

    /**
     * Unregistered number is invalid.
     *
     * @return void
     */
    public function testUnregisteredNumberIsInvalid(): void
    {
        $this->rateLimiter->method('hit')->willReturn(true);
        $this->lookup->method('lookup')->willThrowException(new NotRegisteredException('no', 'VAT_NOT_REGISTERED'));

        $answer = $this->check->check('FR00000000000', 'FR', '203.0.113.7', 'session-id');

        self::assertSame(StorefrontCheck::INVALID, $answer['status']);
        self::assertNull($answer['company']);
    }

    /**
     * Outage does not block the customer.
     *
     * @return void
     */
    public function testOutageDoesNotBlockTheCustomer(): void
    {
        $this->rateLimiter->method('hit')->willReturn(true);
        $this->lookup->method('lookup')
            ->willThrowException(new SourceUnavailableException('VIES down', 'SOURCE_UNAVAILABLE'));

        $answer = $this->check->check('FR40303265045', 'FR', '203.0.113.7', 'session-id');

        self::assertSame(StorefrontCheck::ERROR, $answer['status']);
        self::assertStringNotContainsString('VIES down', $answer['message']);
    }

    /**
     * Over the limit no lookup is made.
     *
     * @return void
     */
    public function testOverTheLimitNoLookupIsMade(): void
    {
        $this->rateLimiter->method('hit')->willReturn(false);
        $this->lookup->expects(self::never())->method('lookup');

        $answer = $this->check->check('FR40303265045', 'FR', '203.0.113.7', 'session-id');

        self::assertSame(StorefrontCheck::ERROR, $answer['status']);
    }

    /**
     * Without a session, only the IP address counts.
     *
     * @return void
     */
    public function testWithoutASessionOnlyTheIpAddressCounts(): void
    {
        $this->rateLimiter->expects(self::once())->method('hit')->with(['ip:203.0.113.7' => 100])->willReturn(false);

        $this->check->check('FR40303265045', 'FR', '203.0.113.7', '');
    }

    /**
     * The form gets an ISO country code: GR for Greece, nothing for a value it cannot select.
     *
     * @return void
     */
    public function testTheFormGetsAnIsoCountryCode(): void
    {
        $this->rateLimiter->method('hit')->willReturn(true);
        $this->lookup->method('lookup')->willReturnOnConsecutiveCalls(
            new Company(['status' => 'active', 'address' => ['country' => 'EL']]),
            new Company(['status' => 'active', 'address' => ['country' => 'Deutschland']])
        );

        self::assertSame('GR', $this->check->check('EL094014201', '', '203.0.113.7', 's')['company']['country_id']);
        self::assertNull($this->check->check('DE811569869', '', '203.0.113.7', 's')['company']['country_id']);
    }
}
