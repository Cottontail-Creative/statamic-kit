<?php

use Illuminate\Support\Facades\File;
use Symfony\Component\Process\Process;

beforeEach(function (): void {
    $this->deployDirectory = dirname(__DIR__, 2).'/.phpunit.cache/deploy-'.uniqid();
    $this->deploySite = $this->deployDirectory.'/site with spaces';
    $this->deployBin = $this->deployDirectory.'/bin with spaces';
    $this->deployLog = $this->deployDirectory.'/commands.log';

    File::makeDirectory($this->deploySite, 0755, true);
    File::makeDirectory($this->deployBin, 0755, true);

    $fakeCommand = <<<'BASH'
#!/usr/bin/env bash
set -euo pipefail
[[ "$PWD" == "$COTTONTAIL_TEST_SITE" ]] || exit 98
case "${0##*/}" in
    php|"php 8.4") command=php ;;
    composer|"composer 2") command=composer ;;
    git) command=git ;;
    *) exit 99 ;;
esac
printf '%s\n' "$command $*" >> "$COTTONTAIL_TEST_LOG"
if [[ "$command $*" == "${COTTONTAIL_TEST_FAIL_COMMAND:-}" ]]; then
    exit 17
fi
BASH;

    foreach (['php', 'php 8.4', 'composer', 'composer 2', 'git'] as $command) {
        File::put($this->deployBin.'/'.$command, $fakeCommand);
        chmod($this->deployBin.'/'.$command, 0755);
    }

    $this->runDeploy = function (array $overrides = []): Process {
        $process = new Process(
            ['bash', dirname(__DIR__, 2).'/stubs/deploy.sh'],
            $this->deployDirectory,
            array_replace([
                'PATH' => $this->deployBin.PATH_SEPARATOR.getenv('PATH'),
                'FORGE_DEPLOY_MESSAGE' => 'Deploy code',
                'FORGE_SITE_PATH' => $this->deploySite,
                'FORGE_SITE_BRANCH' => 'main',
                'FORGE_PHP' => $this->deployBin.'/php 8.4',
                'FORGE_COMPOSER' => $this->deployBin.'/composer 2',
                'FORGE_RELEASE_DIRECTORY' => false,
                'COTTONTAIL_TEST_SITE' => $this->deploySite,
                'COTTONTAIL_TEST_LOG' => $this->deployLog,
                'COTTONTAIL_TEST_FAIL_COMMAND' => false,
            ], $overrides)
        );
        $process->run();

        return $process;
    };
});

afterEach(function (): void {
    File::deleteDirectory($this->deployDirectory);
});

it('exits for BOT commits before requiring a site path or running any command', function ($message): void {
    $process = ($this->runDeploy)([
        'FORGE_DEPLOY_MESSAGE' => $message,
        'FORGE_SITE_PATH' => false,
    ]);

    expect($process->getExitCode())->toBe(0)
        ->and($process->getOutput())->toContain('nothing to deploy')
        ->and(File::exists($this->deployLog))->toBeFalse();
})->with(['[BOT] Content saved', 'Updated content [BOT]', "[BOT] Content saved\nCo-authored content"]);

it('commits pending content before pulling and clears caches before warming', function (): void {
    $process = ($this->runDeploy)();

    expect($process->getExitCode())->toBe(0)
        ->and(file($this->deployLog, FILE_IGNORE_NEW_LINES))->toBe([
            'php please git:commit --no-interaction',
            'git pull --rebase --no-autostash origin main',
            'composer install --no-dev --no-interaction --prefer-dist --optimize-autoloader',
            'php artisan optimize:clear --no-interaction',
            'php please stache:clear --no-interaction',
            'php please static:clear --no-interaction',
            'php please static:warm --no-interaction',
        ]);
});

it('supports manual deploys and the selected Forge branch', function (): void {
    $process = ($this->runDeploy)([
        'FORGE_DEPLOY_MESSAGE' => false,
        'FORGE_PHP' => false,
        'FORGE_COMPOSER' => false,
        'FORGE_SITE_BRANCH' => 'preview',
    ]);

    expect($process->getExitCode())->toBe(0)
        ->and(File::get($this->deployLog))->toContain('git pull --rebase --no-autostash origin preview');
});

it('stops immediately when a deployment step fails', function ($failedCommand, $expectedCalls): void {
    $process = ($this->runDeploy)(['COTTONTAIL_TEST_FAIL_COMMAND' => $failedCommand]);
    $commands = file($this->deployLog, FILE_IGNORE_NEW_LINES);

    expect($process->getExitCode())->toBe(17)
        ->and($commands)->toHaveCount($expectedCalls)
        ->and(end($commands))->toBe($failedCommand);
})->with([
    ['php please git:commit --no-interaction', 1],
    ['git pull --rebase --no-autostash origin main', 2],
    ['composer install --no-dev --no-interaction --prefer-dist --optimize-autoloader', 3],
    ['php artisan optimize:clear --no-interaction', 4],
    ['php please stache:clear --no-interaction', 5],
    ['php please static:clear --no-interaction', 6],
    ['php please static:warm --no-interaction', 7],
]);

it('rejects release-directory deployments before changing anything', function (): void {
    $process = ($this->runDeploy)(['FORGE_RELEASE_DIRECTORY' => '/unused/release']);

    expect($process->getExitCode())->toBe(1)
        ->and($process->getErrorOutput())->toContain('Use a standard deployment')
        ->and(File::exists($this->deployLog))->toBeFalse();
});

it('requires the Forge checkout path rather than deploying from an accidental working directory', function (): void {
    $process = ($this->runDeploy)(['FORGE_SITE_PATH' => false]);

    expect($process->getExitCode())->not->toBe(0)
        ->and($process->getErrorOutput())->toContain('Forge must provide the existing site checkout path')
        ->and(File::exists($this->deployLog))->toBeFalse();
});
