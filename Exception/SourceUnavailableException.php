<?php

declare(strict_types=1);

namespace Vatlas\VatLookup\Exception;

/**
 * No registry answered (VIES or a national service is down), or the request did not reach vatlas. Worth retrying later.
 */
class SourceUnavailableException extends ApiException
{
}
