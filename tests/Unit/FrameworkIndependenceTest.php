<?php

declare(strict_types=1);

namespace AsimCreative\InvoiceNumber\Tests\Unit;

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

/**
 * The core must stay usable without Laravel: only src/Laravel may touch Illuminate.
 */
final class FrameworkIndependenceTest extends TestCase
{
    public function test_core_classes_do_not_reference_laravel(): void
    {
        $src = realpath(__DIR__.'/../../src');
        $offenders = [];

        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($src, RecursiveDirectoryIterator::SKIP_DOTS));

        /** @var SplFileInfo $file */
        foreach ($files as $file) {
            $relative = str_replace('\\', '/', substr($file->getPathname(), strlen($src) + 1));

            if (str_starts_with($relative, 'Laravel/') || $file->getExtension() !== 'php') {
                continue;
            }

            if (preg_match('/\bIlluminate\\\\/', (string) file_get_contents($file->getPathname())) === 1) {
                $offenders[] = $relative;
            }
        }

        $this->assertSame([], $offenders, 'Core files must not depend on Illuminate.');
    }
}
