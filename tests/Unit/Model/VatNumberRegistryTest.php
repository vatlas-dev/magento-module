<?php

declare(strict_types=1);

namespace Vatlas\VatLookup\Test\Unit\Model;

use Magento\Framework\Stdlib\DateTime\DateTime;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Vatlas\VatLookup\Model\Company;
use Vatlas\VatLookup\Model\Config;
use Vatlas\VatLookup\Model\ResourceModel\VatNumber as VatNumberResource;
use Vatlas\VatLookup\Model\VatNumber;
use Vatlas\VatLookup\Model\VatNumberRegistry;
use Vatlas\VatLookup\Model\VatNumberStatus;

#[AllowMockObjectsWithoutExpectations]
class VatNumberRegistryTest extends TestCase
{
    /**
     * @var VatNumberResource|MockObject
     */
    private MockObject $resource;

    /**
     * @var VatNumberRegistry
     */
    private VatNumberRegistry $registry;

    /**
     * @inheritdoc
     */
    protected function setUp(): void
    {
        $this->resource = $this->createMock(VatNumberResource::class);
        $config = $this->createMock(Config::class);
        $config->method('getRevalidateAfterDays')->willReturn(30);
        $dateTime = $this->createMock(DateTime::class);
        $dateTime->method('gmtTimestamp')->willReturn(1765188000);
        $dateTime->method('gmtDate')->willReturnCallback(
            static fn (string $format, int $timestamp): string => gmdate($format, $timestamp)
        );

        $this->registry = new VatNumberRegistry(
            $this->resource,
            $config,
            $dateTime,
            new VatNumber(),
            new VatNumberStatus()
        );
    }

    /**
     * A found company is saved with its status, and checked again after the configured delay.
     *
     * @return void
     */
    public function testAFoundCompanyIsCheckedAgainLater(): void
    {
        $this->resource->expects(self::once())->method('upsert')->with(
            self::callback(static fn (array $row): bool => $row['vat_number'] === 'FR40303265045'
                && $row['status'] === VatNumberStatus::VALID
                && $row['company_name'] === 'SODIMAS'
                && $row['next_check_at'] === gmdate('Y-m-d H:i:s', 1765188000 + 30 * 86400)),
            self::callback(static fn (array $updated): bool => !in_array('created_at', $updated, true))
        );

        $this->registry->recordCompany('fr 40303265045', new Company(['status' => 'active', 'name' => 'SODIMAS']));
    }

    /**
     * A malformed number is never checked again.
     *
     * @return void
     */
    public function testAMalformedNumberIsNeverCheckedAgain(): void
    {
        $this->resource->expects(self::once())->method('upsert')->with(
            self::callback(static fn (array $row): bool => $row['status'] === VatNumberStatus::INVALID
                && $row['next_check_at'] === null
                && $row['last_error'] === VatNumberRegistry::MALFORMED),
            self::anything()
        );

        $this->registry->recordMalformed('FR1234');
    }

    /**
     * "Check all again" leaves the malformed numbers out.
     *
     * @return void
     */
    public function testCheckAllAgainSkipsMalformedNumbers(): void
    {
        $this->resource->expects(self::once())->method('markDue')
            ->with(self::anything(), null, VatNumberRegistry::MALFORMED)
            ->willReturn(3);

        self::assertSame(3, $this->registry->markAllDue());
    }

    /**
     * Without tracking, only a known number is updated: nothing is inserted.
     *
     * @return void
     */
    public function testWithoutTrackingOnlyKnownNumbersAreUpdated(): void
    {
        $this->resource->expects(self::never())->method('upsert');
        $this->resource->expects(self::once())->method('updateNumber')->with('FR40303265045', self::anything());
        $this->resource->expects(self::once())->method('recordFailure')
            ->with('FR40303265045', 'SOURCE_UNAVAILABLE', self::anything(), 3600, 86400, false);

        $this->registry->recordNotRegistered('FR40303265045', false);
        $this->registry->recordFailure('FR40303265045', 'SOURCE_UNAVAILABLE', false);
    }

    /**
     * Numbers too short or too long for the table are left out.
     *
     * @return void
     */
    public function testNumbersThatDoNotFitAreLeftOut(): void
    {
        $this->resource->expects(self::never())->method('insertIfNew');
        $this->resource->expects(self::never())->method('upsert');
        $this->resource->expects(self::never())->method('recordFailure');

        $this->registry->track('FR1');
        $this->registry->track(str_repeat('9', 40));
        $this->registry->recordNotRegistered(str_repeat('9', 40));
        $this->registry->recordFailure(str_repeat('9', 40), 'SOURCE_UNAVAILABLE');
    }
}
