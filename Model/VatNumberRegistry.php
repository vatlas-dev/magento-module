<?php

declare(strict_types=1);

namespace Vatlas\VatLookup\Model;

use Magento\Framework\Stdlib\DateTime\DateTime;
use Vatlas\VatLookup\Api\Data\CompanyInterface;
use Vatlas\VatLookup\Model\ResourceModel\VatNumber as VatNumberResource;

/**
 * The VAT numbers the shop tracks, with the result of their last check.
 *
 * Orders and customer addresses add numbers. Every real call to the API then updates the
 * row of its number: the admin grid, the order grid and the background revalidation all
 * read from here. Numbers are stored as sent to vatlas, with their country prefix and
 * without punctuation.
 *
 * The record* methods add the number when $track is true, and otherwise only update a
 * number already tracked.
 */
class VatNumberRegistry
{
    /**
     * Wait after a failed check: one hour, doubling with each failure, at most a day.
     */
    private const RETRY_FIRST_SECONDS = 3600;
    private const RETRY_MAX_SECONDS = 86400;

    /**
     * last_error of a malformed number: "Check all again" leaves these out.
     */
    public const MALFORMED = 'INVALID_VAT_FORMAT';

    /**
     * Constructor.
     *
     * @param VatNumberResource $resource
     * @param Config $config
     * @param DateTime $dateTime
     * @param VatNumber $vatNumber
     * @param VatNumberStatus $statuses
     */
    public function __construct(
        private readonly VatNumberResource $resource,
        private readonly Config $config,
        private readonly DateTime $dateTime,
        private readonly VatNumber $vatNumber,
        private readonly VatNumberStatus $statuses
    ) {
    }

    /**
     * Adds a number to check in the background. Does nothing if it is already tracked.
     *
     * @param string $vatNumber
     * @return void
     */
    public function track(string $vatNumber): void
    {
        $vatNumber = $this->key($vatNumber);
        if ($vatNumber === null) {
            return;
        }
        $now = $this->now();
        $this->resource->insertIfNew([
            'vat_number' => $vatNumber,
            'status' => VatNumberStatus::PENDING,
            'next_check_at' => $now,
            'created_at' => $now,
        ]);
    }

    /**
     * Records a successful lookup.
     *
     * @param string $vatNumber
     * @param CompanyInterface $company
     * @param bool $track
     * @return void
     */
    public function recordCompany(string $vatNumber, CompanyInterface $company, bool $track = true): void
    {
        $this->save($vatNumber, [
            'status' => $this->statuses->fromCompany($company),
            'company_name' => $company->getName(),
            'company_address' => $company->getFormattedAddress() ?: null,
            'registry' => $company->getSource(),
            'proof' => $company->getProofValue(),
        ], $track, true);
    }

    /**
     * Unknown to every register. Checked again later: a new company can take time to show up.
     *
     * @param string $vatNumber
     * @param bool $track
     * @return void
     */
    public function recordNotRegistered(string $vatNumber, bool $track = true): void
    {
        $this->save($vatNumber, $this->invalid(), $track, true);
    }

    /**
     * Malformed: wrong length, unknown prefix or bad checksum. Never checked again.
     *
     * @param string $vatNumber
     * @param bool $track
     * @return void
     */
    public function recordMalformed(string $vatNumber, bool $track = true): void
    {
        $this->save($vatNumber, ['last_error' => self::MALFORMED] + $this->invalid(), $track, false);
    }

    /**
     * The check did not get an answer. The last known status is kept.
     *
     * @param string $vatNumber
     * @param string $errorCode
     * @param bool $track
     * @return void
     */
    public function recordFailure(string $vatNumber, string $errorCode, bool $track = true): void
    {
        $vatNumber = $this->key($vatNumber);
        if ($vatNumber === null) {
            return;
        }
        $this->resource->recordFailure(
            $vatNumber,
            substr($errorCode, 0, 64),
            $this->now(),
            self::RETRY_FIRST_SECONDS,
            self::RETRY_MAX_SECONDS,
            $track
        );
    }

