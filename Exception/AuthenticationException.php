<?php

declare(strict_types=1);

namespace Vatlas\VatLookup\Exception;

/**
 * The API key is missing, malformed, unknown or revoked.
 */
class AuthenticationException extends ApiException
{
}
