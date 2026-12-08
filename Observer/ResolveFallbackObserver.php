<?php

declare(strict_types=1);

namespace Vatlas\VatLookup\Observer;

use Magento\Framework\DataObject;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Psr\Log\LoggerInterface;
use Throwable;
use Vatlas\VatLookup\Api\LookupServiceInterface;
use Vatlas\VatLookup\Exception\NotRegisteredException;
use Vatlas\VatLookup\Model\Config;
use Vatlas\VatLookup\Model\VatNumber;

/**
 * Answers the vat_number_resolve_fallback event.
 *
 * Another module dispatches it when it cannot check a number itself: a country it does
 * not cover, or VIES down. We look the number up and write what we find into the
 * transport object. The caller decides what to do with it. This never throws: a
 * fallback must not break the flow that asked for it.
 */
class ResolveFallbackObserver implements ObserverInterface
{
    public const EVENT_NAME = 'vat_number_resolve_fallback';
    public const SOURCE = 'vatlas';

    /**
     * Constructor.
     *
     * @param LookupServiceInterface $lookupService
     * @param Config $config
     * @param VatNumber $vatNumber
     * @param LoggerInterface $logger
     */
    public function __construct(
        private readonly LookupServiceInterface $lookupService,
        private readonly Config $config,
        private readonly VatNumber $vatNumber,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * @inheritdoc
     */
    public function execute(Observer $observer): void
    {
        $event = $observer->getEvent();
        $transport = $event->getData('transport');
        if (!$transport instanceof DataObject || $transport->getData('resolved')) {
            return;
        }

        $storeId = $event->getData('store_id') !== null ? (int) $event->getData('store_id') : null;
        if (!$this->config->answerFallbackRequests($storeId) || !$this->lookupService->isAvailable($storeId)) {
            return;
        }

        $number = $this->vatNumber->withPrefix(
            (string) $event->getData('country_code'),
            (string) $event->getData('vat_number')
        );
        if ($number === '') {
            return;
        }

        try {
            $company = $this->lookupService->lookup($number, $storeId);
        } catch (NotRegisteredException) {
            $transport->addData(['source' => self::SOURCE, 'status' => 'not_registered']);

            return;
        } catch (Throwable $e) {
            $this->logger->warning('vatlas: fallback lookup failed: ' . $e->getMessage(), [
                'vat_number' => $number,
                'reason' => $event->getData('reason'),
            ]);

            return;
        }

        $transport->addData([
            'resolved' => true,
            'source' => self::SOURCE,
            'status' => $company->getStatus(),
            'name' => $company->getName(),
            'legal_form' => $company->getLegalForm(),
            'address' => $company->getFormattedAddress(),
            'street' => $company->getStreet(),
            'postcode' => $company->getPostalCode(),
            'city' => $company->getCity(),
            'address_country' => $company->getAddressCountry(),
            'registry' => $company->getSource(),
            'proof' => $company->getProofValue(),
        ]);
    }
}
