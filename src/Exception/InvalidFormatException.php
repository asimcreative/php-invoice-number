<?php

declare(strict_types=1);

namespace AsimCreative\InvoiceNumber\Exception;

use InvalidArgumentException;

/**
 * Thrown when a number format is malformed, uses an unknown token variant,
 * or references a context value that was not supplied.
 */
final class InvalidFormatException extends InvalidArgumentException implements InvoiceNumberException
{
}
