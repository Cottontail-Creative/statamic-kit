# Changelog

## Unreleased

## 1.0.0 - 2026-12-22

The post-pilot stable contract. No changes are required in sites on 0.1.x.

### Fixed

- Mark every PHP-served preview response with `X-Robots-Tag: noindex, nofollow`, including RSS/Atom, JSON/XML, streams, downloads, redirects, rendered errors and static-cache hits. Register the header policy automatically at the HTTP kernel's final response event without buffering streams or changing production responses. Document the nginx bypass limitation and Laravel Cloud's edge header for directly served files.

### Added

- Opt-in `RedirectTrailingSlash` middleware (`COTTONTAIL_REDIRECT_TRAILING_SLASH=true`) sends GET/HEAD trailing-slash paths to slashless URLs in one 301, preserving queries and leaving `/` and other methods untouched. Active SEO Pro or Aardvark SEO redirects take priority before PHP static-cache hits, without a hard addon dependency. Includes local-chain resolution, Testbench coverage and nginx cache guidance. Defaults remain unchanged, making this a compatible minor addition.

## 0.1.0 - 2026-12-20

### Fixed

- Make the Forge stub check Git command availability and uncommitted changes, push remaining commits after rebasing, and skip warming when static caching is disabled. Clarify stable Composer constraints and the PHP-FPM reload handoff.
- Serve production `robots.txt` with allow-all and a configurable sitemap, evaluate environment policy at request time, and allow sites to opt out of the kit route.
- Protect plain Laravel `web` routes on previews as well as Statamic routes, preserving a single kit noindex tag and the existing full-measure cached HTML.

### Added

- Auto-discovered service provider and optional published config for PHP 8.4 and Statamic 6.45+.
- Control panel and Pro disabled by default, with `CP_ENABLED` and `STATAMIC_PRO_ENABLED` opt-ins; full-measure static caching enabled by default.
- Independent preview protection: a Statamic replacer writes noindex metadata into cached HTML, middleware protects uncached HTML, and a route serves disallow-all robots outside exact `SITE_ENV=production`.
- Sitemap smoke-test trait supporting URL sitemaps, nested indexes, duplicate detection and actionable failure assertions.
- Forge deploy stub with `[BOT]` early exit, pending-content commit before rebase, cache clearing/warming and fail-fast behavior.
- Shared Pint configuration, development security advisories, and PHP 8.4 CI running Composer audit, Pint and Pest.
- Configuration, local-development, licensing, Git integration and release documentation.

No content-sync command or SEO addon configuration is included. Consumer-template integration remains a release gate.
