<?php

declare(strict_types=1);

namespace Vatlas\VatLookup\Test\Unit\Plugin;

use Magento\Customer\Model\Vat;
use Magento\Framework\DataObject;
use Magento\Framework\Stdlib\DateTime\DateTime;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Vatlas\VatLookup\Api\LookupServiceInterface;
use Vatlas\VatLookup\Exception\NotRegisteredException;
use Vatlas\VatLookup\Exception\QuotaExceededException;
use Vatlas\VatLookup\Model\Company;
use Vatlas\VatLookup\Model\Config;
use Vatlas\VatLookup\Model\VatNumber;
use Vatlas\VatLookup\Plugin\Customer\VatCheckPlugin;

// Mocks double as stubs here; expectations are set only where a call count matters.
#[AllowMockObjectsWithoutExpectations]
class VatCheckPluginTest extends TestCase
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
     * @var VatCheckPlugin
     */
    private VatCheckPlugin $plugin;

    /**
     * @var bool
     */
    private bool $proceeded = false;

    /**
     * @inheritdoc
     */
    protected function setUp(): void
    {
        $this->lookup = $this->createMock(LookupServiceInterface::class);
        $this->config = $this->createMock(Config::class);
        $dateTime = $this->createMock(DateTime::class);
        $dateTime->method('gmtDate')->willReturn('2026-12-08 10:00:00');

        $this->plugin = new VatCheckPlugin($this->lookup, $this->config, new VatNumber(), $dateTime, new NullLogger());
    }

    /**
     * Active number is valid with its proof.
     *
     * @return void
     */
    public function testActiveNumberIsValidWithItsProof(): void
    {
        $this->enable();
        $this->lookup->expects(self::once())->method('lookup')->with('FR40303265045')->willReturn(new Company(
            ['vatNumber' => 'FR40303265045', 'status' => 'active'],
            ['sourceDate' => '2026-11-30', 'proof' => ['type' => 'vies_consultation_number', 'value' => 'WAPI1']],
            '2026-12-07 18:30:00'
        ));

        $result = $this->check('FR', '40303265045');

        self::assertTrue($result->getData('is_valid'));
        self::assertTrue($result->getData('request_success'));
        self::assertSame('WAPI1', $result->getData('request_identifier'));
        // The date vatlas answered, not the date of the register data.
        self::assertSame('2026-12-07 18:30:00', $result->getData('request_date'));
    }

    /**
     * Inactive number is invalid.
     *
     * @return void
     */
    public function testInactiveNumberIsInvalid(): void
    {
        $this->enable();
        $this->lookup->method('lookup')->willReturn(new Company(['status' => 'inactive']));

        $result = $this->check('FR', '40303265045');

        self::assertFalse($result->getData('is_valid'));
        self::assertTrue($result->getData('request_success'));
    }

    /**
     * Unregistered number is invalid.
     *
     * @return void
     */
    public function testUnregisteredNumberIsInvalid(): void
    {
        $this->enable();
        $this->lookup->method('lookup')->willThrowException(new NotRegisteredException('no', 'VAT_NOT_REGISTERED'));

        $result = $this->check('FR', '00000000000');

        self::assertFalse($result->getData('is_valid'));
        self::assertTrue($result->getData('request_success'));
    }

    /**
     * Unknown status is a failed check.
     *
     * @return void
     */
    public function testUnknownStatusIsAFailedCheck(): void
    {
        $this->enable();
        $this->lookup->method('lookup')->willReturn(new Company(['status' => 'unknown']));

        $result = $this->check('DE', '811569869');

        self::assertFalse($result->getData('is_valid'));
        self::assertFalse($result->getData('request_success'));
    }

    /**
     * API errors are a failed check.
     *
     * @return void
     */
    public function testApiErrorsAreAFailedCheck(): void
    {
        $this->enable();
        $this->lookup->method('lookup')->willThrowException(new QuotaExceededException('quota', 'QUOTA_EXCEEDED'));

        $result = $this->check('FR', '40303265045');

        self::assertFalse($result->getData('request_success'));
        self::assertFalse($this->proceeded);
    }

    /**
     * Magento checks itself when the feature is off.
     *
     * @return void
     */
    public function testMagentoChecksItselfWhenTheFeatureIsOff(): void
    {
        $this->config->method('useForNativeValidation')->willReturn(false);
        $this->lookup->method('isAvailable')->willReturn(true);
        $this->lookup->expects(self::never())->method('lookup');

        $this->check('FR', '40303265045');

        self::assertTrue($this->proceeded);
    }

    /**
     * Magento checks itself without a key.
     *
     * @return void
     */
    public function testMagentoChecksItselfWithoutAKey(): void
    {
        $this->config->method('useForNativeValidation')->willReturn(true);
        $this->lookup->method('isAvailable')->willReturn(false);

        $this->check('FR', '40303265045');

        self::assertTrue($this->proceeded);
    }

    /**
     * Turns the module on, with a key.
     *
     * @return void
     */
    private function enable(): void
    {
        $this->config->method('useForNativeValidation')->willReturn(true);
        $this->lookup->method('isAvailable')->willReturn(true);
    }

    /**
     * Runs the plugin on a number.
     *
     * @param string $country
     * @param string $number
     * @return DataObject
     */
    private function check(string $country, string $number): DataObject
    {
        $proceed = function (): DataObject {
            $this->proceeded = true;

            return new DataObject(['is_valid' => false, 'request_success' => false]);
        };

        return $this->plugin->aroundCheckVatNumber($this->createMock(Vat::class), $proceed, $country, $number);
    }
}
