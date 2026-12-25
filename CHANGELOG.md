# Changelog

All notable changes to `laravel-docs` will be documented in this file.

## v2.0.2 - 2026-12-25

- `docs:sync` reads files at the commit a ref resolved to, so a sync right after a push no longer stores outdated content that is never corrected.
- A file that can't be stored, e.g. because its front matter isn't valid YAML, no longer keeps the version's other files from syncing. The error names the file.
- A queued sync that waits for another sync of the same project no longer fails on a worker with one try, which cancelled the rest of the chain.
- An empty git tree or a missing local folder no longer deletes the project's root files, such as its README.
- Unquoted numbers in the `seo` front matter, like `title: 2026`, no longer throw.
- Refs with a `#` or other special characters are encoded.

**Upgrading:** nothing to change. A document that was stored with outdated content before this release is only corrected once its file changes, or when you delete the document and run `docs:sync` again.

<!-- Release notes generated using configuration in .github/release.yml at 3b9b2dcd057bbdfcd4e3f65daa19e741fb8c0465 -->
### What's Changed

#### Other Changes

* Keep docs:sync from storing stale files or stopping on one bad file by @francoism90 in https://github.com/foxws/laravel-docs/pull/44

**Full Changelog**: https://github.com/foxws/laravel-docs/compare/v2.0.1...v2.0.2

## v2.0.1 - 2026-11-23

- The `local` driver skips symlinked files, and only reads files whose real path is inside the project's base path. The base path itself may still be a symlink.

**Upgrading:** symlinked docs are no longer synced, and the next `docs:sync` removes the ones synced before. The `github` driver is unchanged.

<!-- Release notes generated using configuration in .github/release.yml at 926fc6de7848c6f345db15fd7d35e29cef9bf683 -->
### What's Changed

#### Other Changes

* Harden the workflows by @francoism90 in https://github.com/foxws/laravel-docs/pull/40
* Keep the local driver inside its base path by @francoism90 in https://github.com/foxws/laravel-docs/pull/41

**Full Changelog**: https://github.com/foxws/laravel-docs/compare/v2.0.0...v2.0.1

## v2.0.0 - 2026-11-19

This release requires PHP 8.5 or newer and Laravel 13. PHP 8.4 and Laravel 12 are no longer supported, and PHP 8.6 is now tested in CI. Stay on the previous major version if you still run PHP 8.4 or Laravel 12.

<!-- Release notes generated using configuration in .github/release.yml at a959b58f187c1931a253da37742ccee78f80a4cc -->
### What's Changed

#### Other Changes

* Drop PHP 8.4 and add PHP 8.6 by @francoism90 in https://github.com/foxws/laravel-docs/pull/39

**Full Changelog**: https://github.com/foxws/laravel-docs/compare/v1.9.0...v2.0.0

## v1.9.0 - 2026-11-12

<!-- Release notes generated using configuration in .github/release.yml at main -->
### What's Changed

#### Other Changes

* fix: harden docs:sync and cut sync queries by @francoism90 in https://github.com/foxws/laravel-docs/pull/37
* fix: resolve slug collisions and read searchable words as booleans by @francoism90 in https://github.com/foxws/laravel-docs/pull/38

**Full Changelog**: https://github.com/foxws/laravel-docs/compare/v1.8.2...v1.9.0

## v1.8.2 - 2026-10-14

<!-- Release notes generated using configuration in .github/release.yml at main -->
### What's Changed

#### Other Changes

* Add Laravel Boost tip to README and docs by @francoism90 in https://github.com/foxws/laravel-docs/pull/36

**Full Changelog**: https://github.com/foxws/laravel-docs/compare/v1.8.1...v1.8.2

## v1.8.1 - 2026-10-08

<!-- Release notes generated using configuration in .github/release.yml at main -->
### What's Changed

#### Other Changes

* fix: keep syncing other versions and projects after a GitHub error by @francoism90 in https://github.com/foxws/laravel-docs/pull/35

**Full Changelog**: https://github.com/foxws/laravel-docs/compare/v1.8.0...v1.8.1

## v1.8.0 - 2026-10-08

