<?php

declare(strict_types=1);

namespace Vatlas\VatLookup\Exception;

use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Phrase;

/**
 * An error answered by the vatlas API, or no answer at all.
 *
 * The error code is the API's `error.code` (INVALID_SECRET_KEY, SOURCE_UNAVAILABLE...),
 * NETWORK_ERROR when the request did not reach the API, or UNEXPECTED_RESPONSE. The message is the API's own,
 * in English.
 */
class ApiException extends LocalizedException
{
    public const NETWORK_ERROR = 'NETWORK_ERROR';

    /**
     * A success status without the company data a lookup answer has.
     */
    public const UNEXPECTED_RESPONSE = 'UNEXPECTED_RESPONSE';

    /**
     * Constructor.
     *
     * @param string $message
     * @param string $errorCode
     * @param int $httpStatus
     * @param \Exception|null $previous
     */
    public function __construct(
        string $message,
        private readonly string $errorCode,
        private readonly int $httpStatus = 0,
        ?\Exception $previous = null
    ) {
        parent::__construct(new Phrase($message), $previous, $httpStatus);
    }

    /**
     * The vatlas error code, such as VAT_NOT_REGISTERED.
     *
     * @return string
     */
    public function getErrorCode(): string
    {
        return $this->errorCode;
    }

    /**
     * HTTP status of the answer, 0 for a network error.
     *
     * @return int
     */
    public function getHttpStatus(): int
    {
        return $this->httpStatus;
    }
}
