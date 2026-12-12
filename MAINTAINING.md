# MAINTAINING: advising the advisor

How to build, test, release and keep ADVISOR current. ADVISOR is the stack's MCP server: it gives a developer's coding
agent read-only tools into every stack project (versions against CREED's policy, which packages to use, how deploys
work, the handbook, the parts list). Its advice is only as good as its last briefing, so most of the maintenance is
keeping its bundled content fresh.

## What ADVISOR is and what it depends on

- `waynestate/advisor` on Packagist, with the CLI `bin/advisor` (the MCP server over stdio, `doctor`,
  `content:generate`, `content:verify`, `stack-parts`) and a Laravel provider.
- Runtime dependencies: `mcp/sdk` (pinned), `opis/json-schema`, `symfony/console`, `symfony/process`,
  `composer/semver`, `psr/log`, and one stack package, `waynestate/creed` (its policy reader). The rest of the
  stack's content is bundled in `data/`.
- **`data/` is generated, never hand-edited:** `policy.json` and `handbook/` from CREED, `projects.json` from each
  project repo and `generator/projects.seed.json` (state, package, version, PHP floor), plus each project's README,
  best practices and any extra docs its seed names: WayneUI's markup contract and its 1.x to 2.x migration guide.
  `data/manifest.json` holds a SHA-256 for every file, and the server refuses to start if one does not match.
- Every tool is read-only and says so (`readOnlyHint`). Nothing here needs a secret.

## Where it lives

Development happens on git.wayne.edu, the canonical repository: [enterprise-apps/advisor](https://git.wayne.edu/enterprise-apps/advisor) (clone `git@git.wayne.edu:enterprise-apps/advisor.git` over SSH, or `https://git.wayne.edu/enterprise-apps/advisor.git` over HTTPS). Changes, issues and merge requests go there, CI runs there on its instance runner, and tags are made there by the maintainer, with an approver. GitHub ([waynestate/advisor](https://github.com/waynestate/advisor)) is a read-only push mirror of git.wayne.edu for Packagist: nobody pushes to it.

## Build and test

| Task | Command |
|---|---|
| Install | `composer install` |
| All checks (what CI runs) | `composer ci` |
| Regenerate `data/` from the stack repos | `php bin/advisor content:generate --sources=<folder holding the stack repos>` |
| Check `data/` against the repos | add `--check` to the line above (exit 1 on drift) |
| Check `data/` against its manifest | `composer content:verify` |
| Regenerate the parts table in the README | `php bin/advisor stack-parts --write=README.md` |
| Diagnose a client setup | `php vendor/bin/advisor doctor` (in an app) |

`--sources` can also come from `ADVISOR_STACK_DIR`. Snapshot tests are updated with `ADVISOR_UPDATE_SNAPSHOTS=1`
(`$env:ADVISOR_UPDATE_SNAPSHOTS = "1"` in PowerShell) before `vendor/bin/phpunit`. The same run rewrites the front
page's field book readouts (`site/assets/readouts.json`) from the real tools; the readouts test fails only when a call
on the map is missing, refused, or changes shape, so a content resync does not need it.

With only Docker:

```
docker run --rm -v "${PWD}:/app" -v stack-composer-cache:/tmp/cache -w /app composer:2.11.1@sha256:8de2184c6de224f4689e8f80ed5f5edaf0030b6b8b7839a22a2bcb6722ac87d0 sh -c "composer install --no-interaction && composer ci"
```

`composer ci` runs `composer validate --strict`, `content:verify`, `stack-parts --check=README.md`, PHPUnit, Pint,
the agent-ready check, PHPStan, `composer audit` and the docs site check (`composer docs:check`). CI cannot see the sibling repos, so it verifies the manifest; regenerating is a local
step.

## CI

- **GitLab:** Preflight's `php-test` (PHP 8.3, 8.4, 8.5 and 8.6), `composer-audit` and `nodev-smoke` components, plus a `composer-ci` job.
- **GitHub:** `.github/workflows/ci.yml` calls Preflight's reusable workflow with `composer ci`.
- **GitHub, native OS:** `.github/workflows/native-os.yml` runs `advisor doctor` and the stdio and doctor tests on Windows and macOS (PHP 8.3 and 8.5) on each push to main and each tag, and puts doctor's output in the run summary. It is a workflow of its own so the CI badge keeps meaning `composer ci`. Start it by hand from the Actions tab (`workflow_dispatch`) when you want a fresh run.
- Green means `composer ci` passed on all four PHP versions on GitLab and all three on GitHub.

## Keeping the content fresh

Run `content:generate` after any change that lands in CREED's policy or handbook, a project's README or best
practices, an extra doc, or the projects seed. Commit the regenerated `data/` with the source commits in the message.
To add a project to the parts list, add its `name` and `tagline` to `generator/projects.seed.json`, then regenerate
and `stack-parts --write`.

Beyond a project's README and best practices, a seed may bundle further files under `extra_docs` (a map of slug to
path in the project); each lands in `data/docs/<id>/<slug>.md` and in the project's docs list, and a missing file is
skipped, not an error. WayneUI's entry bundles its MIGRATING.md as the `migrating` doc.

