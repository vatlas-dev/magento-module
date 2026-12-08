<?php

declare(strict_types=1);

namespace Vatlas\VatLookup\Plugin\Customer;

use Magento\Customer\Model\Vat;
use Magento\Framework\DataObject;
use Magento\Framework\Stdlib\DateTime\DateTime;
use Psr\Log\LoggerInterface;
use Vatlas\VatLookup\Api\Data\CompanyInterface;
use Vatlas\VatLookup\Api\LookupServiceInterface;
use Vatlas\VatLookup\Exception\ApiException;
use Vatlas\VatLookup\Exception\InvalidVatNumberException;
use Vatlas\VatLookup\Exception\NotRegisteredException;
use Vatlas\VatLookup\Model\Config;
use Vatlas\VatLookup\Model\VatNumber;

/**
 * Sends Magento's own VAT checks to vatlas instead of the VIES SOAP service.
 *
 * Magento calls Vat::checkVatNumber() when it assigns customer groups from the VAT number:
 * on address save, at checkout ("Validate on Each Transaction") and from the admin
 * "Validate VAT Number" buttons. The result keeps Magento's format, so group assignment
 * and the vat_request_* fields on quote and order addresses work as before.
 *
 * Magento does not pass the store to the check. Config then reads the customer's store
 * view on the storefront, and the default scope in the admin.
 */
class VatCheckPlugin
{
    /**
     * Constructor.
     *
     * @param LookupServiceInterface $lookupService
     * @param Config $config
     * @param VatNumber $vatNumber
     * @param DateTime $dateTime
     * @param LoggerInterface $logger
     */
    public function __construct(
        private readonly LookupServiceInterface $lookupService,
        private readonly Config $config,
        private readonly VatNumber $vatNumber,
        private readonly DateTime $dateTime,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * Answers Magento's VAT check with vatlas.
     *
     * @param Vat $subject
     * @param callable $proceed
     * @param mixed $countryCode
     * @param mixed $vatNumber
     * @param mixed $requesterCountryCode
     * @param mixed $requesterVatNumber
     * @return DataObject
     * @SuppressWarnings(PHPMD.UnusedFormalParameter)
     */
    public function aroundCheckVatNumber(
        Vat $subject,
        callable $proceed,
        $countryCode,
        $vatNumber,
        $requesterCountryCode = '',
        $requesterVatNumber = ''
    ): DataObject {
        $ours = is_string($countryCode) && is_string($vatNumber) && trim($vatNumber) !== ''
            && $this->config->useForNativeValidation()
            && $this->lookupService->isAvailable();
        if (!$ours) {
            return $proceed($countryCode, $vatNumber, $requesterCountryCode, $requesterVatNumber);
        }

        $result = new DataObject([
            'is_valid' => false,
            'request_date' => '',
            'request_identifier' => '',
            'request_success' => false,
            'request_message' => __('Error during VAT Number verification.'),
        ]);

        try {
            $company = $this->lookupService->lookup($this->vatNumber->withPrefix($countryCode, $vatNumber));
        } catch (InvalidVatNumberException | NotRegisteredException) {
            return $result->addData([
                'request_success' => true,
                'request_date' => $this->dateTime->gmtDate(),
                'request_message' => __('Please enter a valid VAT number.'),
            ]);
        } catch (ApiException $e) {
            $this->logger->warning('vatlas: VAT number check failed: ' . $e->getMessage(), [
                'code' => $e->getErrorCode(),
                'country' => $countryCode,
            ]);

            return $result;
        }

        return $result->addData($this->fromCompany($company));
    }

    /**
     * A lookup answer as Magento's check result.
     *
     * @param CompanyInterface $company
     * @return array<string,mixed>
     */
    private function fromCompany(CompanyInterface $company): array
    {
        // When vatlas answered, not the date of the register data: VIES also gives the date of the check.
        $data = [
            'request_date' => $company->getCheckedAt() ?? $this->dateTime->gmtDate(),
            'request_identifier' => (string) $company->getProofValue(),
        ];

        // "unknown" means a registry knows the company but not whether its VAT number is
        // active (the German Peppol directory, for example). Reporting it as a failed check
        // keeps the customer out of both the valid and the invalid group.
        if ($company->getStatus() === CompanyInterface::STATUS_UNKNOWN) {
            return $data + ['request_message' => __('The VAT number status could not be confirmed.')];
        }

        return $data + [
            'request_success' => true,
            'is_valid' => $company->isActive(),
            'request_message' => $company->isActive()
                ? __('VAT Number is valid.')
                : __('Please enter a valid VAT number.'),
        ];
    }
}
