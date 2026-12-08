<?php

declare(strict_types=1);

namespace Vatlas\VatLookup\Model;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\ScopeInterface;
use Vatlas\VatLookup\Api\Data\CompanyInterface;
use Vatlas\VatLookup\Api\LookupServiceInterface;
use Vatlas\VatLookup\Exception\ApiException;
use Vatlas\VatLookup\Exception\InvalidVatNumberException;
use Vatlas\VatLookup\Exception\NotRegisteredException;

/**
 * Answers the "Check" button next to VAT number fields on the storefront.
 *
 * The answer is a plain array for JSON: a status, a message for the customer, and the
 * company to fill the form with. It never says why a check failed: that is for the logs.
 *
 * Checks are limited per session, and per IP address with a higher limit: a script that
 * drops its session cookie still meets the second one. Behind a proxy that hides visitor
 * addresses, the IP limit is shared by every visitor, see Magento's
 * x-forwarded-for setting.
 */
class StorefrontCheck
{
    public const VALID = VatNumberStatus::VALID;
    public const INVALID = VatNumberStatus::INVALID;
    public const UNKNOWN = VatNumberStatus::UNKNOWN;
    public const ERROR = VatNumberStatus::ERROR;

    /**
     * The limit per IP address is this many times the limit per visitor: offices and mobile
     * networks put several visitors behind one address.
     */
    public const VISITORS_PER_IP = 10;

    /**
     * Constructor.
     *
     * @param LookupServiceInterface $lookupService
     * @param Config $config
     * @param RateLimiter $rateLimiter
     * @param VatNumber $vatNumber
     * @param ScopeConfigInterface $scopeConfig
     * @param VatNumberStatus $statuses
     */
    public function __construct(
        private readonly LookupServiceInterface $lookupService,
        private readonly Config $config,
        private readonly RateLimiter $rateLimiter,
        private readonly VatNumber $vatNumber,
        private readonly ScopeConfigInterface $scopeConfig,
        private readonly VatNumberStatus $statuses
    ) {
    }

    /**
     * Checks a number typed by a customer and says what to show them.
     *
     * @param string $vatNumber
     * @param string $countryId
     * @param string $ipAddress
     * @param string $sessionId
     * @param int|null $storeId
     * @return array{status:string,message:string,company:array<string,mixed>|null}
     */
    public function check(
        string $vatNumber,
        string $countryId,
        string $ipAddress,
        string $sessionId,
        ?int $storeId = null
    ): array {
        if (!$this->config->showFrontendCheck($storeId) || !$this->lookupService->isAvailable($storeId)) {
            return $this->answer(self::ERROR, __('VAT numbers cannot be checked on this store.'));
        }
        if (trim($vatNumber) === '') {
            return $this->answer(self::INVALID, __('Enter a VAT number first.'));
        }
        $limit = $this->config->getFrontendChecksPerHour($storeId);
        $limits = array_filter([
            'session:' . $sessionId => $sessionId !== '' ? $limit : 0,
            'ip:' . $ipAddress => $limit * self::VISITORS_PER_IP,
        ]);
        if (!$this->rateLimiter->hit($limits)) {
            return $this->answer(self::ERROR, __('Too many checks. Try again in an hour.'));
        }

        if ($countryId === '') {
            $countryId = (string) $this->scopeConfig->getValue(
                'general/country/default',
                ScopeInterface::SCOPE_STORE,
                $storeId
            );
        }

        try {
            $company = $this->lookupService->lookup($this->vatNumber->withPrefix($countryId, $vatNumber), $storeId);
        } catch (InvalidVatNumberException | NotRegisteredException) {
            return $this->answer(self::INVALID, __('This VAT number is not valid.'));
        } catch (ApiException) {
            return $this->answer(
                self::ERROR,
                __('The VAT number cannot be checked right now. You can still continue.')
            );
        }

        return match ($this->statuses->fromCompany($company)) {
            self::VALID => $this->answer(self::VALID, __('Valid VAT number.'), $company),
            self::UNKNOWN => $this->answer(
                self::UNKNOWN,
                __('This company exists, but its VAT number could not be confirmed.'),
                $company
            ),
            default => $this->answer(self::INVALID, __('This VAT number is no longer active.'), $company),
        };
    }

    /**
     * Builds the JSON answer for the storefront.
     *
     * @param string $status
     * @param \Stringable|string $message
     * @param CompanyInterface|null $company
     * @return array{status:string,message:string,company:array<string,mixed>|null}
     */
    private function answer(string $status, \Stringable|string $message, ?CompanyInterface $company = null): array
    {
        return [
            'status' => $status,
            'message' => (string) $message,
            'company' => $company === null ? null : [
                'name' => $company->getName(),
                'street' => $company->getStreet(),
                'postcode' => $company->getPostalCode(),
                'city' => $company->getCity(),
                'country_id' => $this->countryId($company->getAddressCountry()),
            ],
        ];
    }

    /**
     * The ISO code a country select expects, or null if the register gave something else.
     *
     * @param string|null $country
     * @return string|null
     */
    private function countryId(?string $country): ?string
    {
        $country = strtoupper(trim((string) $country));
        if ($country === 'EL') {
            return 'GR';
        }

        return preg_match('/^[A-Z]{2}$/', $country) === 1 ? $country : null;
    }
}
