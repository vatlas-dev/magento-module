<?php

declare(strict_types=1);

namespace Vatlas\VatLookup\Controller\Adminhtml\Vatnumber;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\Result\Redirect;
use Vatlas\VatLookup\Model\Adminhtml\ResultMessage;
use Vatlas\VatLookup\Model\Revalidator;
use Vatlas\VatLookup\Model\VatNumberRegistry;

/**
 * "Check all again": every number becomes due. A first few are checked right away, the
 * cron job does the rest.
 */
class CheckAll extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'Vatlas_VatLookup::vat_numbers';

    /**
     * Constructor.
     *
     * @param Context $context
     * @param VatNumberRegistry $registry
     * @param Revalidator $revalidator
     * @param ResultMessage $resultMessage
     */
    public function __construct(
        Context $context,
        private readonly VatNumberRegistry $registry,
        private readonly Revalidator $revalidator,
        private readonly ResultMessage $resultMessage
    ) {
        parent::__construct($context);
    }

    /**
     * @inheritdoc
     */
    public function execute(): Redirect
    {
        $this->registry->markAllDue();
        $this->resultMessage->add($this->revalidator->runDue(Revalidator::MAX_CHECKS_WHILE_WAITING));
        $this->resultMessage->addRemaining($this->registry->countDue());

        return $this->resultRedirectFactory->create()->setPath('*/*/index');
    }
}
