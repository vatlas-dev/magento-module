<?php

declare(strict_types=1);

namespace Vatlas\VatLookup\Test\Unit\Model;

use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Vatlas\VatLookup\Api\LookupServiceInterface;
use Vatlas\VatLookup\Exception\NotRegisteredException;
use Vatlas\VatLookup\Exception\QuotaExceededException;
use Vatlas\VatLookup\Exception\SourceUnavailableException;
use Vatlas\VatLookup\Model\Company;
use Vatlas\VatLookup\Model\Config;
use Vatlas\VatLookup\Model\Revalidator;
use Vatlas\VatLookup\Model\VatNumberRegistry;

// Mocks double as stubs here; expectations are set only where a call count matters.
#[AllowMockObjectsWithoutExpectations]
class RevalidatorTest extends TestCase
{
    /**
     * @var LookupServiceInterface|MockObject
     */
    private MockObject $lookup;

    /**
     * @var Revalidator
     */
    private Revalidator $revalidator;

    /**
     * @inheritdoc
     */
    protected function setUp(): void
    {
        $this->lookup = $this->createMock(LookupServiceInterface::class);
        $this->lookup->method('isAvailable')->willReturn(true);
        $registry = $this->createMock(VatNumberRegistry::class);
        $registry->method('getDue')->willReturn(['FR1', 'FR2', 'FR3', 'DE4']);

        $this->revalidator = new Revalidator(
            $this->lookup,
            $registry,
            $this->createMock(Config::class),
            new NullLogger()
        );
    }

    /**
     * Counts each outcome.
     *
     * @return void
     */
    public function testCountsEachOutcome(): void
    {
        $refresh = $this->lookup->expects(self::exactly(4))->method('refresh')->with(self::anything(), 0);
        $refresh->willReturnOnConsecutiveCalls(
            new Company(['status' => 'active']),
            self::throwException(new NotRegisteredException('no', 'VAT_NOT_REGISTERED')),
            self::throwException(new SourceUnavailableException('down', 'SOURCE_UNAVAILABLE')),
            new Company(['status' => 'unknown'])
        );

        $result = $this->revalidator->runDue(4);

        self::assertSame(
            [1, 1, 1, 1],
            [$result->valid, $result->invalid, $result->unknown, $result->failed]
        );
        self::assertSame(4, $result->checked());
        self::assertNull($result->stoppedBy);
    }

    /**
     * A spent quota stops the run.
     *
     * @return void
     */
    public function testASpentQuotaStopsTheRun(): void
    {
        $this->lookup->expects(self::once())->method('refresh')
            ->willThrowException(new QuotaExceededException('Quota exceeded', 'QUOTA_EXCEEDED'));

        $result = $this->revalidator->runDue(3);

        self::assertSame(1, $result->checked());
        self::assertSame('The vatlas lookup quota is used up.', $result->stoppedBy);
    }

    /**
     * Nothing runs without a key.
     *
     * @return void
     */
    public function testNothingRunsWithoutAKey(): void
    {
        $lookup = $this->createMock(LookupServiceInterface::class);
        $lookup->method('isAvailable')->willReturn(false);
        $lookup->expects(self::never())->method('refresh');
        $revalidator = new Revalidator(
            $lookup,
            $this->createMock(VatNumberRegistry::class),
            $this->createMock(Config::class),
            new NullLogger()
        );

        self::assertNotNull($revalidator->check(['FR1'])->stoppedBy);
    }
}
