<?php

declare(strict_types=1);

namespace Waynestate\Advisor\Tests\Site;

use PHPUnit\Framework\TestCase;
use Waynestate\Advisor\Advisor;

/**
 * One source, the Advisor::VERSION constant, is checked against the two places
 * a person types the version (the Status line in docs/index.md and the top
 * released heading in CHANGELOG.md), so a release cannot ship with a stale docs line.
 */
final class DocsCurrentReleaseTest extends TestCase
{
    /** docs/index.md's Status line names the running version. */
    public function testDocsIndexNamesTheRunningVersion(): void
    {
        $root = dirname(__DIR__, 2);
        $index = (string) file_get_contents($root . '/docs/index.md');

        $this->assertNotFalse(
            preg_match('/^Current release (\d+\.\d+\.\d+)\./m', $index, $matches),
            'docs/index.md has no "Current release X.Y.Z." line in its Status section.',
        );

        $this->assertSame(
            Advisor::VERSION,
            $matches[1],
            'docs/index.md says Current release ' . $matches[1] . ' but Advisor::VERSION is ' . Advisor::VERSION . '; update the Status line when you bump the version.',
        );
    }

    /** CHANGELOG.md's top released heading matches the running version. */
    public function testChangelogTopReleaseMatchesTheRunningVersion(): void
    {
        $root = dirname(__DIR__, 2);
        $changelog = (string) file_get_contents($root . '/CHANGELOG.md');

        $this->assertNotFalse(
            preg_match('/^## \[(\d+\.\d+\.\d+)\]/m', $changelog, $matches),
            'CHANGELOG.md has no "## [X.Y.Z]" released heading.',
        );

        $this->assertSame(
            Advisor::VERSION,
            $matches[1],
            'CHANGELOG.md tops out at ' . $matches[1] . ' but Advisor::VERSION is ' . Advisor::VERSION . '; the top released heading must match the running version.',
        );
    }
}
