<?php

declare(strict_types=1);

namespace Vatlas\VatLookup\Block\Adminhtml\System\Config;

use Magento\Config\Block\System\Config\Form\Field;
use Magento\Framework\Data\Form\Element\AbstractElement;

/**
 * "Test API key" button under the key field.
 */
class TestKeyButton extends Field
{
    /**
     * @var string
     */
    protected $_template = 'Vatlas_VatLookup::system/config/test-key.phtml';

    /**
     * @inheritdoc
     */
    public function render(AbstractElement $element): string
    {
        $element->unsScope()->unsCanUseWebsiteValue()->unsCanUseDefaultValue();

        return parent::render($element);
    }

    /**
     * URL of the key test action, for the scope the configuration form shows.
     *
     * @return string
     */
    public function getTestUrl(): string
    {
        return $this->getUrl('vatlas/key/test', array_filter([
            'website' => (int) $this->getRequest()->getParam('website') ?: null,
            'store' => (int) $this->getRequest()->getParam('store') ?: null,
        ]));
    }

    /**
     * @inheritdoc
     */
    protected function _getElementHtml(AbstractElement $element): string
    {
        return $this->_toHtml();
    }
}
