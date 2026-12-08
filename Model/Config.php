<?php

declare(strict_types=1);

namespace Vatlas\VatLookup\Model;

use Magento\Framework\App\Area;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\State;
use Magento\Framework\Exception\LocalizedException;
use Magento\Store\Model\ScopeInterface;
use Magento\Store\Model\Store;

/**
 * The module's settings.
 *
 * Store-scoped getters take a store ID. Without one, they read the store the request runs
 * in on the storefront and in the APIs, and the default scope in the admin, in cron jobs
 * and on the command line: there, Magento's "current store" is the default store view,
 * not the store the work is for.
 */
class Config
{
    public const XML_ENABLED = 'vatlas/general/enabled';
    public const XML_API_KEY = 'vatlas/general/api_key';
    public const XML_API_URL = 'vatlas/general/api_url';
    public const XML_TIMEOUT = 'vatlas/general/timeout';
    public const XML_PREFER_PROOF = 'vatlas/general/prefer_proof';
    public const XML_CACHE_TTL_HOURS = 'vatlas/general/cache_ttl_hours';
    public const XML_NATIVE_VALIDATION = 'vatlas/features/native_validation';
    public const XML_FALLBACK_RESOLVER = 'vatlas/features/fallback_resolver';
    public const XML_FRONTEND_CHECK = 'vatlas/features/frontend_check';
    public const XML_FRONTEND_CHECKS_PER_HOUR = 'vatlas/features/frontend_checks_per_hour';
    public const XML_AUTO_REVALIDATE = 'vatlas/revalidation/enabled';
    public const XML_REVALIDATE_AFTER_DAYS = 'vatlas/revalidation/after_days';
    public const XML_REVALIDATE_BATCH_SIZE = 'vatlas/revalidation/batch_size';
    public const XML_AUDIT_ENABLED = 'vatlas/audit/enabled';
    public const XML_AUDIT_KEEP_DAYS = 'vatlas/audit/keep_days';

    public const DEFAULT_CONSOLE_URL = 'https://console.vatlas.dev';

    public const DEFAULT_API_URL = 'https://api.vatlas.dev';

    /**
     * Constructor.
     *
     * @param ScopeConfigInterface $scopeConfig
     * @param State $appState
     */
    public function __construct(
        private readonly ScopeConfigInterface $scopeConfig,
        private readonly State $appState
    ) {
    }

    /**
     * Whether the module is on.
     *
     * @param int|null $storeId
     * @return bool
     */
    public function isEnabled(?int $storeId = null): bool
    {
        return $this->flag(self::XML_ENABLED, $storeId);
    }

    /**
     * Whether the module is on and has an API key for this store.
     *
     * @param int|null $storeId
     * @return bool
     */
    public function isAvailable(?int $storeId = null): bool
    {
        return $this->isEnabled($storeId) && $this->getApiKey($storeId) !== '';
    }

    /**
     * API key. The backend model declared in config.xml decrypts it when the configuration is read.
     *
     * @param int|null $storeId
     * @return string
     */
    public function getApiKey(?int $storeId = null): string
    {
        return $this->getScopedApiKey(ScopeInterface::SCOPE_STORE, $this->storeId($storeId));
    }

    /**
     * API key saved for a scope of the configuration form: default, a website or a store view.
     *
     * @param string $scopeType
     * @param int|null $scopeId
     * @return string
     */
    public function getScopedApiKey(string $scopeType, ?int $scopeId): string
    {
        return trim((string) $this->scopeConfig->getValue(self::XML_API_KEY, $scopeType, $scopeId));
    }

    /**
     * API base URL, without trailing slash.
     *
     * @param int|null $storeId
     * @return string
     */
    public function getApiUrl(?int $storeId = null): string
    {
        return $this->getScopedApiUrl(ScopeInterface::SCOPE_STORE, $this->storeId($storeId));
    }

    /**
     * API base URL saved for a scope of the configuration form, without trailing slash.
     *
     * @param string $scopeType
     * @param int|null $scopeId
     * @return string
     */
    public function getScopedApiUrl(string $scopeType, ?int $scopeId): string
    {
        return $this->normaliseApiUrl((string) $this->scopeConfig->getValue(self::XML_API_URL, $scopeType, $scopeId));
    }

    /**
     * An API URL as typed, trimmed and without trailing slash. Empty gives the default URL.
     *
     * @param string $url
     * @return string
     */
    public function normaliseApiUrl(string $url): string
    {
        $url = trim($url);

        return rtrim($url !== '' ? $url : self::DEFAULT_API_URL, '/');
    }

    /**
     * Request timeout in seconds.
     *
     * @param int|null $storeId
     * @return int
     */
    public function getTimeout(?int $storeId = null): int
    {
        return max(1, (int) $this->value(self::XML_TIMEOUT, $storeId));
    }