A seed entry with `"private": true` is a private stack project (PEREGRINE and Citrus today): the generator reads nothing from its
folder and bundles no docs for it (border class C11), so the public bundle carries its name and one-line purpose only.
Its entry in `data/projects.json` is built, with no package, version or PHP floor, and carries `"private": true`.

The generator reads each project's folder from beside the other repos, so a stale clone gives stale docs. WayneUI's
development happens on its GitLab repository and the checked-out copy is only a mirror of it: fast-forward the local
wayne-ui clone to that repository's main before a resync.

Hand-written guides live in `generator/guides/`, one Markdown file per slug, served as `advisor://guide/<slug>`.
Edit them there, then run `content:generate`.

## Catch stale bundled docs

`composer content:drift` compares `data/` with a checkout of the stack repos and exits 1 when they no longer agree.
It takes the folder from `ADVISOR_STACK_DIR`; without it, it prints how to run it and exits 1:

    ADVISOR_STACK_DIR=<folder holding the stack repos> composer content:drift

It writes nothing. On drift it lists the files that moved; regenerate with `composer content:generate` and review
the diff before committing.

The GitLab job `content-drift` does the same in CI: it clones the repos listed in `data/projects.json` with the job
token, puts them in one folder, sets `ADVISOR_STACK_DIR` and runs the check. It is manual or scheduled and allowed
to fail, so it cannot block main. Run the drift check before every tag: a release must carry docs that still match
the repos it advises on.

## Releasing

ADVISOR is public, so its bundle must not carry internal names. The public-posture test always checks generic shapes;
private strings are loaded from a denylist file named by `ADVISOR_PRIVATE_DENYLIST`, kept outside the repository (in
CI, a masked file-type variable). See "Releasing" in the README.

1. Move the lines under `## [Unreleased]` in `CHANGELOG.md` (Keep a Changelog) to a new `## [X.Y.Z] - YYYY-MM-DD`
   heading.
2. With the denylist file present, regenerate: `php bin/advisor content:generate --sources=<stack folder>`, then
   `composer ci` (the public-posture test must pass).
3. Both pipelines green for that commit. Run a secrets scan of the history.
4. Tag `X.Y.Z` (no `v`) on git.wayne.edu. Its push mirror carries the tag to GitHub, and Packagist picks it up from there.
5. A release needs a maintainer's approval. Never move or delete a published tag.

## Things that trip people up

- Native Windows and macOS are covered by the GitHub `native-os` workflow (doctor's stdio check and the stdio tests); the full `composer ci` runs on Linux only. Its first green run on main was 43577372340 (2026-11-14, Windows and macOS, PHP 8.3 and 8.5); a red run there means native Windows or macOS broke.
- A client's `.mcp.json` starts a program on the developer's machine, so it is never committed.

## The front page

`site/` is the static front page, for `https://advisor.apps.wayne.edu/` on Citadel, served through a small raw-PHP
`deploy/` layer generated with Squire.

## Who maintains it

The stack maintainer (a role, not a named person), Wayne State University Enterprise Applications. To reach them,
open an issue on git.wayne.edu. Internal runbook (accounts, tokens, mirrors, the release denylist): ask Enterprise
Applications.