<!-- Release notes generated using configuration in .github/release.yml at main -->
### What's Changed

#### Other Changes

* feat: sync each project's README, CHANGELOG and NEWS as documents by @francoism90 in https://github.com/foxws/laravel-docs/pull/34

**Full Changelog**: https://github.com/foxws/laravel-docs/compare/v1.7.0...v1.8.0

## v1.7.0 - 2026-10-08

<!-- Release notes generated using configuration in .github/release.yml at main -->
### What's Changed

#### Other Changes

* feat: render GitHub alerts as callouts by @francoism90 in https://github.com/foxws/laravel-docs/pull/32
* fix: give type coverage enough memory to finish by @francoism90 in https://github.com/foxws/laravel-docs/pull/33

**Full Changelog**: https://github.com/foxws/laravel-docs/compare/v1.6.0...v1.7.0

## v1.6.0 - 2026-10-07

<!-- Release notes generated using configuration in .github/release.yml at main -->
### What's Changed

#### Other Changes

* test: give the default version a fixed name so it can't collide by @francoism90 in https://github.com/foxws/laravel-docs/pull/30
* feat: render :::note, :::tip and :::warning callout blocks by @francoism90 in https://github.com/foxws/laravel-docs/pull/31

**Full Changelog**: https://github.com/foxws/laravel-docs/compare/v1.5.1...v1.6.0

## v1.5.1 - 2026-10-02

<!-- Release notes generated using configuration in .github/release.yml at main -->
### What's Changed

#### Other Changes

* docs: add the foxws.nl homepage group, a hero lead and a clearer introduction by @francoism90 in https://github.com/foxws/laravel-docs/pull/27
* Raise PHPStan to level 8, and skip discovery for projects without a repository by @francoism90 in https://github.com/foxws/laravel-docs/pull/29

**Full Changelog**: https://github.com/foxws/laravel-docs/compare/v1.5.0...v1.5.1

## v1.5.0 - 2026-09-26

#### Upgrade notes

