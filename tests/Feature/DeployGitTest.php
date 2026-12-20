<?php

use Illuminate\Support\Facades\File;
use Symfony\Component\Process\Process;

beforeEach(function (): void {
    $this->gitDirectory = dirname(__DIR__, 2).'/.phpunit.cache/deploy-git-'.uniqid();
    File::makeDirectory($this->gitDirectory, 0755, true);
    $this->gitEnv = [
        'GIT_CONFIG_GLOBAL' => '/dev/null',
        'GIT_CONFIG_NOSYSTEM' => '1',
        'GIT_AUTHOR_NAME' => false,
        'GIT_AUTHOR_EMAIL' => false,
        'GIT_COMMITTER_NAME' => false,
        'GIT_COMMITTER_EMAIL' => false,
    ];
    $this->gitRun = function (array $command, string $directory): string {
        return (new Process($command, $directory, $this->gitEnv))->mustRun()->getOutput();
    };
    ($this->gitRun)(['git', 'init', '--bare', 'remote.git'], $this->gitDirectory);
    ($this->gitRun)(['git', 'init', '-b', 'main', 'site'], $this->gitDirectory);
    $this->gitSite = $this->gitDirectory.'/site';
    ($this->gitRun)(['git', 'config', 'user.name', 'Fixture'], $this->gitSite);
    ($this->gitRun)(['git', 'config', 'user.email', 'fixture@example.test'], $this->gitSite);
    File::makeDirectory($this->gitSite.'/content');
    File::put($this->gitSite.'/content/page.md', 'Original');
    ($this->gitRun)(['git', 'add', 'content'], $this->gitSite);
    ($this->gitRun)(['git', 'commit', '-m', 'Initial'], $this->gitSite);
    ($this->gitRun)(['git', 'remote', 'add', 'origin', $this->gitDirectory.'/remote.git'], $this->gitSite);
    ($this->gitRun)(['git', 'push', '-u', 'origin', 'main'], $this->gitSite);

    // A minimal real Laravel bootstrap exercises the stub's config reader.
    foreach (['bootstrap/cache', 'config/statamic', 'storage/framework/cache', 'storage/framework/views'] as $directory) {
        File::makeDirectory($this->gitSite.'/'.$directory, 0755, true);
    }
    symlink(dirname(__DIR__, 2).'/vendor', $this->gitSite.'/vendor');
    File::append($this->gitSite.'/.git/info/exclude', "\n/bootstrap/\n/config/\n/storage/\n/vendor\n");
    File::put($this->gitSite.'/bootstrap/app.php', '<?php return Illuminate\\Foundation\\Application::configure(basePath: dirname(__DIR__))->withMiddleware()->withExceptions()->create();');
    File::put($this->gitSite.'/config/statamic/static_caching.php', "<?php return ['strategy' => env('STATAMIC_STATIC_CACHING_STRATEGY', 'full')];");

    // Reproduce Statamic's successful exit even when its underlying Git command fails.
    File::put($this->gitDirectory.'/php', <<<'BASH'
#!/usr/bin/env bash
set -eu
printf '%s\n' "$*" >> "$COTTONTAIL_TEST_LOG"
case "$*" in
    'please help git:commit --no-interaction')
        [[ "${COTTONTAIL_TEST_GIT_DISABLED:-0}" != 1 ]] ;;
    'please git:commit --no-interaction')
        git add content
        git commit -m '[BOT] Pending content' || true
        git push || true ;;
    '-r '*) exec "$COTTONTAIL_TEST_REAL_PHP" -d display_errors=stderr "$@" ;;
esac
BASH);
    chmod($this->gitDirectory.'/php', 0755);
    File::put($this->gitDirectory.'/composer', "#!/usr/bin/env bash\nexit 0\n");
    chmod($this->gitDirectory.'/composer', 0755);
    $this->gitDeploy = function (array $overrides = []): Process {
        $process = new Process(['bash', dirname(__DIR__, 2).'/stubs/deploy.sh'], $this->gitSite, array_replace($this->gitEnv, [
            'FORGE_SITE_PATH' => $this->gitSite,
            'FORGE_SITE_BRANCH' => 'main',
            'FORGE_DEPLOY_MESSAGE' => 'Deploy code',
            'FORGE_RELEASE_DIRECTORY' => false,
            'FORGE_PHP' => $this->gitDirectory.'/php',
            'FORGE_COMPOSER' => $this->gitDirectory.'/composer',
            'COTTONTAIL_TEST_LOG' => $this->gitDirectory.'/commands.log',
            'COTTONTAIL_TEST_REAL_PHP' => PHP_BINARY,
            'STATAMIC_STATIC_CACHING_STRATEGY' => 'full',
        ], $overrides));
        $process->run();

        return $process;
    };
});

