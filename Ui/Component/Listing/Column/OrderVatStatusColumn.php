<?php

declare(strict_types=1);

namespace Vatlas\VatLookup\Ui\Component\Listing\Column;

use Magento\Framework\Escaper;
use Magento\Framework\View\Element\UiComponent\ContextInterface;
use Magento\Framework\View\Element\UiComponentFactory;
use Magento\Ui\Component\Listing\Columns\Column;
use Vatlas\VatLookup\Model\OrderVatNumbers;
use Vatlas\VatLookup\Model\VatNumberStatus;

/**
 * "VAT Number" column of the order grid: the billing VAT number and its last known status.
 *
 * Read when the grid page renders, so it is always current, but it cannot be sorted
 * or filtered.
 */
class OrderVatStatusColumn extends Column
{
    /**
     * Constructor.
     *
     * @param ContextInterface $context
     * @param UiComponentFactory $uiComponentFactory
     * @param OrderVatNumbers $orderVatNumbers
     * @param StatusBadge $badge
     * @param Escaper $escaper
     * @param array $components
     * @param array $data
     */
    public function __construct(
        ContextInterface $context,
        UiComponentFactory $uiComponentFactory,
        private readonly OrderVatNumbers $orderVatNumbers,
        private readonly StatusBadge $badge,
        private readonly Escaper $escaper,
        array $components = [],
        array $data = []
    ) {
        parent::__construct($context, $uiComponentFactory, $components, $data);
    }

    /**
     * @inheritdoc
     */
    public function prepareDataSource(array $dataSource): array
    {
        $items = $dataSource['data']['items'] ?? [];
        $found = $this->orderVatNumbers->forOrders(array_map(
            static fn (array $item): int => (int) ($item['entity_id'] ?? 0),
            $items
        ));

        $name = $this->getData('name');
        foreach ($items as $i => $item) {
            $entry = $found[(int) ($item['entity_id'] ?? 0)] ?? null;
            $dataSource['data']['items'][$i][$name] = $entry === null ? '' : sprintf(
                '%s<br>%s',
                $this->escaper->escapeHtml($entry['vat_number']),
                $this->badge->render((string) ($entry['row']['status'] ?? VatNumberStatus::PENDING))
            );
        }

        return $dataSource;
    }
}