    /**
     * Request timeout saved for a scope of the configuration form, in seconds.
     *
     * @param string $scopeType
     * @param int|null $scopeId
     * @return int
     */
    public function getScopedTimeout(string $scopeType, ?int $scopeId): int
    {
        return max(1, (int) $this->scopeConfig->getValue(self::XML_TIMEOUT, $scopeType, $scopeId));
    }

    /**
     * Whether to ask VIES first for a consultation number.
     *
     * @param int|null $storeId
     * @return bool
     */
    public function preferProof(?int $storeId = null): bool
    {
        return $this->flag(self::XML_PREFER_PROOF, $storeId);
    }

    /**
     * How long answers stay in the cache.
     *
     * @param int|null $storeId
     * @return int
     */
    public function getCacheTtlSeconds(?int $storeId = null): int
    {
        return max(0, (int) $this->value(self::XML_CACHE_TTL_HOURS, $storeId)) * 3600;
    }

    /**
     * Whether vatlas replaces Magento's VIES check.
     *
     * @param int|null $storeId
     * @return bool
     */
    public function useForNativeValidation(?int $storeId = null): bool
    {
        return $this->flag(self::XML_NATIVE_VALIDATION, $storeId);
    }

    /**
     * Whether to answer the fallback event of other modules.
     *
     * @param int|null $storeId
     * @return bool
     */
    public function answerFallbackRequests(?int $storeId = null): bool
    {
        return $this->flag(self::XML_FALLBACK_RESOLVER, $storeId);
    }

    /**
     * Whether the storefront shows the check button.
     *
     * @param int|null $storeId
     * @return bool
     */
    public function showFrontendCheck(?int $storeId = null): bool
    {
        return $this->flag(self::XML_FRONTEND_CHECK, $storeId);
    }

    /**
     * Storefront checks allowed per visitor and hour.
     *
     * @param int|null $storeId
     * @return int
     */
    public function getFrontendChecksPerHour(?int $storeId = null): int
    {
        return max(1, (int) $this->value(self::XML_FRONTEND_CHECKS_PER_HOUR, $storeId));
    }

    /**
     * Background revalidation runs for the whole shop, so these read the default scope.
     *
     * @return bool
     */
    public function isAutoRevalidationEnabled(): bool
    {
        return $this->scopeConfig->isSetFlag(self::XML_AUTO_REVALIDATE);
    }

    /**
     * Days before a checked number is checked again. 0 means never.
     *
     * @return int
     */
    public function getRevalidateAfterDays(): int
    {
        return max(0, (int) $this->scopeConfig->getValue(self::XML_REVALIDATE_AFTER_DAYS));
    }

    /**
     * Numbers checked per cron run.
     *
     * @return int
     */
    public function getRevalidateBatchSize(): int
    {
        return max(1, (int) $this->scopeConfig->getValue(self::XML_REVALIDATE_BATCH_SIZE));
    }

    /**
     * Whether Magento records the answers to its lookups. One setting for the whole shop.
     *
     * @return bool
     */
    public function isAuditEnabled(): bool
    {
        return $this->scopeConfig->isSetFlag(self::XML_AUDIT_ENABLED);
    }

    /**
     * Days the audit trail keeps an answer. 0 means forever.
     *
     * @return int
     */
    public function getAuditKeepDays(): int
    {
        return max(0, (int) $this->scopeConfig->getValue(self::XML_AUDIT_KEEP_DAYS));
    }

    /**
     * The vatlas console, or null for a self-hosted API whose console we do not know.
     *
     * @param int|null $storeId
     * @return string|null
     */
    public function getConsoleUrl(?int $storeId = null): ?string
    {
        return $this->getApiUrl($storeId) === self::DEFAULT_API_URL ? self::DEFAULT_CONSOLE_URL : null;
    }

    /**
     * Store-scoped Yes/No setting.
     *
     * @param string $path
     * @param int|null $storeId
     * @return bool
     */
    private function flag(string $path, ?int $storeId): bool
    {
        return $this->scopeConfig->isSetFlag($path, ScopeInterface::SCOPE_STORE, $this->storeId($storeId));
    }

    /**
     * Store-scoped setting.
     *
     * @param string $path
     * @param int|null $storeId
     * @return mixed
     */
    private function value(string $path, ?int $storeId): mixed
    {
        return $this->scopeConfig->getValue($path, ScopeInterface::SCOPE_STORE, $this->storeId($storeId));
    }

    /**
     * The store to read.
     *
     * The one given, else the current store on the storefront and in the APIs, else the
     * default scope (store 0) in the admin, in cron jobs and on the command line.
     *
     * @param int|null $storeId
     * @return int|null null for the current store
     */
    private function storeId(?int $storeId): ?int
    {
        if ($storeId !== null) {
            return $storeId;
        }
        try {
            $area = $this->appState->getAreaCode();
        } catch (LocalizedException) {
            // No area: a command line run.
            return Store::DEFAULT_STORE_ID;
        }

        return in_array($area, [Area::AREA_ADMINHTML, Area::AREA_CRONTAB], true) ? Store::DEFAULT_STORE_ID : null;
    }
}
