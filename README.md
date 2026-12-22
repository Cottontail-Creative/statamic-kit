# Cottontail Statamic Kit

Shared configuration, preview protection, sitemap smoke tests and a Forge deploy stub for Cottontail Statamic sites. This Composer library contains no layouts, design system, content-sync command or SEO addon configuration.

Requires PHP **8.4+** with `ext-dom` and Statamic **6.45+ within 6.x**, plus Statamic's normal PHP extensions. The kit suite uses Orchestra Testbench, Pest **5**, and Pint. Sites choose and license their own SEO addon; `statamic-template` uses SEO Pro by default, with Aardvark SEO permitted where appropriate.

## Install in a site

Add these exact entries to the site's `composer.json`, merging them with its existing entries:

```json
{
    "repositories": [
        {
            "type": "vcs",
            "url": "https://github.com/Cottontail-Creative/statamic-kit",
            "name": "cottontail/statamic-kit"
        }
    ],
    "require": {
        "cottontail/statamic-kit": "^0.1.0"
    }
}
```

The repository's `name` field lets the shared Renovate preset identify the package. Installation is from public Git tags and needs no registry account or token.

```sh
herd composer update cottontail/statamic-kit --with-all-dependencies
herd php artisan vendor:publish --tag=cottontail-kit-config
```

Laravel discovers `Cottontail\StatamicKit\ServiceProvider` automatically. Publishing is optional: defaults work without a copied config. The publish tag creates `config/cottontail-kit.php`. Published settings remain the site's responsibility and are not overwritten on package updates.

## Configuration

These are all kit config keys. The provider reads them after packages register and before providers boot, so the CP setting affects whether Statamic registers its CP routes. Use these keys or their environment variables for the three managed Statamic settings; the kit applies them over the corresponding `config/statamic` values.

| Kit config key | Environment variable | Default | Effect |
| --- | --- | --- | --- |
| `cottontail-kit.site_env` | `SITE_ENV` | `null` | Only exact `production` disables preview protection. Empty, unset, `preview`, staging names and `Production` remain protected. |
| `cottontail-kit.redirect_trailing_slash` | `COTTONTAIL_REDIRECT_TRAILING_SLASH` | `false` | Opt in to slashless URLs and early SEO-addon redirects, before Statamic's PHP static-cache middleware. |
| `cottontail-kit.cp_enabled` | `CP_ENABLED` | `false` | Sets `statamic.cp.enabled`; explicitly enable it for local editing or the Forge CP. |
| `cottontail-kit.pro_enabled` | `STATAMIC_PRO_ENABLED` | `false` | Sets `statamic.editions.pro`; enabling it does not supply a license. |
| `cottontail-kit.static_caching_strategy` | `STATAMIC_STATIC_CACHING_STRATEGY` | `full` | Sets `statamic.static_caching.strategy`; `half` selects Statamic's application cache and literal `null` disables caching. |

The provider also appends `Cottontail\StatamicKit\StaticCaching\NoindexReplacer` once to `statamic.static_caching.replacers`, preserving existing replacers. Other Statamic settings remain intact, including cache exclusions and strategy definitions. Statamic's `full` strategy uses its file driver and `public/static` directory by default.

`CP_ENABLED` is Statamic's actual variable. `STATAMIC_CP_ENABLED` does not control the CP. Even though this kit defaults it off, the public production deployment must explicitly set `CP_ENABLED=false`.

### Local development and tests

Full-measure caching is on by default, so an already-cached page can hide local edits. For local work use:

```dotenv
SITE_ENV=preview
CP_ENABLED=true
STATAMIC_PRO_ENABLED=false
STATAMIC_STATIC_CACHING_STRATEGY=null
```

These are non-secret examples, not a file shipped by this package. Tests and templates may also disable caching with the environment variable or `config(['cottontail-kit.static_caching_strategy' => null])` before the application boots. Setting the final Statamic config key to `null` before resolving the cache driver works inside an already-booted test app.

