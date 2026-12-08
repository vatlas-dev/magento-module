<?php

declare(strict_types=1);

namespace Vatlas\VatLookup\Cron;

use Vatlas\VatLookup\Model\Config;
use Vatlas\VatLookup\Model\Revalidator;

/**
 * Checks new and outdated VAT numbers in the background, a batch at a time.
 */
class RevalidateDue
{
    /**
     * Constructor.
     *
     * @param Revalidator $revalidator
     * @param Config $config
     */
    public function __construct(
        private readonly Revalidator $revalidator,
        private readonly Config $config
    ) {
    }

    /**
     * Checks the numbers that are due.
     *
     * @return void
     */
    public function execute(): void
    {
        if ($this->config->isAutoRevalidationEnabled()) {
            $this->revalidator->runDue();
        }
    }
}
