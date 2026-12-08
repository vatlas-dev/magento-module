<?php

declare(strict_types=1);

namespace Vatlas\VatLookup\Observer;

use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\Sales\Api\Data\OrderInterface;
use Psr\Log\LoggerInterface;
use Throwable;
use Vatlas\VatLookup\Api\LookupServiceInterface;
use Vatlas\VatLookup\Model\VatNumber;
use Vatlas\VatLookup\Model\VatNumberRegistry;

/**
 * Adds the billing VAT number of each new order to the registry, so the background
 * revalidation checks it even when nothing checked it at checkout.
 *
 * Listens to checkout_submit_all_after, which comes once the orders are saved: an order
 * that fails to save leaves no number behind. Multishipping passes several orders.
 */
class TrackOrderVatNumber implements ObserverInterface
{
    /**
     * Constructor.
     *
     * @param VatNumberRegistry $registry
     * @param VatNumber $vatNumber
     * @param LookupServiceInterface $lookupService
     * @param LoggerInterface $logger
     */
    public function __construct(
        private readonly VatNumberRegistry $registry,
        private readonly VatNumber $vatNumber,
        private readonly LookupServiceInterface $lookupService,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * @inheritdoc
     */
    public function execute(Observer $observer): void
    {
        $event = $observer->getEvent();
        $orders = $event->getData('orders') ?: [$event->getData('order')];
        foreach ($orders as $order) {
            if ($order instanceof OrderInterface) {
                $this->track($order);
            }
        }
    }

    /**
     * Tracks the billing VAT number of one order.
     *
     * @param OrderInterface $order
     * @return void
     */
    private function track(OrderInterface $order): void
    {
        if (!$this->lookupService->isAvailable((int) $order->getStoreId())) {
            return;
        }
        $address = $order->getBillingAddress();
        if ($address === null || trim((string) $address->getVatId()) === '') {
            return;
        }

        try {
            $this->registry->track(
                $this->vatNumber->withPrefix((string) $address->getCountryId(), (string) $address->getVatId())
            );
        } catch (Throwable $e) {
            $this->logger->error('vatlas: could not track the VAT number of an order: ' . $e->getMessage());
        }
    }
}
