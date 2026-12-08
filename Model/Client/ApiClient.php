<?php

declare(strict_types=1);

namespace Vatlas\VatLookup\Model\Client;

use Magento\Framework\HTTP\ClientFactory;
use Magento\Framework\Serialize\Serializer\Json;
use Throwable;
use Vatlas\VatLookup\Exception\ApiException;
use Vatlas\VatLookup\Exception\AuthenticationException;
use Vatlas\VatLookup\Exception\InvalidVatNumberException;
use Vatlas\VatLookup\Exception\NotRegisteredException;
use Vatlas\VatLookup\Exception\QuotaExceededException;
use Vatlas\VatLookup\Exception\SourceUnavailableException;
use Vatlas\VatLookup\Model\Audit\AuditLog;
use Vatlas\VatLookup\Model\Config;

/**
 * Thin HTTP client for the vatlas API. No caching here, see LookupService.
 *
 * Every answer to a lookup goes to the audit trail kept in Magento.
 */
class ApiClient
{
    private const USER_AGENT = 'vatlas-magento-module';

    /**
     * API error codes and the exception each one becomes. Codes not listed give an ApiException.
     */
    private const ERRORS = [
        'INVALID_VAT_FORMAT' => InvalidVatNumberException::class,
        'VAT_NOT_REGISTERED' => NotRegisteredException::class,
        'COMPANY_NOT_FOUND' => NotRegisteredException::class,
        'MISSING_SECRET_KEY' => AuthenticationException::class,
        'INVALID_SECRET_KEY' => AuthenticationException::class,
        'QUOTA_EXCEEDED' => QuotaExceededException::class,
        'SOURCE_UNAVAILABLE' => SourceUnavailableException::class,
        'PROOF_UNAVAILABLE' => SourceUnavailableException::class,
    ];

    /**
     * HTTP statuses and the exception each one becomes, for answers without a known error code
     * (a proxy or a gateway in front of the API, for example).
     */
    private const STATUSES = [
        401 => AuthenticationException::class,
        403 => AuthenticationException::class,
        429 => QuotaExceededException::class,
    ];

    /**
     * Constructor.
     *
     * @param ClientFactory $clientFactory
     * @param Config $config
     * @param Json $json
     * @param AuditLog $auditLog
     */
    public function __construct(
        private readonly ClientFactory $clientFactory,
        private readonly Config $config,
        private readonly Json $json,
        private readonly AuditLog $auditLog
    ) {
    }

    /**
     * GET /v1/lookup/{vatNumber}. Costs one lookup when it answers 200 or 404.
     *
     * @param string $vatNumber
     * @param bool $preferProof
     * @param int|null $storeId
     * @return Response
     * @throws ApiException
     */
    public function lookup(string $vatNumber, bool $preferProof, ?int $storeId = null): Response
    {
        $query = $preferProof ? '?prefer=proof' : '';

        return $this->get(
            $this->config->getApiUrl($storeId) . '/v1/lookup/' . rawurlencode($vatNumber) . $query,
            $this->config->getApiKey($storeId),
            $this->config->getTimeout($storeId),
            $storeId,
            $vatNumber
        );
    }

    /**
     * GET /v1/audit?limit=1 with this key and URL. Free: it checks the key and returns the quota headers.
     *
     * @param string $apiKey
     * @param string $apiUrl base URL, without trailing slash
     * @param int $timeout seconds
     * @return Response
     * @throws ApiException
     */
    public function checkKey(string $apiKey, string $apiUrl, int $timeout): Response
    {
        return $this->get($apiUrl . '/v1/audit?limit=1', $apiKey, $timeout, null);
    }

    /**
     * Sends a GET request and maps errors to exceptions.
     *
     * @param string $url
     * @param string $apiKey
     * @param int $timeout seconds
     * @param int|null $storeId
     * @param string|null $auditVatNumber records the answer in the audit trail when set
     * @return Response
     * @throws ApiException
     */
    private function get(
        string $url,
        string $apiKey,
        int $timeout,
        ?int $storeId,
        ?string $auditVatNumber = null
    ): Response {
        if ($apiKey === '') {
            throw new AuthenticationException('No vatlas API key is configured.', 'MISSING_SECRET_KEY');
        }

        $client = $this->clientFactory->create();
        $client->setTimeout(max(1, $timeout));
        $client->setHeaders([
            'Authorization' => 'Bearer ' . $apiKey,
            'Accept' => 'application/json',
            'User-Agent' => self::USER_AGENT,
        ]);

        try {
            $client->get($url);
        } catch (Throwable $e) {
            throw new SourceUnavailableException(
                'Could not reach the vatlas API: ' . $e->getMessage(),
                ApiException::NETWORK_ERROR,
                0,
                $e instanceof \Exception ? $e : null
            );
        }

        $status = (int) $client->getStatus();
        $rawBody = (string) $client->getBody();
        $body = $this->decode($rawBody);
        if ($auditVatNumber !== null) {
            $this->auditLog->record($auditVatNumber, $status, $body, $rawBody, $storeId);
        }

        if ($status >= 200 && $status < 300) {
            return new Response($status, $body, $this->normaliseHeaders($client->getHeaders()));
        }

        throw $this->exceptionFor($status, $body);
    }

    /**
     * Exception for an error answer.
     *
     * @param int $status
     * @param array $body
     * @return ApiException
     */
    private function exceptionFor(int $status, array $body): ApiException
    {
        $error = is_array($body['error'] ?? null) ? $body['error'] : [];
        $code = (string) ($error['code'] ?? 'HTTP_' . $status);
        $message = (string) ($error['message'] ?? sprintf('The vatlas API answered HTTP %d.', $status));

        // A 5xx without the usual error body (proxy, maintenance page) is still worth a retry.
        $class = self::ERRORS[$code]
            ?? self::STATUSES[$status]
            ?? ($status >= 500 ? SourceUnavailableException::class : ApiException::class);

        return new $class($message, $code, $status);
    }

    /**
     * Decodes a JSON body.
     *
     * @param string $body
     * @return array<string,mixed>
     */
    private function decode(string $body): array
    {
        if ($body === '') {
            return [];
        }
        try {
            $decoded = $this->json->unserialize($body);
        } catch (Throwable) {
            return [];
        }

        return is_array($decoded) ? $decoded : [];
    }

    /**
     * Response headers with lower-cased names.
     *
     * @param array<mixed> $headers
     * @return array<string,string>
     */
    private function normaliseHeaders(array $headers): array
    {
        $normalised = [];
        foreach ($headers as $name => $value) {
            $normalised[strtolower((string) $name)] = is_array($value) ? (string) end($value) : (string) $value;
        }

        return $normalised;
    }
}
