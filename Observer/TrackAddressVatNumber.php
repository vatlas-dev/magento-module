<?php

declare(strict_types=1);

namespace Vatlas\VatLookup\Observer;

use Magento\Customer\Model\Address;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Psr\Log\LoggerInterface;
use Throwable;
use Vatlas\VatLookup\Api\LookupServiceInterface;
use Vatlas\VatLookup\Model\VatNumber;
use Vatlas\VatLookup\Model\VatNumberRegistry;

/**
 * Adds the VAT number of a saved customer address to the registry.
 */
class TrackAddressVatNumber implements ObserverInterface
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
        $address = $observer->getEvent()->getData('customer_address');
        if (!$address instanceof Address || trim((string) $address->getVatId()) === '') {
            return;
        }
        if (!$this->lookupService->isAvailable()) {
            return;
        }

        try {
            $this->registry->track(
                $this->vatNumber->withPrefix((string) $address->getCountryId(), (string) $address->getVatId())
            );
        } catch (Throwable $e) {
            $this->logger->error('vatlas: could not track the VAT number of an address: ' . $e->getMessage());
        }
    }
}
