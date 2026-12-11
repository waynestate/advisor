<?php

declare(strict_types=1);

namespace Waynestate\Advisor\Content;

use RuntimeException;
use Waynestate\Advisor\Support\Clock;
use Waynestate\Advisor\Support\Invisible;
use Waynestate\Advisor\Support\Json;

/**
 * Builds the bundled `data/` folder from the sibling stack repositories.
 *
 * ADVISOR depends on those repositories' content and does not copy by hand:
 * `content:generate` rewrites the folder, and `content:generate --check`
 * fails when the folder differs from what the sources would produce today.
 * The manifest holds a SHA-256 per file, a source path, the commit of the
 * source repository when one can be read without running git, and the day
 * the content last changed (not the day the generator last ran, so a re-run
 * with no changes is byte-identical).
 */
final class Generator
{
    private const MAX_FILE_BYTES = 1_000_000;

    /**
     * ADVISOR is a public repository, so the bundle must not carry internal
     * names. The sources are being cleaned for public release; until they are,
     * the bundle step replaces what is left with neutral wording. Each rule
     * names the source case it covers, and the public-posture test fails on
     * anything a rule misses. Private strings (hostnames, people) are loaded
     * from the file named by the ADVISOR_PRIVATE_DENYLIST environment variable.
     *
     * @var list<array{0: string, 1: string}> pattern, replacement
     */
    private const SANITIZATIONS = [
        // [text](../design/ADR/...) -> text
        ['#\[(?<text>[^\]]+)\]\(((?:\.\./)*)design/ADR/[^)\s]+\)#', '$1'],
        // `design/<name>.md` -> `a design document`
        ['#`design/[a-z-]+\.md`#', '`a design document`'],
        // design/<name>.md without backticks
        ['#design/[a-z-]+\.md#', 'a design document'],
        // [name@wayne.edu](mailto:...) -> the WayneUI maintainers
        ['#\[[^\]]+@wayne\.edu\]\(mailto:[^)]+\)#', 'the WayneUI maintainers'],
        // (D-xxx) -> removed
        ['#\s*\(\bD-\d{3}\b\)#', ''],
        // D-xxx -> an open stack question
        ['#\bD-\d{3}\b#', 'an open stack question'],
        // ADR-xxxx -> an ADR
        ['#\bADR-\d{4}\b#', 'an ADR'],
        // "the coordination repo[itory]" -> "the stack's design documents"
        ['#\b(?:the )?coordination repo(?:sitory)?#', "the stack's design documents"],
        // scheme://user:secret@host -> scheme://user:<token>@host; a credential never ships in the bundle
        ['#([a-z][a-z0-9+.-]*://)([^/\s:@]+):([^/\s@"\']+)@#i', '$1$2:<token>@'],
    ];

    private readonly Denylist $denylist;

    /** @var array<string, ?string> project folder => HEAD commit or null */
    private array $headCache = [];

    public function __construct(
        private readonly string $sourcesDir,
        private readonly string $outDir,
        private readonly string $seedFile,
        private readonly Clock $clock,
        ?Denylist $denylist = null,
    ) {
        $this->denylist = $denylist ?? Denylist::fromEnv();
    }

