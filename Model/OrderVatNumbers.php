<?php

declare(strict_types=1);

namespace Vatlas\VatLookup\Model;

use Vatlas\VatLookup\Model\ResourceModel\VatNumber as VatNumberResource;

/**
 * Finds the billing VAT number of orders and its status in the registry.
 */
class OrderVatNumbers
{
    /**
     * Constructor.
     *
     * @param VatNumberResource $resource
     * @param VatNumber $vatNumber
     * @param VatNumberRegistry $registry
     */
    public function __construct(
        private readonly VatNumberResource $resource,
        private readonly VatNumber $vatNumber,
        private readonly VatNumberRegistry $registry
    ) {
    }

    /**
     * Billing VAT number of each order, with its registry row.
     *
     * @param int[] $orderIds
     * @return array<int,array{vat_number:string,row:array<string,mixed>|null}> keyed by order ID
     */
    public function forOrders(array $orderIds): array
    {
        $numbers = [];
        foreach ($this->resource->getOrderBillingVatIds(array_map('intval', $orderIds)) as $orderId => $address) {
            $numbers[$orderId] = $this->vatNumber->withPrefix($address['country_id'], $address['vat_id']);
        }
        $rows = $this->registry->getByNumbers(array_values($numbers));

        $result = [];
        foreach ($numbers as $orderId => $number) {
            $result[$orderId] = ['vat_number' => $number, 'row' => $rows[$number] ?? null];
        }

        return $result;
    }
}