Clear existing full-measure files **before** switching away from `full`; changing the variable alone cannot stop a web server from serving old files. After editing local environment settings, clear Laravel's config cache, explicitly clear the previous full cache, and clear the other application caches:

```sh
herd php artisan config:clear
STATAMIC_STATIC_CACHING_STRATEGY=full herd php please static:clear
herd php artisan optimize:clear
```

For a site using a custom full-cache path, keep that path configured while clearing it. Never share a generated static directory between production and preview deployments.

### Preview protection and production cutover

Outside production:

- Every response returned through Laravel's HTTP kernel carries `X-Robots-Tag: noindex, nofollow`, including HTML, RSS/Atom, JSON, XML, downloads, streams, redirects, rendered errors and PHP-served cache hits. A listener on Laravel's final `RequestHandled` event covers routes outside the `web` groups too, replacing any existing robots header on previews.
- `/robots.txt` returns `User-agent: *` and `Disallow: /`, with a plain-text content type and `no-store` caching.
- The replacer inserts `<meta name="robots" content="noindex, nofollow">` into the HTML before Statamic writes the full-measure cache file. It also protects the first visitor's response.
- `InjectNoindex` wraps both the Laravel `web` and `statamic.web` middleware groups to cover plain Laravel routes and uncached Statamic HTML, including disabled caching, uncacheable pages and POST responses. Applying protection more than once leaves exactly one kit noindex tag, including when the cache replacer also runs.

The HTML5 parser handles omitted head tags and avoids mistaking tags inside comments or JavaScript for real robots metadata. It can normalize preview markup formatting. JSON, XML, plain text and binary bodies are not rewritten. Streaming bodies are never read or buffered; their preview protection comes from the response header. In exact `SITE_ENV=production`, the kit leaves response bodies and headers byte-for-byte unchanged, including any site-supplied `X-Robots-Tag`. Header protection is automatically registered as a compatible fix to the existing preview policy; consumers need no code changes.

In production, `/robots.txt` returns `User-agent: *`, `Allow: /`, and a `Sitemap:` line with an absolute URL. The default sitemap is `url('/sitemap.xml')`, resolved at request time. Set `COTTONTAIL_SITEMAP_URL` or published config `cottontail-kit.robots.sitemap` to override it; `null` or an empty string omits the line. Both environments return plain text with `no-store` caching. The controller reads `cottontail-kit.site_env` on each request, so changing environments does not require rebuilding the route cache.

Set published config `cottontail-kit.robots.enabled` to `false` to register no kit robots route (default: `true`). Rebuild the route cache when changing this option, and supply your own production and preview robots policies.

**Delete the skeleton's `public/robots.txt` in every consuming site.** A web server serves that file before Laravel can reach the kit route. `statamic-template` must retain this regression test:

```php
it('keeps robots under application control', function () {
    expect(is_file(public_path('robots.txt')))->toBeFalse();
});
```

When changing `SITE_ENV`, rebuild configuration caches and clear/rebuild full-measure HTML before serving the new environment. A production HTML file already on disk bypasses PHP and cannot be repaired by middleware. The Forge stub clears application and static caches before warming; public hosting must apply the same ordering. Only an approved production cutover sets `SITE_ENV=production`; the CP server and previews retain a non-production value. These crawler directives are not access control.

**Direct nginx/static-file responses bypass the HTTP kernel.** Full-measure cache files contain HTML metadata, not HTTP headers, so the kit cannot add `X-Robots-Tag` when nginx serves them without PHP. This also applies to directly served feeds, downloads and other assets. On Laravel Cloud previews, configure the environment's edge response header as `X-Robots-Tag: noindex, nofollow`; the edge adds it even when the origin serves a static file. Keep that setting until approved production cutover, then change the edge policy to `index, follow` alongside `SITE_ENV=production` and the cache rebuild. Other nginx hosts need an equivalent server or proxy response-header policy covering static responses. The kit's production behavior does not change hosting-level headers.

