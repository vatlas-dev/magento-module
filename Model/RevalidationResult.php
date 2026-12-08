<?php

declare(strict_types=1);

namespace Vatlas\VatLookup\Model;

/**
 * Counts of one revalidation run.
 */
class RevalidationResult
{
    /**
     * @var int
     */
    public int $valid = 0;
    /**
     * @var int
     */
    public int $invalid = 0;
    /**
     * Found, but a register could not say whether the VAT number is active.
     *
     * @var int
     */
    public int $unknown = 0;
    /**
     * @var int
     */
    public int $failed = 0;

    /**
     * Why the run stopped early, or null if every number was tried.
     *
     * @var string|null
     */
    public ?string $stoppedBy = null;

    /**
     * How many numbers were checked.
     *
     * @return int
     */
    public function checked(): int
    {
        return $this->valid + $this->invalid + $this->unknown + $this->failed;
    }
}
