<?php

declare(strict_types=1);

namespace Waynestate\Advisor\Tests\Content;

use FilesystemIterator;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use Waynestate\Advisor\Content\ContentBundle;
use Waynestate\Advisor\Content\Denylist;
use Waynestate\Advisor\Content\Generator;
use Waynestate\Advisor\Support\FixedClock;
use Waynestate\Advisor\Support\Json;
use Waynestate\Advisor\Tests\Support\TempDir;

final class GeneratorTest extends TestCase
{
    use TempDir;

    private string $sources;

    private string $out;

    private string $seed;

    protected function setUp(): void
    {
        $base = $this->tempDir();
        $this->sources = $base . '/stack';
        $this->out = $base . '/data';
        $this->seed = $base . '/seed.json';

        $this->put($this->sources . '/creed/policy/policy.json', (string) json_encode([
            'schema_version' => 1,
            'components' => ['php' => ['versions' => ['8.3' => ['active_until' => '2025-12-31', 'security_until' => '2027-12-31']]]],
            'tools' => ['composer' => ['minimum' => '2.8.0']],
            'rules' => ['eol_grace_days' => 90],
        ]));
        $this->put($this->sources . '/creed/handbook/README.md', "# Handbook\n");
        $this->put($this->sources . '/creed/handbook/code.md', "# Code\r\n\r\n## Style\r\n\r\n- Laravel apps use the laravel preset.\r\n- Every repo has one formatter,\r\n  never two.\r\n- Vue components use script setup.\r\n");
        $this->put($this->sources . '/proctor/composer.json', '{"name":"waynestate/proctor","require":{"php":"^8.3"}}');
        $this->put($this->sources . '/proctor/README.md', "# PROCTOR\n\nZero\u{200B}width and tag\u{E0041} text.\n");
        $this->put($this->sources . '/wayne-ui/contract/markup-contract.json', '{"contract":true}');
        $this->put($this->sources . '/wayne-ui/package.json', '{}');
        $this->put($this->seed, (string) json_encode(['projects' => [
            ['id' => 'proctor', 'name' => 'PROCTOR', 'kind' => 'check', 'tagline' => 'checks an app', 'role' => 'Checks.', 'next_step' => 'Run it.'],
            ['id' => 'wayne-ui', 'name' => 'WayneUI', 'kind' => 'ui', 'tagline' => 'interface', 'role' => 'UI.', 'next_step' => 'Use it.', 'contract' => 'contract/markup-contract.json'],
            ['id' => 'later', 'name' => 'LATER', 'kind' => 'x', 'tagline' => 'later', 'role' => 'Not yet.', 'next_step' => 'Wait.'],
        ]]));
        // The ownership table lives beside the project seed, like in the real repository.
        $this->put($base . '/ownership.json', (string) json_encode(['topics' => [
            ['topic' => 'checks', 'owner' => 'PROCTOR', 'role' => 'Runs the checks.', 'also' => [], 'decision' => 'A test decision'],
        ]]));
        // Hand-written guides live beside the project seed too, one Markdown file per slug.
        $this->put($base . '/guides/connect-to-oracle-on-citadel.md', "# Connect to Oracle on Citadel\n\nSet `ORACLE_USERNAME`.\n");
    }

    private function generator(string $date = '2026-10-28', ?Denylist $denylist = null): Generator
    {
        return new Generator($this->sources, $this->out, $this->seed, new FixedClock($date), $denylist);
    }

    public function testBuildsAVerifiableBundle(): void
    {
        $this->generator()->generate();
        $bundle = new ContentBundle($this->out);

        $this->assertSame([], $bundle->problems());
        $this->assertSame(['proctor', 'wayne-ui', 'later'], $bundle->projectIds());
        $this->assertSame('built', $bundle->project('proctor')['state'] ?? null);
        $this->assertSame('proposed', $bundle->project('later')['state'] ?? null);
        $this->assertSame('waynestate/proctor', $bundle->project('proctor')['package'] ?? null);
        $this->assertSame('^8.3', $bundle->project('proctor')['php'] ?? null);
        $this->assertSame(['readme'], $bundle->docsFor('proctor'));
        $this->assertSame(['contract'], $bundle->docsFor('wayne-ui'));
        $this->assertSame('proctor/README.md', $bundle->source('docs/proctor/readme.md'));
    }

    public function testSourcesAreCleanedOnTheWayIn(): void
    {
        $this->generator()->generate();
        $bundle = new ContentBundle($this->out);

        $readme = (string) $bundle->doc('proctor', 'readme');
        $this->assertStringContainsString('Zerowidth and tag text.', $readme);
        $code = (string) $bundle->handbook('code');
        $this->assertStringNotContainsString("\r", $code);
        $this->assertStringEndsWith("\n", $code);
    }

