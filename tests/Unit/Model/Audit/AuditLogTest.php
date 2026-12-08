<?php

declare(strict_types=1);

namespace Vatlas\VatLookup\Test\Unit\Model\Audit;

use Magento\Framework\Stdlib\DateTime\DateTime;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Vatlas\VatLookup\Model\Audit\AuditLog;
use Vatlas\VatLookup\Model\Config;
use Vatlas\VatLookup\Model\ResourceModel\AuditLog as AuditLogResource;

#[AllowMockObjectsWithoutExpectations]
class AuditLogTest extends TestCase
{
    /**
     * @var AuditLogResource|MockObject
     */
    private MockObject $store;

    /**
     * @var Config|MockObject
     */
    private MockObject $config;

    /**
     * @var LoggerInterface|MockObject
     */
    private MockObject $logger;

    /**
     * @var AuditLog
     */
    private AuditLog $log;

    /**
     * @inheritdoc
     */
    protected function setUp(): void
    {
        $this->store = $this->createMock(AuditLogResource::class);
        $this->config = $this->createMock(Config::class);
        $this->logger = $this->createMock(LoggerInterface::class);
        $dateTime = $this->createMock(DateTime::class);
        $dateTime->method('gmtDate')->willReturn('2026-12-08 10:00:00');
        $this->log = new AuditLog($this->store, $this->config, $dateTime, $this->logger);
    }

    /**
     * A found company is saved with its register, data date and proof, and the body as received.
     *
     * @return void
     */
    public function testAFoundCompanyIsRecorded(): void
    {
        $this->config->method('isAuditEnabled')->willReturn(true);
        $raw = '{"data":{"name":"SODIMAS"},"meta":{"source":"VIES","sourceDate":"2026-12-08",'
            . '"proof":{"type":"vies","value":"WAPIAAAAZ"}}}';
        $this->store->expects(self::once())->method('add')->with(self::callback(
            static fn (array $row): bool => $row['vat_number'] === 'FR40303265045'
                && $row['http_status'] === 200
                && $row['error_code'] === null
                && $row['company_name'] === 'SODIMAS'
                && $row['registry'] === 'VIES'
                && $row['registry_date'] === '2026-12-08'
                && $row['proof'] === 'WAPIAAAAZ'
                && $row['created_at'] === '2026-12-08 10:00:00'
                && $row['store_id'] === 1
                && $row['response'] === $raw
        ));

        $this->log->record('FR40303265045', 200, json_decode($raw, true), $raw, 1);
    }

    /**
     * An error answer keeps its code; one without a body gets HTTP_ and the status; a success
     * without company data gets UNEXPECTED_RESPONSE, so it does not read as a company found.
     *
     * @return void
     */
    public function testErrorsKeepTheirCode(): void
    {
        $this->config->method('isAuditEnabled')->willReturn(true);
        $codes = [];
        $this->store->method('add')->willReturnCallback(function (array $row) use (&$codes): void {
            $codes[] = $row['error_code'];
        });

        $this->log->record('AU51824753556', 404, ['error' => ['code' => 'VAT_NOT_REGISTERED']], '{}', null);
        $this->log->record('AU51824753556', 502, [], '<html>Bad gateway</html>', null);
        $this->log->record('AU51824753556', 200, [], '{not json', null);
        $this->log->record('AU51824753556', 200, ['meta' => []], '{"meta":{}}', null);

        self::assertSame(['VAT_NOT_REGISTERED', 'HTTP_502', 'UNEXPECTED_RESPONSE', 'UNEXPECTED_RESPONSE'], $codes);
    }

    /**
     * Nothing is saved when the audit trail is off.
     *
     * @return void
     */
    public function testNothingIsRecordedWhenTurnedOff(): void
    {
        $this->config->method('isAuditEnabled')->willReturn(false);
        $this->store->expects(self::never())->method('add');

        $this->log->record('FR40303265045', 200, [], '{}', null);
    }

    /**
     * A database error is logged, not thrown: the lookup still gets its answer.
     *
     * @return void
     */
    public function testADatabaseErrorIsLoggedNotThrown(): void
    {
        $this->config->method('isAuditEnabled')->willReturn(true);
        $this->store->method('add')->willThrowException(new RuntimeException('table is gone'));
        $this->logger->expects(self::once())->method('error');

        $this->log->record('FR40303265045', 200, [], '{}', null);
    }
}
