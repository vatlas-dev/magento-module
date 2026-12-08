<?php

declare(strict_types=1);

namespace Vatlas\VatLookup\Test\Unit\Observer;

use Magento\Framework\DataObject;
use Magento\Framework\Event;
use Magento\Framework\Event\Observer;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use RuntimeException;
use Vatlas\VatLookup\Api\LookupServiceInterface;
use Vatlas\VatLookup\Exception\NotRegisteredException;
use Vatlas\VatLookup\Model\Company;
use Vatlas\VatLookup\Model\Config;
use Vatlas\VatLookup\Model\VatNumber;
use Vatlas\VatLookup\Observer\ResolveFallbackObserver;

// Mocks double as stubs here; expectations are set only where a call count matters.
#[AllowMockObjectsWithoutExpectations]
class ResolveFallbackObserverTest extends TestCase
{
    /**
     * @var LookupServiceInterface|MockObject
     */
    private MockObject $lookup;

    /**
     * @var Config|MockObject
     */
    private MockObject $config;

    /**
     * @var ResolveFallbackObserver
     */
    private ResolveFallbackObserver $observer;

    /**
     * @inheritdoc
     */
    protected function setUp(): void
    {
        $this->lookup = $this->createMock(LookupServiceInterface::class);
        $this->lookup->method('isAvailable')->willReturn(true);
        $this->config = $this->createMock(Config::class);

        $this->observer = new ResolveFallbackObserver($this->lookup, $this->config, new VatNumber(), new NullLogger());
    }

    /**
     * Fills the transport.
     *
     * @return void
     */
    public function testFillsTheTransport(): void
    {
        $this->config->method('answerFallbackRequests')->willReturn(true);
        $this->lookup->expects(self::once())->method('lookup')->with('NO923609016', 1)->willReturn(new Company(
            [
                'vatNumber' => 'NO923609016',
                'name' => 'EQUINOR ASA',
                'status' => 'active',
                'address' => [
                    'line1' => 'Forusbeen 50',
                    'postalCode' => '4035',
                    'city' => 'STAVANGER',
                    'country' => 'NO',
                ],
            ],
            ['source' => 'BRREG']
        ));

        $transport = $this->dispatch('NO', '923609016');

        self::assertTrue($transport->getData('resolved'));
        self::assertSame('vatlas', $transport->getData('source'));
        self::assertSame('EQUINOR ASA', $transport->getData('name'));
        self::assertSame(['Forusbeen 50'], $transport->getData('street'));
        self::assertSame('Forusbeen 50, 4035 STAVANGER, NO', $transport->getData('address'));
        self::assertSame('BRREG', $transport->getData('registry'));
    }

    /**
     * Does nothing when disabled.
     *
     * @return void
     */
    public function testDoesNothingWhenDisabled(): void
    {
        $this->config->method('answerFallbackRequests')->willReturn(false);
        $this->lookup->expects(self::never())->method('lookup');

        self::assertFalse($this->dispatch('NO', '923609016')->getData('resolved'));
    }

    /**
     * Leaves an already resolved transport alone.
     *
     * @return void
     */
    public function testLeavesAnAlreadyResolvedTransportAlone(): void
    {
        $this->config->method('answerFallbackRequests')->willReturn(true);
        $this->lookup->expects(self::never())->method('lookup');

        $this->dispatch('NO', '923609016', true);
    }

    /**
     * Reports unregistered numbers.
     *
     * @return void
     */
    public function testReportsUnregisteredNumbers(): void
    {
        $this->config->method('answerFallbackRequests')->willReturn(true);
        $this->lookup->method('lookup')->willThrowException(new NotRegisteredException('no', 'VAT_NOT_REGISTERED'));

        $transport = $this->dispatch('NO', '000000000');

        self::assertFalse($transport->getData('resolved'));
        self::assertSame('not_registered', $transport->getData('status'));
    }

    /**
     * Never throws.
     *
     * @return void
     */
    public function testNeverThrows(): void
    {
        $this->config->method('answerFallbackRequests')->willReturn(true);
        $this->lookup->method('lookup')->willThrowException(new RuntimeException('boom'));

        self::assertFalse($this->dispatch('NO', '923609016')->getData('resolved'));
    }

    /**
     * Runs the observer on a fallback event.
     *
     * @param string $country
     * @param string $number
     * @param bool $resolved
     * @return DataObject
     */
    private function dispatch(string $country, string $number, bool $resolved = false): DataObject
    {
        $transport = new DataObject(['resolved' => $resolved]);
        $event = new Event([
            'country_code' => $country,
            'vat_number' => $number,
            'reason' => 'unsupported_country',
            'store_id' => 1,
            'transport' => $transport,
        ]);
        $this->observer->execute(new Observer(['event' => $event]));

        return $transport;
    }
}
