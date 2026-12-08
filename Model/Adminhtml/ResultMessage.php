<?php

declare(strict_types=1);

namespace Vatlas\VatLookup\Model\Adminhtml;

use Magento\Framework\Message\ManagerInterface;
use Vatlas\VatLookup\Model\Config;
use Vatlas\VatLookup\Model\RevalidationResult;

/**
 * Turns a revalidation run into admin messages.
 */
class ResultMessage
{
    /**
     * Constructor.
     *
     * @param ManagerInterface $messageManager
     * @param Config $config
     */
    public function __construct(
        private readonly ManagerInterface $messageManager,
        private readonly Config $config
    ) {
    }

    /**
     * Shows the outcome of a check run as admin messages.
     *
     * @param RevalidationResult $result
     * @return void
     */
    public function add(RevalidationResult $result): void
    {
        if ($result->checked() > 0) {
            $this->messageManager->addSuccessMessage(__(
                'Numbers checked: %1. Valid: %2, invalid: %3, unconfirmed: %4, failed: %5.',
                $result->checked(),
                $result->valid,
                $result->invalid,
                $result->unknown,
                $result->failed
            ));
        }
        if ($result->stoppedBy !== null) {
            $this->messageManager->addErrorMessage(__('Checks stopped: %1', $result->stoppedBy));
        }
    }

    /**
     * Says what happens to the numbers left due after a run: the cron job, or nothing if it is off.
     *
     * @param int $left
     * @return void
     */
    public function addRemaining(int $left): void
    {
        if ($left <= 0) {
            return;
        }
        if ($this->config->isAutoRevalidationEnabled()) {
            $this->messageManager->addNoticeMessage(__(
                '%1 numbers left. They will be checked in the background, a batch every 15 minutes.',
                $left
            ));

            return;
        }
        $this->messageManager->addWarningMessage(__(
            '%1 numbers left. Background checks are off: run the check again for the next batch.',
            $left
        ));
    }
}
