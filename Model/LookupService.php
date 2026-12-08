<?php

declare(strict_types=1);

namespace Vatlas\VatLookup\Model;

use Magento\Framework\Serialize\Serializer\Json;
use Magento\Framework\Stdlib\DateTime\DateTime;
use Magento\Store\Model\Store;
use Psr\Log\LoggerInterface;
use Throwable;
use Vatlas\VatLookup\Api\Data\CompanyInterface;
use Vatlas\VatLookup\Api\Data\CompanyInterfaceFactory;
use Vatlas\VatLookup\Api\LookupServiceInterface;
use Vatlas\VatLookup\Exception\ApiException;
use Vatlas\VatLookup\Exception\InvalidVatNumberException;
use Vatlas\VatLookup\Exception\NotRegisteredException;
use Vatlas\VatLookup\Model\Cache\Type as CacheType;
use Vatlas\VatLookup\Model\Client\ApiClient;

/**
 * Looks numbers up and caches the answers.
 *
 * Both "found" and "not registered" answers are cached: each one costs a lookup.
 * Errors are not, so a VIES outage does not stick. Every real call also updates the
 * VAT number registry. With $trackNewNumbers off (the storefront button), it only
 * updates numbers already tracked, so visitors cannot fill the registry.
 *
 * The registry belongs to the whole shop and is revalidated with the default configuration.
 * A store view set to another API URL (a test or self-hosted server) does not write its
 * answers there: it only adds the numbers it sees, to be checked with the default URL.
 *
 * The cache type is reached through Magento's cache frontend pool, which skips reads
 * and writes when the type is turned off in Cache Management.
 */
class LookupService implements LookupServiceInterface
{
    private const CACHE_PREFIX = 'vatlas_lookup_';

    /**
     * Constructor.
     *
     * @param ApiClient $client
     * @param Config $config
     * @param CacheType $cache
     * @param Json $json
     * @param VatNumberRegistry $registry
     * @param LoggerInterface $logger
     * @param VatNumber $vatNumber
     * @param CompanyInterfaceFactory $companyFactory
     * @param DateTime $dateTime
     * @param bool $trackNewNumbers
     */
    public function __construct(
        private readonly ApiClient $client,
        private readonly Config $config,
        private readonly CacheType $cache,
        private readonly Json $json,
        private readonly VatNumberRegistry $registry,
        private readonly LoggerInterface $logger,
        private readonly VatNumber $vatNumber,
        private readonly CompanyInterfaceFactory $companyFactory,
        private readonly DateTime $dateTime,
        private readonly bool $trackNewNumbers = true
    ) {
    }

    /**
     * @inheritdoc
     */
    public function lookup(string $vatNumber, ?int $storeId = null): CompanyInterface
    {
        return $this->fetch($vatNumber, $storeId, true);
    }

    /**
     * @inheritdoc
     */
    public function refresh(string $vatNumber, ?int $storeId = null): CompanyInterface
    {
        return $this->fetch($vatNumber, $storeId, false);
    }

    /**
     * Looks a number up, from the cache when allowed, and records the answer.
     *
     * @param string $vatNumber
     * @param int|null $storeId
     * @param bool $readCache
     * @return CompanyInterface
     */
    private function fetch(string $vatNumber, ?int $storeId, bool $readCache): CompanyInterface
    {
        $vatNumber = $this->vatNumber->normalise($vatNumber);
        $preferProof = $this->config->preferProof($storeId);
        $cacheKey = self::CACHE_PREFIX
            . sha1($vatNumber . '|' . (int) $preferProof . '|' . $this->config->getApiUrl($storeId));

        $cached = $readCache ? $this->load($cacheKey) : null;
        if ($cached !== null) {
            return $this->fromCache($cached, $vatNumber);
        }

        $track = $this->trackNewNumbers;
        $shared = $this->writesRegistry($storeId);
        try {
            $body = $this->client->lookup($vatNumber, $preferProof, $storeId)->getBody();
        } catch (NotRegisteredException $e) {
            $entry = ['found' => false, 'code' => $e->getErrorCode(), 'message' => $e->getMessage()];
            $this->save($cacheKey, $entry, $storeId);
            $this->record($shared, $vatNumber, fn () => $this->registry->recordNotRegistered($vatNumber, $track));
            throw $e;
        } catch (InvalidVatNumberException $e) {
            $this->record($shared, $vatNumber, fn () => $this->registry->recordMalformed($vatNumber, $track));
            throw $e;
        } catch (ApiException $e) {
            $this->record(
                $shared,
                $vatNumber,
                fn () => $this->registry->recordFailure($vatNumber, $e->getErrorCode(), $track)
            );
            throw $e;
        }

        $data = is_array($body['data'] ?? null) ? $body['data'] : null;
        if ($data === null) {
            $this->record(
                $shared,
                $vatNumber,
                fn () => $this->registry->recordFailure($vatNumber, ApiException::UNEXPECTED_RESPONSE, $track)
            );
            throw new ApiException(
                'The vatlas API answered without company data.',
                ApiException::UNEXPECTED_RESPONSE,
                200
            );
        }
        $meta = is_array($body['meta'] ?? null) ? $body['meta'] : [];
        $checkedAt = $this->dateTime->gmtDate();
        $entry = ['found' => true, 'data' => $data, 'meta' => $meta, 'checked_at' => $checkedAt];
        $this->save($cacheKey, $entry, $storeId);

        $company = $this->company($data, $meta, $checkedAt);
        $this->record($shared, $vatNumber, fn () => $this->registry->recordCompany($vatNumber, $company, $track));

        return $company;
    }

