<?php

declare(strict_types=1);

namespace Vatlas\VatLookup\Model\Client;

/**
 * A successful answer from the API: decoded body and the quota headers.
 */
class Response
{
    /**
     * Constructor.
     *
     * @param int $status
     * @param array $body
     * @param array $headers
     */
    public function __construct(
        private readonly int $status,
        private readonly array $body,
        private readonly array $headers = []
    ) {
    }

    /**
     * HTTP status.
     *
     * @return int
     */
    public function getStatus(): int
    {
        return $this->status;
    }

    /**
     * Decoded JSON body.
     *
     * @return array<string,mixed>
     */
    public function getBody(): array
    {
        return $this->body;
    }

    /**
     * A response header, by name in any case.
     *
     * @param string $name
     * @return string|null
     */
    public function getHeader(string $name): ?string
    {
        return $this->headers[strtolower($name)] ?? null;
    }

    /**
     * Monthly lookup quota.
     *
     * @return int|null
     */
    public function getQuotaLimit(): ?int
    {
        return $this->intHeader('x-ratelimit-limit');
    }

    /**
     * Lookups left this month.
     *
     * @return int|null
     */
    public function getQuotaRemaining(): ?int
    {
        return $this->intHeader('x-ratelimit-remaining');
    }

    /**
     * Unix timestamp of the next quota reset.
     *
     * @return int|null
     */
    public function getQuotaReset(): ?int
    {
        return $this->intHeader('x-ratelimit-reset');
    }

    /**
     * A header as an integer, or null.
     *
     * @param string $name
     * @return int|null
     */
    private function intHeader(string $name): ?int
    {
        $value = $this->getHeader($name);

        return $value !== null && is_numeric($value) ? (int) $value : null;
    }
}