### Trailing-slash redirects (opt-in)

Enable this when the site's canonical URLs are slashless:

```dotenv
COTTONTAIL_REDIRECT_TRAILING_SLASH=true
```

Or set `redirect_trailing_slash` to `true` in published `config/cottontail-kit.php`. Rebuild the configuration cache after changing it. The provider prepends `Cottontail\StatamicKit\Http\Middleware\RedirectTrailingSlash` to both `web` and `statamic.web`, ahead of Statamic's static-cache middleware. No application middleware registration is needed with this flag.

For GET and HEAD, `/contact/?page=2` returns one **301** to `/contact?page=2`. The root `/` and other HTTP methods pass through. The original query string is preserved, including repeated parameters and encoding.

Before normalizing, the middleware looks for an active SEO Pro or Aardvark SEO redirect using both slashed and slashless source spellings. A matching rule wins even when its source still renders a page, including slashless requests. For example, `/portfolio/` with a rule from `/portfolio` to `/projects` goes directly to `/projects` with the rule's status code. Exact requested spelling takes priority within an addon; SEO Pro takes priority if both addons are installed. Lookups use the request's Statamic site; Aardvark's `disable_redirects` setting is honored. SEO Pro wildcard and entry destinations are supported. Neither addon is required: integration is detected with `class_exists`.

Local path-only redirect chains are collapsed, preserving the first rule's status. Cyclic or excessively long chains fall back to slash normalization. External targets and targets containing queries or fragments are returned directly. Incoming query parameters are appended before any fragment, even if SEO Pro's own query-preservation setting is disabled. Keep configured destinations canonical and avoid redirect chains involving external URLs or query-specific targets. These early lookups do not record addon hit/error statistics.

