<?php

declare(strict_types=1);

namespace Vatlas\VatLookup\Cron;

use Magento\Framework\Stdlib\DateTime\DateTime;
use Vatlas\VatLookup\Model\Config;
use Vatlas\VatLookup\Model\ResourceModel\AuditLog;

/**
 * Deletes audit rows older than the configured number of days, once a day, a batch at a time.
 */
class PurgeAuditTrail
{
    /**
     * Constructor.
     *
     * @param AuditLog $auditLog
     * @param Config $config
     * @param DateTime $dateTime
     */
    public function __construct(
        private readonly AuditLog $auditLog,
        private readonly Config $config,
        private readonly DateTime $dateTime
    ) {
    }

    /**
     * Deletes old rows.
     *
     * @return void
     */
    public function execute(): void
    {
        $days = $this->config->getAuditKeepDays();
        if ($days > 0) {
            $this->auditLog->purgeBefore(
                $this->dateTime->gmtDate('Y-m-d H:i:s', $this->dateTime->gmtTimestamp() - $days * 86400)
            );
        }
    }
}
