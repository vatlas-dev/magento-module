<?php

declare(strict_types=1);

namespace Vatlas\VatLookup\Block;

use Magento\Framework\View\Element\Template;
use Magento\Framework\View\Element\Template\Context;
use Vatlas\VatLookup\Model\Config;

/**
 * Loads the "Check" button script on the storefront pages with VAT number fields, when the feature is on.
 */
class VatCheckInit extends Template
{
    /**
     * @var string
     */
    protected $_template = 'Vatlas_VatLookup::vat-check-init.phtml';

    /**
     * Constructor.
     *
     * @param Context $context
     * @param Config $config
     * @param array $data
     */
    public function __construct(
        Context $context,
        private readonly Config $config,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    /**
     * URL of the storefront check endpoint.
     *
     * @return string
     */
    public function getCheckUrl(): string
    {
        return $this->getUrl('vatlas/check');
    }

    /**
     * @inheritdoc
     */
    protected function _toHtml(): string
    {
        $storeId = (int) $this->_storeManager->getStore()->getId();
        if (!$this->config->showFrontendCheck($storeId) || !$this->config->isAvailable($storeId)) {
            return '';
        }

        return parent::_toHtml();
    }
}