    /**
     * What the sources produce today, as relative path => [content, source].
     *
     * @return array<string, array{content: string, source: string}>
     */
    public function build(): array
    {
        $files = [];

        $policy = $this->read('creed/policy/policy.json');
        $files['policy.json'] = ['content' => $policy, 'source' => 'creed/policy/policy.json'];
        $policyData = Json::decode($policy, 'creed/policy/policy.json');
        PolicyReader::fromArray($policyData); // refuses a schema this build does not understand

        $rules = [];
        $handbookDir = $this->sourcesDir . '/creed/handbook';
        $chapterFiles = glob($handbookDir . '/*.md') ?: [];
        sort($chapterFiles);
        if ($chapterFiles === []) {
            throw new RuntimeException('No CREED handbook found at creed/handbook. Point --sources at the folder that holds the stack repositories.');
        }
        foreach ($chapterFiles as $file) {
            $name = basename($file, '.md');
            $content = $this->clean((string) file_get_contents($file));
            $files['handbook/' . $name . '.md'] = ['content' => $content, 'source' => 'creed/handbook/' . $name . '.md'];
            if ($name !== 'README') {
                array_push($rules, ...RuleExtractor::fromChapter($name, $content));
            }
        }
        foreach (($policyData['rules'] ?? []) as $key => $value) {
            $rules[] = [
                'id' => 'policy-' . $key,
                'chapter' => 'policy',
                'heading' => 'rules',
                'text' => sprintf('policy.json sets rules.%s to %s.', $key, json_encode($value, JSON_UNESCAPED_SLASHES)),
                'applies_to' => RuleExtractor::PERMUTATIONS,
                'source' => 'policy.json',
            ];
        }
        foreach (($policyData['tools'] ?? []) as $tool => $entry) {
            $rules[] = [
                'id' => 'policy-tool-' . $tool,
                'chapter' => 'policy',
                'heading' => 'tools',
                'text' => sprintf('policy.json sets the minimum %s version to %s.', $tool, is_array($entry) ? ($entry['minimum'] ?? 'unset') : 'unset'),
                'applies_to' => RuleExtractor::PERMUTATIONS,
                'source' => 'policy.json',
            ];
        }
        $files['rules.json'] = ['content' => Json::encode(['rules' => $rules]), 'source' => 'creed/handbook, creed/policy/policy.json'];

        $projects = [];
        foreach ($this->seed() as $seed) {
            [$entry, $docs] = $this->project($seed);
            $projects[] = $entry;
            foreach ($docs as $relative => $doc) {
                $files[$relative] = $doc;
            }
        }
        $files['projects.json'] = ['content' => Json::encode(['projects' => $projects]), 'source' => 'generator/projects.seed.json plus each project repository'];

        // ADVISOR's own data, hand-written like the project seed: who owns what in the stack.
        $ownershipSource = dirname($this->seedFile) . '/ownership.json';
        $files['ownership.json'] = ['content' => Json::encode(Json::decodeFile($ownershipSource)), 'source' => 'generator/ownership.json'];

        // Hand-written guides, kept beside the project seed like the ownership table. No folder means none.
        $guidesDir = dirname($this->seedFile) . '/guides';
        $guideFiles = glob($guidesDir . '/*.md') ?: [];
        sort($guideFiles);
        foreach ($guideFiles as $file) {
            $name = basename($file, '.md');
            $files['guides/' . $name . '.md'] = [
                'content' => $this->clean((string) file_get_contents($file)),
                'source' => 'generator/guides/' . $name . '.md',
            ];
        }

        ksort($files);

        return $files;
    }

    /**
     * The HEAD commit of every project folder that supplied bundled files,
     * for the summary `content:generate` prints. Null means the folder has no
     * readable repository, so the caller skips it.
     *
     * @return array<string, ?string> project folder => commit or null
     */
    public function sourceCommits(): array
    {
        $commits = [];
        foreach ($this->build() as $file) {
            $project = $this->projectOf($file['source']);
            if ($project !== null && !array_key_exists($project, $commits)) {
                $commits[$project] = $this->headCommit($project);
            }
        }
        ksort($commits);

        return $commits;
    }

    /**
     * The full HEAD commit of the repository a source path comes from, or
     * null when the source is not under a project folder (a generator file,
     * policy.json alone, a comma list) or its repository cannot be read.
     * Read straight from .git; git itself never runs.
     */
    public function sourceCommit(string $source): ?string
    {
        $project = $this->projectOf($source);
        if ($project === null || !is_dir($this->sourcesDir . '/' . $project)) {
            return null;
        }

        return $this->headCommit($project);
    }

    /**
     * The first path segment of a source when it names a file inside a
     * project folder; null for sources the generator writes itself.
     */
    private function projectOf(string $source): ?string
    {
        if (str_contains($source, ',') || str_contains($source, ' ')) {
            return null;
        }
        $parts = explode('/', $source);
        if (count($parts) < 2 || $parts[0] === '') {
            return null;
        }

        return $parts[0];
    }

