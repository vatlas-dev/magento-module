<?php

declare(strict_types=1);

namespace Vatlas\VatLookup\Model\Adminhtml;

use Magento\Framework\View\Element\UiComponent\DataProvider\CollectionFactory;
use Magento\Ui\Component\MassAction\Filter;

/**
 * Reads the rows picked in the VAT numbers grid, "select all" with filters included.
 */
class Selection
{
    private const DATA_SOURCE = 'vatlas_vat_number_listing_data_source';

    /**
     * Constructor.
     *
     * @param Filter $filter
     * @param CollectionFactory $collectionFactory
     */
    public function __construct(
        private readonly Filter $filter,
        private readonly CollectionFactory $collectionFactory
    ) {
    }

    /**
     * Row IDs picked in the grid mass action.
     *
     * @return int[]
     */
    public function getIds(): array
    {
        $collection = $this->filter->getCollection($this->collectionFactory->getReport(self::DATA_SOURCE));

        return array_map('intval', $collection->getAllIds());
    }
}
