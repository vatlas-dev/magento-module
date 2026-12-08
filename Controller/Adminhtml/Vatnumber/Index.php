<?php

declare(strict_types=1);

namespace Vatlas\VatLookup\Controller\Adminhtml\Vatnumber;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\View\Result\Page;
use Magento\Framework\View\Result\PageFactory;

class Index extends Action implements HttpGetActionInterface
{
    public const ADMIN_RESOURCE = 'Vatlas_VatLookup::vat_numbers';

    /**
     * Constructor.
     *
     * @param Context $context
     * @param PageFactory $pageFactory
     */
    public function __construct(Context $context, private readonly PageFactory $pageFactory)
    {
        parent::__construct($context);
    }

    /**
     * @inheritdoc
     */
    public function execute(): Page
    {
        $page = $this->pageFactory->create();
        $page->setActiveMenu('Vatlas_VatLookup::vat_numbers');
        $page->getConfig()->getTitle()->prepend(__('VAT Numbers'));

        return $page;
    }
}
