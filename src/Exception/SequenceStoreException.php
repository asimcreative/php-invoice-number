<?php

declare(strict_types=1);

namespace AsimCreative\InvoiceNumber\Exception;

use RuntimeException;

/**
 * Thrown when a sequence store cannot hand out the next value.
 */
final class SequenceStoreException extends RuntimeException implements InvoiceNumberException
{
}
