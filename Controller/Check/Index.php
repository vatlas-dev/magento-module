<?php

declare(strict_types=1);

namespace Vatlas\VatLookup\Controller\Check;

use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\HTTP\PhpEnvironment\RemoteAddress;
use Magento\Framework\Session\SessionManagerInterface;
use Magento\Store\Model\StoreManagerInterface;
use Vatlas\VatLookup\Model\StorefrontCheck;

/**
 * POST /vatlas/check: the storefront "Check" button. Needs the form key, like any
 * storefront POST.
 */
class Index implements HttpPostActionInterface
{
    /**
     * Constructor.
     *
     * @param RequestInterface $request
     * @param JsonFactory $jsonFactory
     * @param StorefrontCheck $check
     * @param RemoteAddress $remoteAddress
     * @param StoreManagerInterface $storeManager
     * @param SessionManagerInterface $session
     */
    public function __construct(
        private readonly RequestInterface $request,
        private readonly JsonFactory $jsonFactory,
        private readonly StorefrontCheck $check,
        private readonly RemoteAddress $remoteAddress,
        private readonly StoreManagerInterface $storeManager,
        private readonly SessionManagerInterface $session
    ) {
    }

    /**
     * @inheritdoc
     */
    public function execute(): Json
    {
        $answer = $this->check->check(
            (string) $this->request->getParam('vat_number'),
            strtoupper(trim((string) $this->request->getParam('country_id'))),
            (string) $this->remoteAddress->getRemoteAddress(),
            (string) $this->session->getSessionId(),
            (int) $this->storeManager->getStore()->getId()
        );

        return $this->jsonFactory->create()->setData($answer);
    }
}