    /**
     * The HEAD commit of <sourcesDir>/<project>, read without running git:
     * .git/HEAD may hold a 40-hex commit (detached) or a ref pointer that is
     * followed through refs/heads/... or packed-refs. A worktree .git file
     * ("gitdir: <path>") is followed to the main repository. Anything else
     * is null.
     */
    private function headCommit(string $project): ?string
    {
        if (array_key_exists($project, $this->headCache)) {
            return $this->headCache[$project];
        }

        $dotGit = $this->sourcesDir . '/' . $project . '/.git';
        if (is_file($dotGit)) {
            // A worktree: the .git file points at <main repo>/.git/worktrees/<name>.
            $line = trim((string) file_get_contents($dotGit));
            if (!str_starts_with($line, 'gitdir:')) {
                return $this->headCache[$project] = null;
            }
            $target = trim(substr($line, strlen('gitdir:')));
            $candidate = $target !== '' && is_dir($target) ? $target : $this->sourcesDir . '/' . $project . '/' . $target;
            if (!is_dir($candidate)) {
                return $this->headCache[$project] = null;
            }
            $dotGit = $candidate;
        } elseif (!is_dir($dotGit)) {
            return $this->headCache[$project] = null;
        }

        $headPath = $dotGit . '/HEAD';
        if (!is_file($headPath)) {
            return $this->headCache[$project] = null;
        }
        $head = trim((string) file_get_contents($headPath));
        if (preg_match('/^[0-9a-f]{40}$/', $head) === 1) {
            return $this->headCache[$project] = $head; // detached HEAD
        }
        if (preg_match('/^ref:\s*([^\s]+)$/', $head, $match) === 1) {
            $commit = $this->refCommit($dotGit, $match[1]);
            if ($commit !== null) {
                return $this->headCache[$project] = $commit;
            }
        }

        return $this->headCache[$project] = null;
    }

    /** The commit a ref points at: the loose ref file first, then packed-refs. */
    private function refCommit(string $dotGit, string $ref): ?string
    {
        $loose = $dotGit . '/' . str_replace('\\', '/', $ref);
        if (is_file($loose)) {
            $sha = trim((string) file_get_contents($loose));
            return preg_match('/^[0-9a-f]{40}$/', $sha) === 1 ? $sha : null;
        }
        $packed = $dotGit . '/packed-refs';
        if (is_file($packed)) {
            foreach (file($packed, FILE_IGNORE_NEW_LINES) ?: [] as $line) {
                $line = trim($line);
                if ($line === '' || str_starts_with($line, '#') || str_starts_with($line, '^')) {
                    continue;
                }
                $parts = explode(' ', $line, 2);
                $sha = $parts[0];
                $name = $parts[1] ?? '';
                if ($name === $ref && preg_match('/^[0-9a-f]{40}$/', $sha) === 1) {
                    return $sha;
                }
            }
        }

        return null;
    }

    /**
     * @return list<string> what differs from the bundle on disk; empty means up to date
     */
    public function check(): array
    {
        $diff = [];
        $built = $this->build();
        $existing = $this->existingHashes();
        foreach ($built as $relative => $file) {
            if (!isset($existing[$relative])) {
                $diff[] = "new: {$relative}";
            } elseif ($existing[$relative] !== hash('sha256', $file['content'])) {
                $diff[] = "changed: {$relative}";
            }
        }
        foreach (array_keys($existing) as $relative) {
            if (!isset($built[$relative])) {
                $diff[] = "removed: {$relative}";
            }
        }

        return $diff;
    }

