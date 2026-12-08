<?php

declare(strict_types=1);

namespace Vatlas\VatLookup\Controller\Adminhtml\Vatnumber;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\Result\Redirect;
use Vatlas\VatLookup\Model\Adminhtml\Selection;
use Vatlas\VatLookup\Model\VatNumberRegistry;

/**
 * Stops tracking the selected numbers. They come back if a customer uses them again.
 */
class MassDelete extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'Vatlas_VatLookup::vat_numbers';

    /**
     * Constructor.
     *
     * @param Context $context
     * @param Selection $selection
     * @param VatNumberRegistry $registry
     */
    public function __construct(
        Context $context,
        private readonly Selection $selection,
        private readonly VatNumberRegistry $registry
    ) {
        parent::__construct($context);
    }

    /**
     * @inheritdoc
     */
    public function execute(): Redirect
    {
        $deleted = $this->registry->delete($this->selection->getIds());
        $this->messageManager->addSuccessMessage(__('%1 VAT numbers removed.', $deleted));

        return $this->resultRedirectFactory->create()->setPath('*/*/index');
    }
}
