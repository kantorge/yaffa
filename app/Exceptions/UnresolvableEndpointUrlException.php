<?php

namespace App\Exceptions;

/**
 * The URL's host has no address, so it can be neither verified as public nor pinned.
 */
class UnresolvableEndpointUrlException extends UnsafeEndpointUrlException
{
}