- When no version is marked default, `Project::defaultVersion()` now falls back to the newest version by version number (`1.10.0` above `1.9.0`, a leading `v` ignored), not the first registered. Names that aren't version numbers (e.g. `latest`) rank below any that are.
- Removing the default version (`docs:versions:remove`, `DeleteVersion`) now marks the newest remaining version as the default.
- `Version` queries now return a `Foxws\Docs\Collections\VersionCollection` (extends Eloquent's `Collection`) with a `newest()` method.
- New commands: `docs:projects:list`, `docs:versions:list` and `docs:documents:list`.

<!-- Release notes generated using configuration in .github/release.yml at main -->
### What's Changed

#### Other Changes

* feat: add list commands for projects, versions and documents by @francoism90 in https://github.com/foxws/laravel-docs/pull/25
* fix: fall back to the most recent version when no default is set by @francoism90 in https://github.com/foxws/laravel-docs/pull/26

**Full Changelog**: https://github.com/foxws/laravel-docs/compare/v1.4.0...v1.5.0

## v1.4.0 - 2026-09-26

<!-- Release notes generated using configuration in .github/release.yml at main -->
### What's Changed

#### Other Changes

* feat: default title pattern to app name and search prefix to docs_ by @francoism90 in https://github.com/foxws/laravel-docs/pull/23
* feat: add requires_versions option and remove commands for projects and versions by @francoism90 in https://github.com/foxws/laravel-docs/pull/24

**Full Changelog**: https://github.com/foxws/laravel-docs/compare/v1.3.4...v1.4.0

#### Upgrade notes

- `docs.search.index_prefix` now defaults to `docs_` (was `foxws_`). If you use an index-based Scout engine, set `DOCS_SEARCH_PREFIX=foxws_` or re-import with `php artisan scout:import "Foxws\Docs\Models\Document"`.
- `docs.seo.title_pattern` now defaults to `'%s — '.env('APP_NAME', 'Laravel')` (was `'%s — Foxws'`). Override with `DOCS_SEO_TITLE_PATTERN`.
- New `docs.sync.requires_versions` (default `true`): `docs:projects:add --sync` no longer registers a `latest`/`main` version for GitHub projects. Set `DOCS_REQUIRES_VERSIONS=false` to keep the old behaviour.
- New commands: `docs:versions:remove` and `docs:projects:remove`.

## v1.3.4 - 2026-09-25

<!-- Release notes generated using configuration in .github/release.yml at ae76d8babcb152ca3981289ea6ef7f8bad4429e2 -->
### What's Changed

#### Other Changes

* fix: store front matter slugs without surrounding slashes by @francoism90 in https://github.com/foxws/laravel-docs/pull/22

**Full Changelog**: https://github.com/foxws/laravel-docs/compare/v1.3.3...v1.3.4

## v1.3.3 - 2026-09-22

<!-- Release notes generated using configuration in .github/release.yml at main -->
### What's Changed

#### Bug Fixes

* fix: retry transient GitHub CDN/API 404s during docs:sync by @francoism90 in https://github.com/foxws/laravel-docs/pull/21

**Full Changelog**: https://github.com/foxws/laravel-docs/compare/v1.3.2...v1.3.3

## v1.3.2 - 2026-09-17

<!-- Release notes generated using configuration in .github/release.yml at main -->
### What's Changed

#### Bug Fixes

* fix: don't prune/mark synced on an empty raw git tree by @francoism90 in https://github.com/foxws/laravel-docs/pull/20

**Full Changelog**: https://github.com/foxws/laravel-docs/compare/v1.3.1...v1.3.2

## v1.3.1 - 2026-09-16

<!-- Release notes generated using configuration in .github/release.yml at main -->
### What's Changed

#### Bug Fixes

* Let resolveSeoDescription() accept a pre-rendered html excerpt source by @francoism90 in https://github.com/foxws/laravel-docs/pull/19

**Full Changelog**: https://github.com/foxws/laravel-docs/compare/v1.3.0...v1.3.1

## v1.3.0 - 2026-09-16

<!-- Release notes generated using configuration in .github/release.yml at main -->
### What's Changed

#### Enhancements

* Add Document::resolveSeoDescription() by @francoism90 in https://github.com/foxws/laravel-docs/pull/18

**Full Changelog**: https://github.com/foxws/laravel-docs/compare/v1.2.0...v1.3.0

## v1.2.0 - 2026-09-16

<!-- Release notes generated using configuration in .github/release.yml at main -->
### What's Changed

#### Enhancements

* Add queued, overlap-protected docs:sync by @francoism90 in https://github.com/foxws/laravel-docs/pull/17

**Full Changelog**: https://github.com/foxws/laravel-docs/compare/v1.1.0...v1.2.0

## v1.1.0 - 2026-09-15

<!-- Release notes generated using configuration in .github/release.yml at main -->
### What's Changed

#### Other Changes

* Add Project::versionOrDefault() to resolve a version by name by @francoism90 in https://github.com/foxws/laravel-docs/pull/16

**Full Changelog**: https://github.com/foxws/laravel-docs/compare/v1.0.1...v1.1.0

## v1.0.1 - 2026-09-15

### Fixed

- `Document::title` now uses prefix matching instead of full-text search. Postgres full-text search matches whole, stemmed words, so a search-as-you-type query like "insta" never surfaced a document titled "Installation" — it now does.

## v1.0.0 - 2026-09-15

First release.

A headless package that pulls a package's `docs/*.md` folder — from GitHub, or a local folder for a project with no repository of its own yet — into queryable `Project`/`Version`/`Document` Eloquent models. There is no bundled frontend or theme; the consuming application owns all rendering.

**Highlights**

- Register projects via `docs:projects:add`, versions via `docs:versions:add` — no config array to maintain.
- `docs:sync` pulls each version's `docs/` folder, auto-discovers the latest GitHub release as the default version, and prunes old ones.
- Per-document front matter (`title`, `order`, `section`, `searchable`, `seo`) and a project-level `metadata` block synced from the index document.
- Full-text search via Laravel Scout, gated by config and a per-document `searchable` flag.
- Swap in your own `Project`/`Version`/`Document` subclasses via config — no forking required.

See [docs/index.md](docs/index.md) for the full guide.
