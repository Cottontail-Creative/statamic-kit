# Releasing statamic-kit

Release immutable Git tags from `main`. Sites install the public VCS repository with a version constraint, and Renovate delivers updates. There is no Packagist publishing step or token requirement.

## Version rules

- Patch: compatible bug fix.
- Minor: compatible addition; existing consumers require no code changes.
- Major: any change requiring a consuming site to change its own code, including config keys, middleware behavior, trait API or deploy-script contract.
- Apply these rules even before 1.0. Do not label a breaking change as a 0.x minor. The initial bootstrap release is `v0.1.0`; keep bootstrap releases below 1.0 and hold any breaking release until the pilot work is ready for the first major.
- Never move or delete a published tag. Fix a bad release with a new version.

## 1. Prepare and validate the candidate

Work inside the kit repository. Before the session's first GitHub operation, run:

```sh
gh auth status
```

The active account must be `aidanweltner`. If it is not, stop; Aidan switches it with `gh auth switch -u aidanweltner`. Do not switch accounts in automation.

Verify the branch, working tree and SSH remote:

```sh
git status --short --branch
git remote get-url origin
git fetch origin --tags
```

Use `main` and `aidanweltner:Cottontail-Creative/statamic-kit.git`. Resolve unrelated local changes before continuing. Bring the candidate up to date without force-pushing.

Update `CHANGELOG.md`: move the intended changes from `Unreleased` to `## [0.1.0] - YYYY-MM-DD` for the first release, and leave an empty `Unreleased` section for future work. Check that README config/env tables and consumer examples match the candidate. Version comes from the Git tag; do not add a hardcoded Composer `version` field.

```sh
herd composer install
herd composer validate --strict
herd composer audit
herd php vendor/bin/pint --test
herd php vendor/bin/pest
bash -n stubs/deploy.sh
git diff --check
```

Use a patched PHP 8.4. Refresh the advisory metapackage when preparing a later release with `herd composer update roave/security-advisories --with-all-dependencies`, then rerun the checks. The library's local lockfile is ignored.

## 2. Validate the consumer before tagging

Do not tag until `statamic-template` exists and its fixture passes against this candidate. Work in a disposable template clone so path-repository overrides never reach the template's committed `composer.json`:

```sh
cottontail_fixture_dir=$(mktemp -d /private/tmp/cottontail-statamic-release.XXXXXX)
git clone aidanweltner:Cottontail-Creative/statamic-template.git "$cottontail_fixture_dir/template"
cd "$cottontail_fixture_dir/template"
herd composer config repositories.kit-candidate path /Users/aidanweltner/cottontail-sites/kits/statamic-kit
herd composer require 'cottontail/statamic-kit:@dev' --with-all-dependencies --no-interaction
```

The path repository must take precedence over the ordinary VCS repository. Confirm Composer installed the candidate from the local kit path. This override is only for the disposable clone.

Follow the template README for its local environment and run its full CI-equivalent checks: Node 24/pnpm 12 frontend install/build, Composer audit, Pint, Pest, static warming and Unlighthouse against the locally served fixture. The basic commands include:

```sh
nvm use 24
pnpm install --frozen-lockfile
pnpm build
herd composer audit
herd php vendor/bin/pint --config=vendor/cottontail/statamic-kit/pint.json --test
herd php vendor/bin/pest
```

Before tagging, record these results with the candidate and template commit SHAs in the workspace's kit report:

- `SITE_ENV=preview` and unset: every fixture HTML page and its full-measure file contain noindex; `/robots.txt` disallows all; `public/robots.txt` is absent.
- `SITE_ENV=production`: the kit adds no noindex; the site's SEO output remains intact. With the kit robots route enabled, `/robots.txt` returns `User-agent: *`, `Allow: /`, and an absolute `Sitemap:` URL (default `/sitemap.xml`). Verify any configured sitemap override or deliberate omission.
- Clear config/route/static caches between environment runs. Start the fixture server with the same environment used by the warmer, then run `herd php please static:warm` and the template's Unlighthouse command. Do not warm against a live site.
- Repeat preview protection with SEO Pro installed and with it removed in the disposable fixture. Run the sitemap smoke test in the configuration that supplies a real sitemap.
- Enable Pro and Git integration locally and verify a CP save commits and pushes against a throwaway **local bare Git remote**, with `[BOT]` in the commit subject. Confirm the deploy stub skips that message. No real hosting is needed for this check.
- Verify the deploy stub stops when `git:commit` is unavailable or leaves changes, pushes remaining commits after rebasing, and skips warming with `STATAMIC_STATIC_CACHING_STRATEGY=null`. Full caching is required for the public-cache fixture checks above, not for the CP server; an uncached CP does not need a warmer bypass through Cloudflare Access.

If a check fails, fix it in the kit or template as appropriate and rerun the affected checks before releasing. Do not bypass a failing consumer by tagging first.

## 3. Commit, verify hosted CI, and publish the immutable tag

Return to the kit directory. Commit only the reviewed release changes and push `main` through its SSH remote. For the first release:

```sh
cd /Users/aidanweltner/cottontail-sites/kits/statamic-kit
git add CHANGELOG.md
git commit -m "Release v0.1.0"
git push origin main
gh run list -R Cottontail-Creative/statamic-kit --commit "$(git rev-parse HEAD)" --limit 5
```

If release preparation also changed other reviewed files, stage those explicitly with the changelog. Check the `Tests` workflow for this exact commit; use `gh run watch <run-id> -R Cottontail-Creative/statamic-kit --exit-status` and require success. Verify that the consumer's matching CI is green too.

Ensure the tag does not already exist locally or remotely:

```sh
git tag --list v0.1.0
git ls-remote --tags origin refs/tags/v0.1.0
```

If either command returns a tag, stop and choose the next appropriate version. Otherwise:

```sh
git tag -a v0.1.0 -m "Release v0.1.0"
git push origin v0.1.0
```

Use the chosen version in all commands for later releases. Never force-push or reuse the tag.

## 4. Verify installation and hand off

In the disposable fixture, remove the candidate repository override and require the released constraint:

```sh
herd composer config --unset repositories.kit-candidate
herd composer require 'cottontail/statamic-kit:^0.1.0' --with-all-dependencies --no-interaction
herd composer show cottontail/statamic-kit
herd php vendor/bin/pest
```

Verify that Composer resolves the Git tag through the public VCS URL, not the local path. Run the consumer's complete CI again with the tagged package. Update the real template's dependency/lockfile through its normal workflow, and record the tag, SHAs and green run links in the workspace report. Sites receive package updates through Renovate; do not patch every site manually.

If a released version is defective, retain its tag, prepare a corrected version and repeat the checks. Installing a known previous compatible tag can be tested in the disposable fixture before any production rollback is considered.