This is an **opt-in minor addition** under [the version rules](RELEASING.md#version-rules): existing consumers need no code changes and retain their current URL behavior. Enabling it automatically could break sites that deliberately use trailing slashes or rely on an addon redirect applying only after a 404. When adopting the kit middleware, remove any equivalent site middleware and its registration to avoid competing policies.

Clear old full-measure files when enabling this option or changing redirect rules, then warm the canonical destinations. PHP middleware cannot intercept a file nginx serves directly. Configure hosting so trailing-slash requests and legacy redirect sources reach Laravel before the static-file lookup; exclude legacy sources from warming/caching. A blanket nginx slash-removal redirect can introduce an extra hop before an addon redirect, so it does not replace this middleware. The kit tests exercise actual full-measure files through PHP; verify direct nginx behavior in the consuming site's hosting environment.

The kit suite does not install either paid SEO addon. Middleware tests fake the addon lookup; adapter tests inject doubles for each addon's public repository/facade API, including active flags, both source spellings and site scoping. No fake classes are defined in addon namespaces, so the remaining suite exercises `class_exists` with both addons absent. Consumer verification with the installed addon remains a release check.

## Sitemap smoke tests

Use the trait in a Pest test file that already extends the site's Laravel test case:

```php
use Cottontail\StatamicKit\Testing\SmokeTestsSitemap;

uses(SmokeTestsSitemap::class);

it('serves every sitemap page', function () {
    $this->assertEveryRouteInSitemapReturns200();
});
```

The public method is `assertEveryRouteInSitemapReturns200(string $sitemap = '/sitemap.xml'): void`. Pass another path if needed. The site's addon must generate the sitemap and the fixture must contain published pages. If the addon disables its sitemap in previews, set up this smoke test with the site's production sitemap configuration and keep separate preview-protection tests.

The trait follows URL sitemaps and nested indexes, accepts the standard sitemap namespace or no namespace, ignores image-extension URLs, and requests each unique page through Laravel's **local test kernel**. Absolute URLs keep their host, scheme and query without contacting a live server. Every sitemap and page must return exactly 200; redirects fail. Empty or malformed sitemaps, invalid locations, DTDs and recursive index cycles fail with an explanatory assertion.

## Pint and security advisories

Sites can use the kit's `pint.json` directly:

```sh
herd php vendor/bin/pint --config=vendor/cottontail/statamic-kit/pint.json --test
```

It selects Pint's Laravel preset and excludes generated/dependency directories. See [Pint's configuration documentation](https://laravel.com/php/docs/13.x/pint#configuring-pint).

This library requires `roave/security-advisories: dev-latest` for development. It blocks dependency resolution for known vulnerable versions. Composer's audit is also run in CI. [Roave publishes the advisory constraints on its `latest` development branch](https://packagist.org/packages/roave/security-advisories). Consuming sites can retain Composer's default stable minimum: the explicit `dev-latest` constraint allows the advisory dependency without lowering stability globally. Use the kit's `^0.1.0` release constraint.

Composer does **not** install a dependency's `require-dev` packages in the consuming site. Each site must install its own tools, for example:

```json
{
    "require-dev": {
        "laravel/pint": "^1.33",
        "pestphp/pest": "^5.4",
        "roave/security-advisories": "dev-latest"
    },
    "config": {
        "allow-plugins": {
            "pestphp/pest-plugin": true
        }
    },
    "prefer-stable": true
}
```

Merge this with existing site config. Keep PHP 8.4 patched: current advisory constraints may reject older 8.4 patch releases. Use the template's tested Laravel/Pest versions; this kit's Testbench suite currently runs against Laravel 13.

## Statamic Pro and Git integration

Local-only editing can use Core in production. Pro may be enabled for local development with `STATAMIC_PRO_ENABLED=true`; a site that runs Core publicly must restrict this local Pro use to control-panel features such as users and revisions, and must not depend on Pro-only frontend features such as multisite, REST or GraphQL.

Cottontail's policy is that **every site with a live editing CP has its own Statamic Pro license**, because those edits reach Git through Pro's built-in Git integration. Charge that license to the site. Set the site's `STATAMIC_LICENSE_KEY` through its deployment environment, never in a repository or report. Paid SEO addons also need the site's own license. See [Statamic's licensing guidance](https://statamic.dev/getting-started/licensing).

There is no `content:sync` command. Statamic owns Git commits, pushes and failures. The kit does not publish or replace `config/statamic/git.php`. The site's Forge CP checklist must configure these Statamic-owned settings:

| Environment variable | Statamic config key | Forge CP purpose |
| --- | --- | --- |
| `STATAMIC_GIT_ENABLED` | `statamic.git.enabled` | Enable Git integration on the CP server; leave it off on the public runtime. |
| `STATAMIC_GIT_AUTOMATIC` | `statamic.git.automatic` | Automatically commit after saves/deletes. |
| `STATAMIC_GIT_PUSH` | `statamic.git.push` | Enable pushing commits from the CP server; upstream default is off. |
| `STATAMIC_GIT_DISPATCH_DELAY` | `statamic.git.dispatch_delay` | Delay in **minutes**; use zero for the synchronous queue. |
| `STATAMIC_GIT_QUEUE_CONNECTION` | `statamic.git.queue_connection` | Choose the configured queue; delayed jobs need a queue/worker supporting delays. |
| `STATAMIC_GIT_USER_NAME` | `statamic.git.user.name` | Fallback commit author name; set per deployment. |
| `STATAMIC_GIT_USER_EMAIL` | `statamic.git.user.email` | Fallback commit author address; keep real addresses out of this kit. |

Retain the site's tracked-path configuration and prefix the commit command's **subject** with `[BOT]`:

```php
// The commands entry in the site's config/statamic/git.php:
'commands' => [
    '{{ git }} add {{ paths }}',
    '{{ git }} -c "user.name={{ name }}" -c "user.email={{ email }}" commit -m "[BOT] {{ message }}"',
],
```

The prefix must be on the first line because Forge exposes the subject to the deploy script. Follow [Statamic's Git automation setup](https://statamic.dev/control-panel/git-automation) for the write-enabled deploy key, upstream branch, tracked paths and queue configuration. The template must verify a CP save commits and pushes against a throwaway local bare Git remote before release.

## Forge deploy stub

`stubs/deploy.sh` is a starting point for the licensed Forge CP server's **standard, in-place deployment**. After the initial clone and Composer installation, copy its contents into the site's deploy script. It requires the existing checkout so pending CP edits can be committed there. It rejects a Forge release-directory deployment. Aidan owns the Forge server, domain and Cloudflare Access setup; this package does not create or modify them.

| Variable read by the stub | Required/default | Meaning |
| --- | --- | --- |
| `FORGE_DEPLOY_MESSAGE` | Optional, empty | Any literal `[BOT]` causes an immediate successful exit. Manual deploys can omit it. |
| `FORGE_SITE_PATH` | Required | Existing site checkout. |
| `FORGE_SITE_BRANCH` | `main` | Branch pulled from `origin`. |
| `FORGE_PHP` | `php` | PHP executable; configure the site for PHP 8.4. |
| `FORGE_COMPOSER` | `composer` | Composer executable. |
| `FORGE_RELEASE_DIRECTORY` | Must be empty/unset | A nonempty value indicates an unsupported release checkout. |

Forge supplies these variables; see its [deployment documentation](https://laravel.com/forge/docs/sites/deployments). The stub does not need the site's secret environment values exported into the shell.

For ordinary code changes the stub first checks that `please git:commit` is available; otherwise it stops with guidance to enable `STATAMIC_GIT_ENABLED` and check application configuration. It then synchronously flushes pending CP edits. Statamic can return success even when Git fails, so the stub requires the entire checkout to be clean afterward. Remaining changes stop deployment with guidance to check Git identity, hooks and tracked paths. Keep unrelated work and untracked files out of the deployment checkout.

The stub pulls with `--rebase --no-autostash`, then checks the configured upstream for unpushed commits. Any remaining commits are pushed with ordinary `git push` before installing production Composer dependencies. This handles a CP push rejected because the remote was ahead. A failed push or rebase stops deployment; resolve it before retrying. The checkout must have the correct upstream configured. No reset, forced push or automatic stash is used.

After installation it clears Laravel caches, the Stache and static files. It boots the Artisan kernel to read `statamic.static_caching.strategy` from the actual application configuration, then warms only when that value is not `null`. A CP server can set `STATAMIC_STATIC_CACHING_STRATEGY=null` and skip warming, so it does not need a warmer bypass through Cloudflare Access. When caching is enabled, warming still needs the configured site URL to be reachable with the intended environment. Add the site's frontend build and Forge's PHP-FPM reload snippet at their marked locations.

## Developing the kit

From this repository, using Herd's PHP 8.4:

```sh
herd composer install
herd composer validate --strict
herd composer audit
herd php vendor/bin/pint --test
herd php vendor/bin/pest
bash -n stubs/deploy.sh
```

`composer format`, `composer lint`, and `composer test` run Pint, Pint's check mode, and Pest respectively. The library intentionally ignores `composer.lock`; site applications commit their own lockfiles. Development tests write only disposable files under `.phpunit.cache` or the system temporary directory.

The package workflow runs on every push and pull request with PHP 8.4 and SHA-pinned actions. Tests include actual Statamic full-measure files on disk with the fallback middleware disabled, cached and uncached HTML, both environment values, robots routing, nested sitemaps and simulated deploy commands. No SEO addon is installed in the kit tests. The consumer template must separately prove operation with SEO Pro and with no SEO addon, including its missing-static-robots guard and actual Git integration.

See [CHANGELOG.md](CHANGELOG.md) and [RELEASING.md](RELEASING.md). This kit is [MIT licensed](LICENSE); Statamic and addon licenses are separate.
