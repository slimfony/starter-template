<?php

declare(strict_types=1);

namespace App\Tests;

use PHPUnit\Framework\TestCase;

/**
 * A README code block that follows a line naming a file of this repository ("`config/routes.php`:") shows that file's
 * real code: the block must appear in the file as it is, so the README cannot drift from the code.
 */
final class ReadmeTest extends TestCase
{
    public function testTheCodeTheReadmeShowsIsTheCodeInTheRepository(): void
    {
        $root = __DIR__ . '/..';
        $readme = (string) file_get_contents($root . '/README.md');
        preg_match_all('/^`([\w\/.-]+)`:\n\n```\w*\n(.*?)^```$/ms', $readme, $samples, \PREG_SET_ORDER);
        self::assertNotSame([], $samples);

        foreach ($samples as [, $file, $code]) {
            self::assertFileExists($root . '/' . $file);
            self::assertStringContainsString($code, (string) file_get_contents($root . '/' . $file), 'README sample of ' . $file);
        }
    }
}
