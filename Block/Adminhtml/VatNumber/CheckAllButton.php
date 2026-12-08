<?php

declare(strict_types=1);

namespace Vatlas\VatLookup\Block\Adminhtml\VatNumber;

use Magento\Framework\Escaper;
use Magento\Framework\UrlInterface;
use Magento\Framework\View\Element\UiComponent\Control\ButtonProviderInterface;

/**
 * "Check all again" button above the VAT numbers grid.
 */
class CheckAllButton implements ButtonProviderInterface
{
    /**
     * Constructor.
     *
     * @param UrlInterface $urlBuilder
     * @param Escaper $escaper
     */
    public function __construct(
        private readonly UrlInterface $urlBuilder,
        private readonly Escaper $escaper
    ) {
    }

    /**
     * @inheritdoc
     */
    public function getButtonData(): array
    {
        // deleteConfirm is the admin's generic "confirm, then POST" helper; core uses it for
        // actions that delete nothing too. Its message is shown as HTML.
        $message = $this->escaper->escapeHtml(__('Every number will be checked again. Continue?'));

        return [
            'label' => __('Check all again'),
            'class' => 'primary',
            'on_click' => sprintf(
                "deleteConfirm('%s', '%s', {data: {}})",
                $this->escaper->escapeJs($message),
                $this->escaper->escapeJs($this->urlBuilder->getUrl('vatlas/vatnumber/checkAll'))
            ),
            'sort_order' => 10,
        ];
    }
}
