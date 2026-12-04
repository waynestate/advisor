<?php

declare(strict_types=1);

/**
 * smoke-no-dev: the smoke test for a real consumer's install.
 *
 * CI installs with dev packages, so a class that only lives in require-dev
 * (symfony/event-dispatcher) crashes in a real app while every check stays
 * green. This script copies the package into a temp dir, runs
 * `composer install --no-dev` there, and runs three commands through
 * bin/advisor: --version, list and install --help.
 *
 * Usage: php bin/smoke-no-dev.php
 * Exit codes: 0 pass, 1 failure. Plain PHP 8.3, no Composer packages.
 */

final class SmokeNoDevError extends RuntimeException {}

/** Copies one file or folder into $dest, recursively. Missing sources are skipped. */
function smoke_no_dev_copy(string $src, string $dest): void
{
    if (is_file($src)) {
        $dir = dirname($dest);
        if (!is_dir($dir) && !mkdir($dir, 0o775, true) && !is_dir($dir)) {
            throw new SmokeNoDevError("Cannot create {$dir}.");
        }
        if (copy($src, $dest) === false) {
            throw new SmokeNoDevError("Cannot copy {$src} to {$dest}.");
        }

        return;
    }
    if (!is_dir($src)) {
        return;
    }
    if (!is_dir($dest) && !mkdir($dest, 0o775, true) && !is_dir($dest)) {
        throw new SmokeNoDevError("Cannot create {$dest}.");
    }
    foreach (scandir($src) ?: [] as $entry) {
        if ($entry === '.' || $entry === '..') {
            continue;
        }
        smoke_no_dev_copy($src . '/' . $entry, $dest . '/' . $entry);
    }
}

/**
 * Removes a file or folder, recursively. Only paths inside the smoke temp
 * dir this run created are touched; anything else is left alone.
 */
function smoke_no_dev_delete(string $root, string $path): void
{
    if (!str_starts_with($path, $root) || !str_contains($path, 'advisor-smoke-')) {
        return;
    }
    if (is_link($path) || is_file($path)) {
        unlink($path);

        return;
    }
    if (!is_dir($path)) {
        return;
    }
    foreach (scandir($path) ?: [] as $entry) {
        if ($entry === '.' || $entry === '..') {
            continue;
        }
        smoke_no_dev_delete($root, $path . '/' . $entry);
    }
    rmdir($path);
}

/**
 * Runs $command in $cwd and returns [exit code, stdout, stderr]. The
 * environment is inherited unless $env replaces it.
 *
 * @param list<string> $command
 * @return array{0: int, 1: string, 2: string}
 */
function smoke_no_dev_run(array $command, string $cwd, ?array $env = null): array
{
    $descriptors = [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
    $process = proc_open($command, $descriptors, $pipes, $cwd, $env);
    if (!is_resource($process)) {
        throw new SmokeNoDevError('Could not start ' . implode(' ', $command) . '.');
    }
    fclose($pipes[0]);
    $stdout = stream_get_contents($pipes[1]);
    $stderr = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $code = proc_close($process);

    return [$code, $stdout === false ? '' : $stdout, $stderr === false ? '' : $stderr];
}

function smoke_no_dev_main(): int
{
    $root = dirname(__DIR__);
    $temp = sys_get_temp_dir() . '/advisor-smoke-' . bin2hex(random_bytes(4));

    try {
        if (!is_dir($temp) && !mkdir($temp, 0o775, true) && !is_dir($temp)) {
            throw new SmokeNoDevError("Cannot create {$temp}.");
        }

        foreach (['composer.json', 'composer.lock', 'bin/advisor', 'src'] as $part) {
            if (!file_exists($root . '/' . $part)) {
                throw new SmokeNoDevError("{$part} is missing from {$root}; nothing to smoke test.");
            }
        }
        foreach (['composer.json', 'composer.lock', 'bin/advisor', 'src', 'data', 'resources', 'config'] as $part) {
            smoke_no_dev_copy($root . '/' . $part, $temp . '/' . $part);
        }

        [$code, $out, $err] = smoke_no_dev_run(
            ['composer', 'install', '--no-dev', '--no-interaction', '--no-progress', '--prefer-dist'],
            $temp,
        );
        if ($code !== 0) {
            throw new SmokeNoDevError("composer install --no-dev exited {$code}.\n" . $out . $err);
        }

        $commands = [
            '--version' => ['--version'],
            'list' => ['list'],
            'install --help' => ['install', '--help'],
        ];
        $ran = 0;
        foreach ($commands as $label => $args) {
            $env = getenv() ?: [];
            $env['WAYNE_NO_UPDATE_CHECK'] = '1';
            [$code, $out, $err] = smoke_no_dev_run(['php', 'bin/advisor', ...$args], $temp, $env);
            $combined = $out . $err;
            $problems = [];
            if ($code !== 0) {
                $problems[] = "exit code {$code}, expected 0";
            }
            foreach (['Fatal error', 'PHP Fatal', 'Uncaught'] as $needle) {
                if (str_contains($combined, $needle)) {
                    $problems[] = 'output contains "' . $needle . '"';
                }
            }
            foreach (explode("\n", $combined) as $line) {
                if (str_contains($line, 'Class') && str_contains($line, 'not found')) {
                    $problems[] = 'output names a missing class: ' . $line;

                    break;
                }
            }
            if ($label === '--version' && !str_contains($out, 'ADVISOR')) {
                $problems[] = '--version output does not contain ADVISOR';
            }
            if ($problems !== []) {
                throw new SmokeNoDevError("bin/advisor {$label} failed: " . implode('; ', $problems) . "\n" . $combined);
            }
            $ran++;
        }

        fwrite(STDOUT, 'smoke-no-dev: OK (' . $ran . ' commands ran against a --no-dev install)' . "\n");

        return 0;
    } catch (SmokeNoDevError $e) {
        fwrite(STDERR, 'smoke-no-dev: ' . $e->getMessage() . "\n");

        return 1;
    } finally {
        smoke_no_dev_delete($temp, $temp);
    }
}

exit(smoke_no_dev_main());
