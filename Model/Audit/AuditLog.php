<?php

declare(strict_types=1);

namespace Vatlas\VatLookup\Model\Audit;

use Magento\Framework\Stdlib\DateTime\DateTime;
use Psr\Log\LoggerInterface;
use Throwable;
use Vatlas\VatLookup\Exception\ApiException;
use Vatlas\VatLookup\Model\Config;
use Vatlas\VatLookup\Model\ResourceModel\AuditLog as AuditLogResource;
use Vatlas\VatLookup\Model\VatNumber;

/**
 * Records each answer vatlas gives to a lookup made by this shop.
 *
 * Only answers are recorded: a call that never reached vatlas (network error, no key) has
 * nothing to keep. Recording never costs the caller its answer: a failure is logged and dropped.
 */
class AuditLog
{
    /**
     * Constructor.
     *
     * @param AuditLogResource $resource
     * @param Config $config
     * @param DateTime $dateTime
     * @param LoggerInterface $logger
     */
    public function __construct(
        private readonly AuditLogResource $resource,
        private readonly Config $config,
        private readonly DateTime $dateTime,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * Records one answer.
     *
     * @param string $vatNumber the number as sent to vatlas
     * @param int $status HTTP status
     * @param array $body decoded body
     * @param string $rawBody body as received
     * @param int|null $storeId
     * @return void
     */
    public function record(string $vatNumber, int $status, array $body, string $rawBody, ?int $storeId): void
    {
        if (!$this->config->isAuditEnabled()) {
            return;
        }

        $data = is_array($body['data'] ?? null) ? $body['data'] : [];
        $meta = is_array($body['meta'] ?? null) ? $body['meta'] : [];
        $error = is_array($body['error'] ?? null) ? $body['error'] : [];
        $proof = $meta['proof'] ?? null;
        if (is_array($proof)) {
            $proof = $proof['value'] ?? null;
        }
        $errorCode = $error['code'] ?? null;
        if ($errorCode === null && ($status < 200 || $status >= 300)) {
            $errorCode = 'HTTP_' . $status;
        } elseif ($errorCode === null && $data === []) {
            // A success status without company data: the lookup failed, it found nothing.
            $errorCode = ApiException::UNEXPECTED_RESPONSE;
        }

        try {
            $this->resource->add([
                'vat_number' => mb_substr($vatNumber, 0, VatNumber::MAX_LENGTH),
                'created_at' => $this->dateTime->gmtDate(),
                'http_status' => $status,
                'error_code' => $this->text($errorCode, 64),
                'company_name' => $this->text($data['name'] ?? null, 255),
                'registry' => $this->text($meta['source'] ?? null, 32),
                'registry_date' => $this->text($meta['sourceDate'] ?? null, 32),
                'proof' => $this->text($proof, 64),
                'store_id' => $storeId,
                'response' => $rawBody,
            ]);
        } catch (Throwable $e) {
            $this->logger->error('vatlas: could not record an answer in the audit trail: ' . $e->getMessage());
        }
    }

    /**
     * A scalar as a string cut to the column length, or null.
     *
     * @param mixed $value
     * @param int $length
     * @return string|null
     */
    private function text(mixed $value, int $length): ?string
    {
        return is_scalar($value) && (string) $value !== '' ? mb_substr((string) $value, 0, $length) : null;
    }
}
