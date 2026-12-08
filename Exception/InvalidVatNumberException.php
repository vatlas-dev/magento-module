<?php

declare(strict_types=1);

namespace Vatlas\VatLookup\Exception;

/**
 * The VAT number is malformed: wrong length, unknown country prefix or bad checksum. No registry was asked.
 */
class InvalidVatNumberException extends ApiException
{
}
