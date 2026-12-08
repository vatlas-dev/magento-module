<?php

declare(strict_types=1);

namespace Vatlas\VatLookup\Model;

use Magento\Store\Model\Store;
use Psr\Log\LoggerInterface;
use Vatlas\VatLookup\Api\Data\CompanyInterface;
use Vatlas\VatLookup\Api\LookupServiceInterface;
use Vatlas\VatLookup\Exception\ApiException;
use Vatlas\VatLookup\Exception\AuthenticationException;
use Vatlas\VatLookup\Exception\InvalidVatNumberException;
use Vatlas\VatLookup\Exception\NotRegisteredException;
use Vatlas\VatLookup\Exception\QuotaExceededException;

/**
 * Checks tracked VAT numbers again, without the cache.
 *
 * Used by the cron job, the admin buttons and the revalidate command. Each check updates
 * the registry through LookupService. A wrong key or a spent quota stops the run: the
 * remaining numbers would fail the same way.
 *
 * Tracked numbers belong to the whole shop, so checks use the default configuration,
 * whatever store the cron job, the admin or the command runs in.
 */
class Revalidator
{
    /**
     * Numbers the admin checks at once while waiting for the page. Each check can take up to
     * the configured timeout, and the request must end before the web server gives up on it.
     */
    public const MAX_CHECKS_WHILE_WAITING = 10;

    private const STORE_ID = Store::DEFAULT_STORE_ID;

    /**
     * Constructor.
     *
     * @param LookupServiceInterface $lookupService
     * @param VatNumberRegistry $registry
     * @param Config $config
     * @param LoggerInterface $logger
     */
    public function __construct(
        private readonly LookupServiceInterface $lookupService,
        private readonly VatNumberRegistry $registry,
        private readonly Config $config,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * Checks the numbers that are due, at most $limit of them.
     *
     * @param int|null $limit
     * @return RevalidationResult
     */
    public function runDue(?int $limit = null): RevalidationResult
    {
        return $this->check($this->registry->getDue($limit ?? $this->config->getRevalidateBatchSize()));
    }

    /**
     * Checks these numbers now, skipping the cache.
     *
     * @param string[] $vatNumbers
     * @return RevalidationResult
     */
    public function check(array $vatNumbers): RevalidationResult
    {
        $result = new RevalidationResult();
        if (!$this->lookupService->isAvailable(self::STORE_ID)) {
            $result->stoppedBy = (string) __('vatlas is disabled or has no API key.');

            return $result;
        }

        foreach ($vatNumbers as $vatNumber) {
            try {
                $company = $this->lookupService->refresh($vatNumber, self::STORE_ID);
                match ($company->getStatus()) {
                    CompanyInterface::STATUS_ACTIVE => $result->valid++,
                    CompanyInterface::STATUS_UNKNOWN => $result->unknown++,
                    default => $result->invalid++,
                };
            } catch (NotRegisteredException | InvalidVatNumberException) {
                $result->invalid++;
            } catch (AuthenticationException $e) {
                $result->failed++;
                $result->stoppedBy = (string) __('vatlas refused the API key.');
                $this->logger->warning('vatlas: revalidation stopped: ' . $e->getMessage());
                break;
            } catch (QuotaExceededException $e) {
                $result->failed++;
                $result->stoppedBy = (string) __('The vatlas lookup quota is used up.');
                $this->logger->warning('vatlas: revalidation stopped: ' . $e->getMessage());
                break;
            } catch (ApiException) {
                $result->failed++;
            }
        }

        return $result;
    }
}
