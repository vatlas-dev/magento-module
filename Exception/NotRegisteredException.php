<?php

declare(strict_types=1);

namespace Vatlas\VatLookup\Exception;

/**
 * A registry says this VAT number is not registered, or vatlas found no company for it.
 */
class NotRegisteredException extends ApiException
{
}
