<?php

declare(strict_types=1);

namespace Vatlas\VatLookup\Controller\Adminhtml\Key;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Store\Model\ScopeInterface;
use Vatlas\VatLookup\Exception\ApiException;
use Vatlas\VatLookup\Model\Client\ApiClient;
use Vatlas\VatLookup\Model\Config;

/**
 * Checks the key and URL typed in the configuration form, before or after they are saved.
 *
 * A key left as "******" is the one saved for the scope the form shows: default, website or
 * store view. It is only sent to the URL saved for that scope. Uses GET /v1/audit, which
 * does not count against the quota.
 */
class Test extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'Vatlas_VatLookup::config';

    /**
     * What an obscure field holds when the saved value was not changed.
     */
    private const UNCHANGED_SECRET = '******';

    /**
     * Constructor.
     *
     * @param Context $context
     * @param JsonFactory $jsonFactory
     * @param ApiClient $client
     * @param Config $config
     */
    public function __construct(
        Context $context,
        private readonly JsonFactory $jsonFactory,
        private readonly ApiClient $client,
        private readonly Config $config
    ) {
        parent::__construct($context);
    }

    /**
     * @inheritdoc
     */
    public function execute(): Json
    {
        [$scopeType, $scopeId] = $this->scope();
        $savedUrl = $this->config->getScopedApiUrl($scopeType, $scopeId);
        $url = $this->getRequest()->getParam('api_url');
        $url = $url === null ? $savedUrl : $this->config->normaliseApiUrl((string) $url);

        $key = trim((string) $this->getRequest()->getParam('api_key'));
        if ($key === '' || $key === self::UNCHANGED_SECRET) {
            // The saved key only goes to the saved URL: a URL typed but not saved yet could
            // send it anywhere, without leaving a trace in the configuration.
            if ($url !== $savedUrl) {
                return $this->jsonFactory->create()->setData([
                    'success' => false,
                    'message' => (string) __('Type the API key again to test it with another URL.'),
                ]);
            }
            $key = $this->config->getScopedApiKey($scopeType, $scopeId);
        }

        try {
            $response = $this->client->checkKey($key, $url, $this->config->getScopedTimeout($scopeType, $scopeId));
        } catch (ApiException $e) {
            return $this->jsonFactory->create()->setData(['success' => false, 'message' => $e->getMessage()]);
        }

        $remaining = $response->getQuotaRemaining();
        $limit = $response->getQuotaLimit();
        $message = $remaining !== null && $limit !== null
            ? __('The key works. %1 of %2 lookups left this month.', $remaining, $limit)
            : __('The key works.');

        return $this->jsonFactory->create()->setData(['success' => true, 'message' => (string) $message]);
    }

    /**
     * Scope of the configuration form the button is on, from its "website" and "store" parameters.
     *
     * @return array{string,int|null}
     */
    private function scope(): array
    {
        $store = (int) $this->getRequest()->getParam('store');
        if ($store > 0) {
            return [ScopeInterface::SCOPE_STORES, $store];
        }
        $website = (int) $this->getRequest()->getParam('website');
        if ($website > 0) {
            return [ScopeInterface::SCOPE_WEBSITES, $website];
        }

        return [ScopeConfigInterface::SCOPE_TYPE_DEFAULT, null];
    }
}
