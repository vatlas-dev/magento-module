<?php

declare(strict_types=1);

namespace Vatlas\VatLookup\Controller\Adminhtml\Vatnumber;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\Result\Redirect;
use Vatlas\VatLookup\Model\Adminhtml\ResultMessage;
use Vatlas\VatLookup\Model\Adminhtml\Selection;
use Vatlas\VatLookup\Model\Revalidator;
use Vatlas\VatLookup\Model\VatNumberRegistry;

/**
 * "Check now" mass action: checks the selected numbers while the admin waits, the first
 * few of them for a large selection. The rest become due for the cron job.
 */
class MassCheck extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'Vatlas_VatLookup::vat_numbers';

    /**
     * Constructor.
     *
     * @param Context $context
     * @param Selection $selection
     * @param VatNumberRegistry $registry
     * @param Revalidator $revalidator
     * @param ResultMessage $resultMessage
     */
    public function __construct(
        Context $context,
        private readonly Selection $selection,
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
        $ids = $this->selection->getIds();
        $now = array_slice($ids, 0, Revalidator::MAX_CHECKS_WHILE_WAITING);
        $later = array_slice($ids, Revalidator::MAX_CHECKS_WHILE_WAITING);

        $this->resultMessage->add($this->revalidator->check($this->registry->getNumbersByIds($now)));
        $this->resultMessage->addRemaining($this->registry->markDue($later));

        return $this->resultRedirectFactory->create()->setPath('*/*/index');
    }
}
