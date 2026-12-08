<?php

declare(strict_types=1);

namespace Vatlas\VatLookup\Api;

use Vatlas\VatLookup\Api\Data\CompanyInterface;
use Vatlas\VatLookup\Exception\ApiException;
use Vatlas\VatLookup\Exception\NotRegisteredException;

interface LookupServiceInterface
{
    /**
     * Find the company behind a VAT number.
     *
     * The number needs its country prefix and can contain spaces, dots or dashes: "FR 40 303 265 045" works. Answers
     * are cached, see the "Keep answers for" setting.
     *
     * @param string $vatNumber
     * @param int|null $storeId
     * @return CompanyInterface
     * @throws NotRegisteredException when no registry knows the number
     * @throws ApiException for any other failure, see the subclasses
     */
    public function lookup(string $vatNumber, ?int $storeId = null): CompanyInterface;

    /**
     * Same as lookup(), but always asks the API. The answer replaces the cached one.
     *
     * @param string $vatNumber
     * @param int|null $storeId
     * @return CompanyInterface
     * @throws NotRegisteredException when no registry knows the number
     * @throws ApiException for any other failure, see the subclasses
     */
    public function refresh(string $vatNumber, ?int $storeId = null): CompanyInterface;

    /**
     * Whether the module is enabled and has an API key for this store.
     *
     * @param int|null $storeId
     * @return bool
     */
    public function isAvailable(?int $storeId = null): bool;
}