    public function testExtractsCitableRulesWithTheirLines(): void
    {
        $this->generator()->generate();
        $rules = (new ContentBundle($this->out))->rules();
        $byId = array_column($rules, null, 'id');

        $this->assertSame('handbook/code.md:5', $byId['code-1']['source']);
        $this->assertSame(['laravel-blade', 'laravel-blade-vue', 'laravel-inertia-vue'], $byId['code-1']['applies_to']);
        $this->assertSame('Every repo has one formatter, never two.', $byId['code-2']['text'], 'A wrapped bullet is one rule.');
        $this->assertCount(5, $byId['code-2']['applies_to']);
        $this->assertSame(['raw-php-vue', 'laravel-blade-vue', 'laravel-inertia-vue'], $byId['code-3']['applies_to']);
        $this->assertArrayHasKey('policy-eol_grace_days', $byId);
        $this->assertArrayHasKey('policy-tool-composer', $byId);
    }

    public function testRegeneratingWithNoChangeIsByteIdenticalAndKeepsTheDate(): void
    {
        $this->generator('2026-10-28')->generate();
        $first = (string) file_get_contents($this->out . '/manifest.json');

        $changed = $this->generator('2027-02-02')->generate();

        $this->assertSame([], $changed);
        $this->assertSame($first, (string) file_get_contents($this->out . '/manifest.json'));
    }

    public function testCheckSeesDriftAndGenerateFixesIt(): void
    {
        $this->generator()->generate();
        $this->assertSame([], $this->generator()->check());

        $this->put($this->sources . '/creed/handbook/code.md', "# Code\n\n- A new rule.\n");
        $diff = $this->generator('2026-11-01')->check();

        $this->assertContains('changed: handbook/code.md', $diff);
        $this->assertContains('changed: rules.json', $diff);

        $this->generator('2026-11-01')->generate();
        $this->assertSame([], $this->generator()->check());
        $this->assertSame('2026-11-01', (new ContentBundle($this->out))->generatedOn());
    }

    public function testCheckSeesAHandEditedFile(): void
    {
        $this->generator()->generate();
        file_put_contents($this->out . '/policy.json', '{"schema_version":1}');

        $this->assertContains('changed: policy.json', $this->generator()->check());
    }

    public function testCheckSeesARemovedSource(): void
    {
        $this->generator()->generate();
        unlink($this->sources . '/proctor/README.md');

        $this->assertContains('removed: docs/proctor/readme.md', $this->generator()->check());
    }

    public function testInternalNamesAreReplacedWithNeutralWordingOnTheWayIn(): void
    {
        $denylistFile = $this->tempDir() . '/denylist.txt';
        file_put_contents($denylistFile, "someone@example.edu\nci.internal.example\n");
        $denylist = Denylist::fromFile($denylistFile);

        $this->put($this->sources . '/proctor/README.md', "# PROCTOR\n\nSee `design/case-note.md` and [ADR-9999 (metrics speak Prometheus)](../design/ADR/ADR-9999-metrics-speak-prometheus.md).\nQuestions go to someone@example.edu in the coordination repository.\nThe CI runner is at ci.internal.example.\n");
        $this->generator('2026-10-28', $denylist)->generate();
        $readme = (string) (new ContentBundle($this->out))->doc('proctor', 'readme');

        $this->assertStringNotContainsString('design/ADR', $readme);
        $this->assertStringNotContainsString('design/case-note', $readme);
        $this->assertStringNotContainsString('example.edu', $readme);
        $this->assertStringNotContainsString('coordination repo', $readme);
        $this->assertStringNotContainsString('ci.internal.example', $readme);
        $this->assertStringNotContainsString('someone@example.edu', $readme);
        $this->assertStringContainsString('a design document', $readme);
        $this->assertStringContainsString('an ADR', $readme);
        $this->assertStringContainsString("the stack's design documents", $readme);
    }

    public function testUrlCredentialsAreRedactedOnTheWayIn(): void
    {
        $this->put($this->sources . '/proctor/README.md', "# PROCTOR\n\nClone from https://deploy:s3cretvalue@example.test/x.git.\nPlain links stay as they are: https://example.test/x and git@example.test:x.git.\n");
        $this->generator()->generate();
        $readme = (string) (new ContentBundle($this->out))->doc('proctor', 'readme');

        $this->assertStringContainsString('https://deploy:<token>@example.test/x.git', $readme);
        $this->assertStringNotContainsString('s3cretvalue', $readme);
        $this->assertStringContainsString('https://example.test/x', $readme);
        $this->assertStringContainsString('git@example.test:x.git', $readme);
    }