afterEach(function (): void {
    File::deleteDirectory($this->gitDirectory);
});

it('fails clearly when a swallowed commit failure leaves staged content', function (): void {
    ($this->gitRun)(['git', 'config', 'user.name', ''], $this->gitSite);
    ($this->gitRun)(['git', 'config', 'user.email', ''], $this->gitSite);
    File::put($this->gitSite.'/content/page.md', 'Pending');
    $process = ($this->gitDeploy)();

    expect($process->getExitCode())->toBe(1)
        ->and($process->getErrorOutput())->toContain('Git identity', 'hooks')
        ->and(($this->gitRun)(['git', 'status', '--porcelain'], $this->gitSite))->toContain('M  content/page.md');
});

it('rebases and pushes pending content when the remote is ahead', function (): void {
    ($this->gitRun)(['git', 'clone', '-b', 'main', $this->gitDirectory.'/remote.git', 'other'], $this->gitDirectory);
    $other = $this->gitDirectory.'/other';
    File::put($other.'/code.txt', 'New code');
    ($this->gitRun)(['git', 'add', 'code.txt'], $other);
    ($this->gitRun)(['git', '-c', 'user.name=Fixture', '-c', 'user.email=fixture@example.test', 'commit', '-m', 'Code update'], $other);
    ($this->gitRun)(['git', 'push'], $other);
    File::put($this->gitSite.'/content/page.md', 'Pending');

    $process = ($this->gitDeploy)();

    $this->assertSame(0, $process->getExitCode(), $process->getOutput().$process->getErrorOutput());
    expect(trim(($this->gitRun)(['git', 'rev-list', '--count', '@{u}..HEAD'], $this->gitSite)))->toBe('0')
        ->and(File::get($this->gitSite.'/code.txt'))->toBe('New code')
        ->and(File::get($this->gitDirectory.'/commands.log'))->toContain('static:warm')
        ->and(($this->gitRun)(['git', '--git-dir='.$this->gitDirectory.'/remote.git', 'show', 'main:content/page.md'], $this->gitDirectory))->toBe('Pending');
});

it('fails clearly before committing when Git integration is disabled', function (): void {
    $process = ($this->gitDeploy)(['COTTONTAIL_TEST_GIT_DISABLED' => '1']);

    expect($process->getExitCode())->toBe(1)
        ->and($process->getErrorOutput())->toContain('STATAMIC_GIT_ENABLED')
        ->and(File::get($this->gitDirectory.'/commands.log'))->not->toContain("\nplease git:commit");
});

it('skips warming when static caching is disabled', function (): void {
    $process = ($this->gitDeploy)(['STATAMIC_STATIC_CACHING_STRATEGY' => 'null']);

    $this->assertSame(0, $process->getExitCode(), $process->getOutput().$process->getErrorOutput());
    expect(File::get($this->gitDirectory.'/commands.log'))->not->toContain('static:warm');
});

it('exits for BOT commits before touching a real checkout', function (): void {
    File::put($this->gitSite.'/content/page.md', 'Pending');
    $process = ($this->gitDeploy)(['FORGE_DEPLOY_MESSAGE' => '[BOT] Content saved']);

    expect($process->getExitCode())->toBe(0)
        ->and(File::exists($this->gitDirectory.'/commands.log'))->toBeFalse()
        ->and(($this->gitRun)(['git', 'status', '--porcelain'], $this->gitSite))->toContain(' M content/page.md');
});

it('fails if the push after rebasing is rejected', function (): void {
    File::put($this->gitDirectory.'/remote.git/hooks/pre-receive', "#!/usr/bin/env bash\nexit 1\n");
    chmod($this->gitDirectory.'/remote.git/hooks/pre-receive', 0755);
    File::put($this->gitSite.'/content/page.md', 'Pending');
    $process = ($this->gitDeploy)();

    expect($process->getExitCode())->not->toBe(0)
        ->and(File::get($this->gitDirectory.'/commands.log'))->not->toContain('optimize:clear');
});