    /**
     * Writes the bundle. Returns the same list check() would have returned
     * before the write, so the caller can say what changed.
     *
     * @return list<string>
     */
    public function generate(): array
    {
        $built = $this->build();
        $diff = $this->check();
        $manifestPath = $this->outDir . '/' . ContentBundle::MANIFEST;
        $previous = is_file($manifestPath) ? Json::decodeFile($manifestPath) : [];
        $generatedOn = is_string($previous['generated_on'] ?? null) ? $previous['generated_on'] : $this->clock->today()->format('Y-m-d');
        if ($diff !== []) {
            $generatedOn = $this->clock->today()->format('Y-m-d');
        }

        if (is_dir($this->outDir)) {
            $this->wipe($this->outDir);
        }
        $manifestFiles = [];
        foreach ($built as $relative => $file) {
            $path = $this->outDir . '/' . $relative;
            if (!is_dir(dirname($path)) && !mkdir(dirname($path), 0775, true) && !is_dir(dirname($path))) {
                throw new RuntimeException("Cannot create the folder for {$relative}.");
            }
            file_put_contents($path, $file['content']);
            $manifestFiles[$relative] = [
                'sha256' => hash('sha256', $file['content']),
                'source' => $file['source'],
                'source_commit' => $this->sourceCommit($file['source']),
            ];
        }
        file_put_contents($manifestPath, Json::encode([
            'schema_version' => 1,
            'generated_on' => $generatedOn,
            'files' => $manifestFiles,
        ]));

        return $diff;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function seed(): array
    {
        $data = Json::decodeFile($this->seedFile);
        $projects = $data['projects'] ?? [];
        if (!is_array($projects)) {
            throw new RuntimeException('The project seed has no projects list.');
        }

        /** @var list<array<string, mixed>> $list */
        $list = array_values($projects);

        return $list;
    }

    /**
     * @param array<string, mixed> $seed
     *
     * @return array{0: array<string, mixed>, 1: array<string, array{content: string, source: string}>}
     */
    private function project(array $seed): array
    {
        $id = (string) $seed['id'];
        $dir = $this->sourcesDir . '/' . $id;
        $docs = [];

        // A private stack project (seed key "private": true) crosses the public border with its name and one-line
        // purpose only (border class C11). ADVISOR is public, so the generator does not open the project's folder at
        // all: no composer.json, README, best practices or extra docs, and a missing folder is fine.
        if (($seed['private'] ?? false) === true) {
            return [[
                'id' => $id,
                'name' => (string) $seed['name'],
                'kind' => (string) $seed['kind'],
                'tagline' => (string) $seed['tagline'],
                'role' => (string) $seed['role'],
                'state' => 'built',
                'package' => null,
                'version' => null,
                'php' => null,
                'next_step' => (string) $seed['next_step'],
                'docs' => [],
                'private' => true,
            ], []];
        }

        $package = null;
        $php = null;
        $composer = $dir . '/composer.json';
        if (is_file($composer)) {
            $data = Json::decodeFile($composer);
            $package = is_string($data['name'] ?? null) ? $data['name'] : null;
            $require = is_array($data['require'] ?? null) ? $data['require'] : [];
            $php = is_string($require['php'] ?? null) ? $require['php'] : null;
        }
        // Code is code in any language: a Go module (Parity) is as built as a Composer package.
        $built = is_file($composer) || is_file($dir . '/package.json') || is_file($dir . '/go.mod') || is_dir($dir . '/templates');

        $readme = $dir . '/README.md';
        if (is_file($readme)) {
            $docs["docs/{$id}/readme.md"] = ['content' => $this->clean((string) file_get_contents($readme)), 'source' => "{$id}/README.md"];
        }
        $bestPractices = $dir . '/BEST_PRACTICES.md';
        if (is_file($bestPractices)) {
            $docs["docs/{$id}/best-practices.md"] = ['content' => $this->clean((string) file_get_contents($bestPractices)), 'source' => "{$id}/BEST_PRACTICES.md"];
        }
        $contractRelative = is_string($seed['contract'] ?? null) ? $seed['contract'] : null;
        if ($contractRelative !== null && is_file($dir . '/' . $contractRelative)) {
            $docs["docs/{$id}/contract.json"] = ['content' => $this->clean((string) file_get_contents($dir . '/' . $contractRelative)), 'source' => "{$id}/{$contractRelative}"];
        }
        // A seed may name further files to bundle, as a map of slug to path inside the project.
        // Each lands at docs/<id>/<slug>.md; a missing file is skipped, not an error.
        $extraDocs = is_array($seed['extra_docs'] ?? null) ? $seed['extra_docs'] : [];
        foreach ($extraDocs as $slug => $relative) {
            if (!is_string($slug) || !is_string($relative) || $slug === '' || $relative === '') {
                continue;
            }
            $path = $dir . '/' . $relative;
            if (!is_file($path)) {
                continue;
            }
            $docs["docs/{$id}/{$slug}.md"] = ['content' => $this->clean((string) file_get_contents($path)), 'source' => "{$id}/{$relative}"];
        }

        $entry = [
            'id' => $id,
            'name' => (string) $seed['name'],
            'kind' => (string) $seed['kind'],
            'tagline' => (string) $seed['tagline'],
            'role' => (string) $seed['role'],
            'state' => $built ? 'built' : 'proposed',
            'package' => $package,
            'version' => self::version($dir),
            'php' => $php,
            'next_step' => (string) $seed['next_step'],
            'docs' => array_map(
                static fn(string $path): string => pathinfo($path, PATHINFO_FILENAME),
                array_keys($docs),
            ),
        ];

        return [$entry, $docs];
    }

    /**
     * The project's own version, or null when none is published: the
     * composer.json version key if present, else the package.json version,
     * else the newest "## [x.y.z]" or "## x.y.z" heading in CHANGELOG.md
     * that is not marked unreleased ("## 0.1.0 (unreleased)" is a plan, not a
     * release). It never guesses.
     */
    private static function version(string $dir): ?string
    {
        $composer = $dir . '/composer.json';
        if (is_file($composer)) {
            try {
                $data = Json::decodeFile($composer);
            } catch (RuntimeException) {
                $data = [];
            }
            if (is_string($data['version'] ?? null) && $data['version'] !== '') {
                return $data['version'];
            }
        }
        $package = $dir . '/package.json';
        if (is_file($package)) {
            try {
                $data = Json::decodeFile($package);
            } catch (RuntimeException) {
                $data = [];
            }
            if (is_string($data['version'] ?? null) && $data['version'] !== '') {
                return $data['version'];
            }
        }
        $changelog = $dir . '/CHANGELOG.md';
        if (is_file($changelog)) {
            preg_match_all('/^## \[?(\d+\.\d+\.\d+)\]?(.*)$/m', (string) file_get_contents($changelog), $matches, PREG_SET_ORDER);
            $newest = null;
            foreach ($matches as [, $candidate, $rest]) {
                if (stripos($rest, 'unreleased') !== false) {
                    continue;
                }
                if ($newest === null || version_compare($candidate, $newest, '>')) {
                    $newest = $candidate;
                }
            }
            if ($newest !== null) {
                return $newest;
            }
        }

        return null;
    }

    private function read(string $relative): string
    {
        $path = $this->sourcesDir . '/' . $relative;
        if (!is_file($path)) {
            throw new RuntimeException("Source file not found: {$relative}. Point --sources at the folder that holds the stack repositories.");
        }

        return $this->clean((string) file_get_contents($path));
    }

    /** LF line endings, one final newline, no invisible characters, no internal names, no image boilerplate, a size cap. */
    private function clean(string $text): string
    {
        $text = str_replace(["\r\n", "\r"], "\n", $text);
        $text = Invisible::strip($text);
        $text = $this->sanitize($text);
        $text = ImageTrim::trim($text);
        // A README that opens with a hero picture or GIF keeps only blank lines once the images go; start at the heading.
        $text = (string) preg_replace('/\A(?:[ \t]*\n)+/', '', $text);
        if (strlen($text) > self::MAX_FILE_BYTES) {
            throw new RuntimeException('A source file is larger than 1 MB; refusing to bundle it.');
        }

        return rtrim($text, "\n") . "\n";
    }

    /** Replaces the internal names the sources still carry (see SANITIZATIONS and the private denylist). */
    private function sanitize(string $text): string
    {
        foreach (self::SANITIZATIONS as [$pattern, $replacement]) {
            $text = (string) preg_replace($pattern, $replacement, $text);
        }
        if (!$this->denylist->isEmpty()) {
            $text = $this->denylist->replace($text);
        }

        return $text;
    }

    /**
     * @return array<string, string> relative path => sha256 from the manifest on disk
     */
    private function existingHashes(): array
    {
        $manifestPath = $this->outDir . '/' . ContentBundle::MANIFEST;
        if (!is_file($manifestPath)) {
            return [];
        }
        $out = [];
        $files = Json::decodeFile($manifestPath)['files'] ?? [];
        foreach (is_array($files) ? $files : [] as $relative => $entry) {
            if (is_array($entry) && is_string($entry['sha256'] ?? null)) {
                // Compare what is actually on disk, not only what the manifest claims.
                $path = $this->outDir . '/' . $relative;
                $out[(string) $relative] = is_file($path) ? hash('sha256', (string) file_get_contents($path)) : '';
            }
        }

        return $out;
    }

    private function wipe(string $dir): void
    {
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST,
        );
        foreach ($iterator as $item) {
            if (!$item instanceof \SplFileInfo) {
                continue;
            }
            $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
        }
    }
}