    /**
     * @inheritdoc
     */
    public function isAvailable(?int $storeId = null): bool
    {
        return $this->config->isAvailable($storeId);
    }

    /**
     * Rebuilds an answer, or its exception, from a cache entry.
     *
     * @param array $entry
     * @param string $vatNumber
     * @return CompanyInterface
     */
    private function fromCache(array $entry, string $vatNumber): CompanyInterface
    {
        if (empty($entry['found'])) {
            throw new NotRegisteredException(
                (string) ($entry['message'] ?? sprintf('%s is not registered.', $vatNumber)),
                (string) ($entry['code'] ?? 'VAT_NOT_REGISTERED'),
                404
            );
        }

        return $this->company(
            (array) ($entry['data'] ?? []),
            (array) ($entry['meta'] ?? []),
            isset($entry['checked_at']) ? (string) $entry['checked_at'] : null
        );
    }

    /**
     * Builds the company of an answer.
     *
     * @param array $data
     * @param array $meta
     * @param string|null $checkedAt
     * @return CompanyInterface
     */
    private function company(array $data, array $meta, ?string $checkedAt): CompanyInterface
    {
        return $this->companyFactory->create(['data' => $data, 'meta' => $meta, 'checkedAt' => $checkedAt]);
    }

    /**
     * Whether answers for this store go to the registry.
     *
     * Only those from the API URL the registry is revalidated with, the default scope's, do.
     *
     * @param int|null $storeId
     * @return bool
     */
    private function writesRegistry(?int $storeId): bool
    {
        return $this->config->getApiUrl($storeId) === $this->config->getApiUrl(Store::DEFAULT_STORE_ID);
    }

    /**
     * Writes an answer to the registry. Never costs the caller its answer.
     *
     * An answer from another API URL than the registry's only tracks the number.
     *
     * @param bool $shared whether the answer may update the registry
     * @param string $vatNumber
     * @param callable $write
     * @return void
     */
    private function record(bool $shared, string $vatNumber, callable $write): void
    {
        try {
            if ($shared) {
                $write();
            } elseif ($this->trackNewNumbers) {
                $this->registry->track($vatNumber);
            }
        } catch (Throwable $e) {
            $this->logger->error('vatlas: could not record a VAT number check: ' . $e->getMessage());
        }
    }

    /**
     * Reads a cache entry.
     *
     * @param string $key
     * @return array<string,mixed>|null
     */
    private function load(string $key): ?array
    {
        $raw = $this->cache->load($key);
        if (!is_string($raw) || $raw === '') {
            return null;
        }
        try {
            $entry = $this->json->unserialize($raw);
        } catch (Throwable) {
            return null;
        }

        return is_array($entry) ? $entry : null;
    }

    /**
     * Writes a cache entry for the configured time.
     *
     * @param string $key
     * @param array $entry
     * @param int|null $storeId
     * @return void
     */
    private function save(string $key, array $entry, ?int $storeId): void
    {
        $ttl = $this->config->getCacheTtlSeconds($storeId);
        if ($ttl > 0) {
            $this->cache->save($this->json->serialize($entry), $key, [], $ttl);
        }
    }
}
