<?php

declare(strict_types=1);

namespace Vatlas\VatLookup\Controller\Adminhtml\Vatnumber;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\Result\Redirect;
use Vatlas\VatLookup\Model\Adminhtml\ResultMessage;
use Vatlas\VatLookup\Model\Revalidator;

/**
 * Checks one number again, from the order view.
 */
class Check extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'Vatlas_VatLookup::vat_numbers';

    /**
     * Constructor.
     *
     * @param Context $context
     * @param Revalidator $revalidator
     * @param ResultMessage $resultMessage
     */
    public function __construct(
        Context $context,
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
        $vatNumber = trim((string) $this->getRequest()->getParam('vat_number'));
        if ($vatNumber !== '') {
            $this->resultMessage->add($this->revalidator->check([$vatNumber]));
        }

        return $this->resultRedirectFactory->create()->setRefererOrBaseUrl();
    }
}