    /**
     * Registry rows of these numbers, keyed by number.
     *
     * @param string[] $vatNumbers
     * @return array<string,array<string,mixed>> rows keyed by VAT number
     */
    public function getByNumbers(array $vatNumbers): array
    {
        return $this->resource->getByNumbers(
            array_values(array_unique(array_filter(array_map([$this, 'key'], $vatNumbers))))
        );
    }

    /**
     * VAT numbers of these rows.
     *
     * @param int[] $ids
     * @return string[]
     */
    public function getNumbersByIds(array $ids): array
    {
        return $this->resource->getNumbersByIds(array_map('intval', $ids));
    }

    /**
     * Numbers whose next check is due, oldest first.
     *
     * @param int $limit
     * @return string[]
     */
    public function getDue(int $limit): array
    {
        return $this->resource->getDue($this->now(), $limit);
    }

    /**
     * How many numbers are due for a check.
     *
     * @return int
     */
    public function countDue(): int
    {
        return $this->resource->countDue($this->now());
    }

    /**
     * Makes every tracked number due now, for the background revalidation.
     *
     * Malformed numbers are left out: they cannot become valid. Select them to check them anyway.
     *
     * @return int
     */
    public function markAllDue(): int
    {
        return $this->resource->markDue($this->now(), null, self::MALFORMED);
    }

    /**
     * Makes these rows due now, for the background revalidation.
     *
     * @param int[] $ids
     * @return int
     */
    public function markDue(array $ids): int
    {
        return $this->resource->markDue($this->now(), array_map('intval', $ids));
    }

    /**
     * Stops tracking these rows.
     *
     * @param int[] $ids
     * @return int
     */
    public function delete(array $ids): int
    {
        return $this->resource->deleteByIds(array_map('intval', $ids));
    }

    /**
     * Columns of a number no register knows.
     *
     * @return array<string,null|string>
     */
    private function invalid(): array
    {
        return [
            'status' => VatNumberStatus::INVALID,
            'company_name' => null,
            'company_address' => null,
            'registry' => null,
            'proof' => null,
        ];
    }

    /**
     * Writes the answer of a check.
     *
     * @param string $vatNumber
     * @param array $data
     * @param bool $track add the number if it is not tracked yet
     * @param bool $checkAgain schedule the next check after the configured delay
     * @return void
     */
    private function save(string $vatNumber, array $data, bool $track, bool $checkAgain): void
    {
        $vatNumber = $this->key($vatNumber);
        if ($vatNumber === null) {
            return;
        }
        $days = $checkAgain ? $this->config->getRevalidateAfterDays() : 0;
        $data += [
            'last_error' => null,
            'failures' => 0,
            'last_checked_at' => $this->now(),
            'next_check_at' => $days > 0 ? $this->now($days * 86400) : null,
        ];

        if (!$track) {
            $this->resource->updateNumber($vatNumber, $data);

            return;
        }
        $this->resource->upsert(
            ['vat_number' => $vatNumber, 'created_at' => $this->now()] + $data,
            array_keys($data)
        );
    }

    /**
     * The stored form of a number, or null if it cannot be stored.
     *
     * @param string $vatNumber
     * @return string|null
     */
    private function key(string $vatNumber): ?string
    {
        $vatNumber = $this->vatNumber->normalise($vatNumber);

        return $this->vatNumber->isStorable($vatNumber) ? $vatNumber : null;
    }

    /**
     * Current time, UTC, in the database format.
     *
     * @param int $offsetSeconds
     * @return string
     */
    private function now(int $offsetSeconds = 0): string
    {
        return $this->dateTime->gmtDate('Y-m-d H:i:s', $this->dateTime->gmtTimestamp() + $offsetSeconds);
    }
}