    public function testNoBundledFileCarriesUrlCredentials(): void
    {
        $dataDir = dirname(__DIR__, 2) . '/data';
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dataDir, FilesystemIterator::SKIP_DOTS));

        foreach ($files as $file) {
            $content = (string) file_get_contents($file->getPathname());
            $this->assertDoesNotMatchRegularExpression('#://[^/\s:@]+:[^/\s@<]+@#', $content, $file->getFilename());
        }
    }

    public function testBundlesHandWrittenGuidesFromBesideTheSeed(): void
    {
        $built = $this->generator()->build();

        $this->assertArrayHasKey('guides/connect-to-oracle-on-citadel.md', $built);
        $guide = $built['guides/connect-to-oracle-on-citadel.md'];
        $this->assertSame('generator/guides/connect-to-oracle-on-citadel.md', $guide['source']);
        $this->assertStringContainsString('# Connect to Oracle on Citadel', $guide['content']);
        $this->assertStringContainsString('ORACLE_USERNAME', $guide['content']);
        $this->assertStringEndsWith("\n", $guide['content']);
    }

    public function testNoGuidesFolderMeansNoGuideFiles(): void
    {
        $guidesDir = dirname($this->seed) . '/guides';
        foreach (glob($guidesDir . '/*.md') ?: [] as $file) {
            unlink($file);
        }
        rmdir($guidesDir);

        $built = $this->generator()->build();

        foreach (array_keys($built) as $name) {
            $this->assertFalse(str_starts_with($name, 'guides/'), $name);
        }
    }

    public function testBundlesExtraDocsNamedInTheSeed(): void
    {
        $this->put($this->sources . '/wayne-ui/MIGRATING.md', "# Migrating\n\nFrom 1.x to 2.x.\n");
        $this->put($this->seed, (string) json_encode(['projects' => [
            ['id' => 'proctor', 'name' => 'PROCTOR', 'kind' => 'check', 'tagline' => 'checks an app', 'role' => 'Checks.', 'next_step' => 'Run it.'],
            ['id' => 'wayne-ui', 'name' => 'WayneUI', 'kind' => 'ui', 'tagline' => 'interface', 'role' => 'UI.', 'next_step' => 'Use it.', 'contract' => 'contract/markup-contract.json', 'extra_docs' => ['migrating' => 'MIGRATING.md']],
        ]]));

        $this->generator()->generate();
        $bundle = new ContentBundle($this->out);

        $this->assertSame([], $bundle->problems());
        $this->assertSame(['contract', 'migrating'], $bundle->docsFor('wayne-ui'));
        $this->assertSame('wayne-ui/MIGRATING.md', $bundle->source('docs/wayne-ui/migrating.md'));
        $this->assertStringContainsString('From 1.x to 2.x.', (string) $bundle->doc('wayne-ui', 'migrating'));
    }

    public function testAMissingExtraDocIsSkippedNotAnError(): void
    {
        $this->put($this->seed, (string) json_encode(['projects' => [
            ['id' => 'proctor', 'name' => 'PROCTOR', 'kind' => 'check', 'tagline' => 'checks an app', 'role' => 'Checks.', 'next_step' => 'Run it.'],
            ['id' => 'wayne-ui', 'name' => 'WayneUI', 'kind' => 'ui', 'tagline' => 'interface', 'role' => 'UI.', 'next_step' => 'Use it.', 'contract' => 'contract/markup-contract.json', 'extra_docs' => ['migrating' => 'MISSING.md']],
        ]]));

        $this->generator()->generate();
        $bundle = new ContentBundle($this->out);

        $this->assertSame(['contract'], $bundle->docsFor('wayne-ui'));
        $this->assertNull($bundle->doc('wayne-ui', 'migrating'));
    }

    public function testVersionPrefersComposerJsonOverPackageJsonAndChangelog(): void
    {
        $this->put($this->sources . '/proctor/composer.json', '{"name":"waynestate/proctor","version":"9.9.9","require":{"php":"^8.3"}}');
        $this->put($this->sources . '/proctor/package.json', '{"version":"1.1.1"}');
        $this->put($this->sources . '/proctor/CHANGELOG.md', "## [2.2.2]\n\n- Shipped.\n");

        $this->generator()->generate();

        $this->assertSame('9.9.9', (new ContentBundle($this->out))->project('proctor')['version']);
    }

    public function testVersionFallsBackToPackageJson(): void
    {
        $this->put($this->sources . '/proctor/package.json', '{"version":"1.2.3"}');

        $this->generator()->generate();

        $this->assertSame('1.2.3', (new ContentBundle($this->out))->project('proctor')['version']);
    }

    public function testVersionFallsBackToTheNewestChangelogHeading(): void
    {
        $this->put($this->sources . '/proctor/CHANGELOG.md', "## 0.9.0\n\n- Old.\n\n## [0.2.0]\n\n- Older.\n\n## [0.10.1]\n\n- Newest by version, not by position.\n");

        $this->generator()->generate();

        $this->assertSame('0.10.1', (new ContentBundle($this->out))->project('proctor')['version']);
    }

    public function testVersionIsNullWhenNoneIsPublished(): void
    {
        $this->generator()->generate();

        $this->assertNull((new ContentBundle($this->out))->project('proctor')['version']);
    }

    public function testAChangelogHeadingMarkedUnreleasedIsNotAVersion(): void
    {
        $this->put($this->sources . '/proctor/CHANGELOG.md', "## 0.3.0 (unreleased)\n\n- Planned.\n\n## [0.2.0] - 2026-11-01\n\n- Shipped.\n");

        $this->generator()->generate();

        $this->assertSame('0.2.0', (new ContentBundle($this->out))->project('proctor')['version']);
    }

    public function testOnlyUnreleasedChangelogHeadingsMeanNoVersion(): void
    {
        $this->put($this->sources . '/later/go.mod', "module example.test/later\n\ngo 1.26\n");
        $this->put($this->sources . '/later/CHANGELOG.md', "## [0.1.0] (Unreleased)\n\n- The first release, still on the bench.\n");

        $this->generator()->generate();

        $this->assertNull((new ContentBundle($this->out))->project('later')['version']);
    }

    public function testAGoModuleCountsAsBuilt(): void
    {
        $this->put($this->sources . '/later/go.mod', "module example.test/later\n\ngo 1.26\n");

        $this->generator()->generate();
        $later = (new ContentBundle($this->out))->project('later');

        $this->assertSame('built', $later['state'] ?? null);
        $this->assertNull($later['package'] ?? null, 'A Go module is not a Composer package.');
        $this->assertNull($later['php'] ?? null);
    }

    public function testAPrivateProjectWithNoFolderIsNameAndPurposeOnly(): void
    {
        $this->put($this->seed, (string) json_encode(['projects' => [
            ['id' => 'proctor', 'name' => 'PROCTOR', 'kind' => 'check', 'tagline' => 'checks an app', 'role' => 'Checks.', 'next_step' => 'Run it.'],
            ['id' => 'hidden', 'name' => 'HIDDEN', 'kind' => 'x', 'tagline' => 'private', 'private' => true, 'role' => 'Private.', 'next_step' => 'Ask.'],
        ]]));

        $this->generator()->generate();
        $bundle = new ContentBundle($this->out);
        $hidden = $bundle->project('hidden');

        $this->assertSame([], $bundle->problems());
        $this->assertNotNull($hidden);
        $this->assertSame([], $hidden['docs']);
        $this->assertSame('built', $hidden['state']);
        $this->assertNull($hidden['package']);
        $this->assertNull($hidden['version']);
        $this->assertNull($hidden['php']);
        $this->assertTrue($hidden['private']);
        $this->assertArrayNotHasKey('private', (array) $bundle->project('proctor'), 'Only a private seed carries the flag.');
    }

    public function testAPrivateProjectBundlesNothingFromItsFolder(): void
    {
        $this->put($this->sources . '/hidden/composer.json', '{"name":"example/hidden","version":"1.0.0","require":{"php":"^8.4"}}');
        $this->put($this->sources . '/hidden/README.md', "# HIDDEN\n\nInternal detail that must not cross the border.\n");
        $this->put($this->sources . '/hidden/BEST_PRACTICES.md', "# Practices\n");
        $this->put($this->seed, (string) json_encode(['projects' => [
            ['id' => 'hidden', 'name' => 'HIDDEN', 'kind' => 'x', 'tagline' => 'private', 'private' => true, 'role' => 'Private.', 'next_step' => 'Ask.', 'extra_docs' => ['more' => 'README.md']],
        ]]));

        $built = $this->generator()->build();
        $hidden = Json::decode($built['projects.json']['content'], 'projects.json')['projects'][0];

        foreach (array_keys($built) as $name) {
            $this->assertFalse(str_starts_with($name, 'docs/hidden/'), $name);
        }
        $this->assertSame([], $hidden['docs']);
        $this->assertNull($hidden['package']);
        $this->assertNull($hidden['version']);
        $this->assertNull($hidden['php']);
        $this->assertStringNotContainsString('Internal detail', implode("\n", array_column($built, 'content')));
    }

    public function testMissingSourcesAreAnErrorNotAnEmptyBundle(): void
    {
        $this->expectException(RuntimeException::class);
        (new Generator($this->sources . '/nope', $this->out, $this->seed, new FixedClock('2026-10-28')))->build();
    }

    public function testRefusesAPolicySchemaItDoesNotKnow(): void
    {
        $this->put($this->sources . '/creed/policy/policy.json', '{"schema_version":2}');

        $this->expectException(\InvalidArgumentException::class);
        $this->generator()->build();
    }

    public function testManifestRecordsTheSourceCommitOfAProjectRepository(): void
    {
        $commit = '1a2b3c4d5e6f7081920314151617181920212223';
        $this->put($this->sources . '/creed/.git/HEAD', "ref: refs/heads/main\n");
        $this->put($this->sources . '/creed/.git/refs/heads/main', $commit . "\n");

        $this->generator()->generate();
        $manifest = (new ContentBundle($this->out))->manifest();

        $this->assertSame($commit, $manifest['files']['handbook/code.md']['source_commit']);
        $this->assertSame($commit, $manifest['files']['policy.json']['source_commit']);
        $this->assertNull($manifest['files']['rules.json']['source_commit'], 'A comma-list source names no single repository.');
        $this->assertNull($manifest['files']['ownership.json']['source_commit'], 'Generator sources are not under a project folder.');
        $this->assertNull($manifest['files']['projects.json']['source_commit']);
    }

    public function testPackedRefsAndDetachedHeadAreRead(): void
    {
        $packed = 'deadbeefdeadbeefdeadbeefdeadbeefdeadbeef';
        $detached = 'cafebabecafebabecafebabecafebabecafebabe';
        $this->put($this->sources . '/proctor/.git/HEAD', "ref: refs/heads/main\n");
        $this->put($this->sources . '/proctor/.git/packed-refs', "# pack-refs with: peeled fully-peeled sorted\n{$packed} refs/heads/main\n");
        $this->put($this->sources . '/wayne-ui/.git/HEAD', $detached . "\n");

        $this->generator()->generate();
        $manifest = (new ContentBundle($this->out))->manifest();

        $this->assertSame($packed, $manifest['files']['docs/proctor/readme.md']['source_commit']);
        $this->assertSame($detached, $manifest['files']['docs/wayne-ui/contract.json']['source_commit']);
    }

    public function testWorktreeGitFileIsFollowed(): void
    {
        $commit = '0123456789abcdef0123456789abcdef01234567';
        $gitdir = $this->tempDir() . '/creed-main/.git/worktrees/advisor';
        $this->put($gitdir . '/HEAD', "ref: refs/heads/main\n");
        $this->put($gitdir . '/refs/heads/main', $commit . "\n");
        $this->put($this->sources . '/creed/.git', 'gitdir: ' . $gitdir . "\n");

        $this->generator()->generate();
        $manifest = (new ContentBundle($this->out))->manifest();

        $this->assertSame($commit, $manifest['files']['handbook/code.md']['source_commit']);
    }

    public function testSourceWithoutARepositoryGetsNull(): void
    {
        // No .git anywhere in the fixture repositories.
        $this->generator()->generate();
        $manifest = (new ContentBundle($this->out))->manifest();

        foreach ($manifest['files'] as $relative => $entry) {
            $this->assertNull($entry['source_commit'], $relative);
        }
        $this->assertNull($this->generator()->sourceCommit('creed/handbook/code.md'));
        $this->assertNull($this->generator()->sourceCommit('generator/ownership.json'));
        $this->assertNull($this->generator()->sourceCommit('creed/policy/policy.json, creed/handbook'));

        // A .git whose HEAD is neither a commit nor a ref is unreadable.
        $this->put($this->sources . '/later/.git/HEAD', "not a commit or a ref\n");
        $this->assertNull($this->generator()->sourceCommit('later/README.md'));
    }

    public function testVerifyIgnoresASourceCommitChange(): void
    {
        $this->generator()->generate();
        $manifestPath = $this->out . '/manifest.json';
        $manifest = json_decode((string) file_get_contents($manifestPath), true, 512, JSON_THROW_ON_ERROR);
        $manifest['files']['handbook/code.md']['source_commit'] = 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';
        file_put_contents($manifestPath, (string) json_encode($manifest));

        $this->assertSame([], (new ContentBundle($this->out))->problems());
    }
}
