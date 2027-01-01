<?php declare(strict_types=1);

use Hihaho\RectorRules\Rector\CodeQuality\FacadeToHelperFunctionRector;
use Rector\CodingStyle\Rector\Assign\SplitDoubleAssignRector;
use SanderMuller\RectorPreset\Internal\Profile;
use SanderMuller\RectorPreset\Tests\Support\PresetHarness;
use Symfony\Component\Process\PhpExecutableFinder;
use Symfony\Component\Process\Process;

/*
 * Runs the real Rector binary with each preset on a copy of a fixture project. This proves what the
 * unit tests cannot: that every set file resolves, that no skipped rule is missing, and that Rector
 * accepts the config as a whole (for example the level-method check).
 *
 * The extensions this package detects are dev dependencies here. Exceptions: Rector 2.9.5 and later
 * bundle rector-laravel, and a test uses a stub for Larastan and phpstan-laravel. The CI job
 * "without extensions" removes them and runs this file again, which proves the class_exists() guards.
 */

function copyFixture(string $fixture, string $target): void
{
    $source = __DIR__ . '/../Fixtures/' . $fixture;
    $items = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($source, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::SELF_FIRST,
    );

    foreach ($items as $item) {
        assert($item instanceof SplFileInfo);
        $destination = $target . '/' . substr($item->getPathname(), strlen($source) + 1);
        $item->isDir() ? @mkdir($destination, recursive: true) : copy($item->getPathname(), $destination);
    }
}

/**
 * Runs Rector in dry-run mode and normalises its JSON output.
 *
 * Rector exits with 0 when nothing changes and 2 when a dry run finds changes. When laravel/pao
 * detects an AI agent, it replaces Rector's JSON with its own agent format, which reports config
 * errors under "fatal_errors". Both formats are accepted.
 *
 * @return array{exit: int, changed_files: int, changed: list<string>, errors: list<string>}
 */
function runRector(string $projectRoot, string $presetCall): array
{
    $packageRoot = dirname(__DIR__, 2);
    writePresetConfig($projectRoot, $presetCall);

    $process = new Process(
        [(string) new PhpExecutableFinder()->find(), '-d', 'error_reporting=' . (E_ALL & ~E_DEPRECATED & ~E_USER_DEPRECATED), $packageRoot . '/vendor/bin/rector', 'process', '--dry-run', '--output-format=json', '--no-progress-bar', '--config=' . $projectRoot . '/rector.php'],
        $packageRoot,
        timeout: 300,
    );
    $process->run();

    $result = json_decode($process->getOutput(), true);

    if (! is_array($result)) {
        return [
            'exit' => (int) $process->getExitCode(),
            'changed_files' => -1,
            'changed' => [],
            'errors' => [trim($process->getErrorOutput() . "\n" . $process->getOutput())],
        ];
    }

    $errors = [];

    foreach ([...(array) ($result['errors'] ?? []), ...(array) ($result['fatal_errors'] ?? [])] as $error) {
        $message = is_string($error) ? $error : (string) json_encode($error);

        if (! str_starts_with($message, 'Deprecated: ') && ! str_starts_with($message, 'PHP Deprecated: ')) {
            $errors[] = $message;
        }
    }

    // prefer-lowest installs old transitive packages that print PHP deprecations in Rector's worker
    // processes. Those are not preset errors.
    $stderr = trim((string) preg_replace('/^(PHP )?Deprecated: .*$\\R?/m', '', $process->getErrorOutput()));

    if ($stderr !== '') {
        $errors[] = $stderr;
    }

    /** @var list<string> $changed */
    $changed = $result['changed_files'] ?? [];

    return [
        'exit' => (int) $process->getExitCode(),
        'changed_files' => count($changed),
        'changed' => $changed,
        'errors' => $errors,
    ];
}

/**
 * Runs Rector in dry-run mode and returns the first line of each warning it prints.
 *
 * Rector prints its warnings, for example about a skipped rule that no set registers, only in the
 * console format. laravel/pao forces the JSON format when it detects an AI agent, so PAO_DISABLE
 * turns it off.
 *
 * @return list<string>
 */
function rectorWarnings(string $projectRoot, string $presetCall): array
{
    $packageRoot = dirname(__DIR__, 2);
    writePresetConfig($projectRoot, $presetCall);

    $process = new Process(
        [(string) new PhpExecutableFinder()->find(), '-d', 'error_reporting=' . (E_ALL & ~E_DEPRECATED & ~E_USER_DEPRECATED), $packageRoot . '/vendor/bin/rector', 'process', '--dry-run', '--output-format=console', '--no-progress-bar', '--config=' . $projectRoot . '/rector.php'],
        $packageRoot,
        ['PAO_DISABLE' => '1'],
        timeout: 300,
    );
    $process->run();

    expect($process->getExitCode())->toBeIn([0, 2], $process->getOutput() . $process->getErrorOutput());

    preg_match_all('/^\s*\[WARNING\].*$/m', $process->getOutput() . "\n" . $process->getErrorOutput(), $matches);

    return array_map(trim(...), $matches[0]);
}

/**
 * Preset::package() reads the composer.json of this repository. This call reads the one in the fixture copy.
 */
function packagePresetCall(): string
{
    $harness = '\\' . PresetHarness::class;

    return "{$harness}::build(\\" . Profile::class . "::Package, {$harness}::project(__DIR__, ['laravel/framework']))->withPhpSets(php84: true)";
}

function writePresetConfig(string $projectRoot, string $presetCall): void
{
    $config = <<<PHP
        <?php declare(strict_types=1);

        use SanderMuller\\RectorPreset\\Preset;

        return {$presetCall};
        PHP;
    file_put_contents($projectRoot . '/rector.php', $config);
}

beforeEach(function (): void {
    $this->root = PresetHarness::temporaryRoot();
});

afterEach(function (): void {
    PresetHarness::remove($this->root);
});

it('boots the package preset on a package project', function (): void {
    copyFixture('package-project', $this->root);

    $result = runRector($this->root, 'Preset::package(projectRoot: __DIR__)->withPhpSets(php84: true)');

    expect($result['errors'])
        ->toBeEmpty()
        ->and($result['exit'])->toBeIn([0, 2]);
});

it('boots the app preset on a Laravel app and never touches migrations or bootstrap/cache', function (): void {
    copyFixture('laravel-app', $this->root);

    $result = runRector($this->root, 'Preset::app(projectRoot: __DIR__)->withPhpSets(php84: true)');

    $touched = array_filter(
        $result['changed'],
        static fn (string $file): bool => str_contains($file, 'database/migrations') || str_contains($file, 'bootstrap/cache'),
    );

    expect($result['errors'])
        ->toBeEmpty()
        ->and($result['exit'])->toBeIn([0, 2])
        ->and($result['changed_files'])->toBeGreaterThan(0)
        ->and($touched)
        ->toBeEmpty();
});

it('proves the fixture migration would change if it were scanned', function (): void {
    copyFixture('laravel-app', $this->root);

    $result = runRector($this->root, "Preset::app(projectRoot: __DIR__)->withPaths([__DIR__ . '/database/migrations'])");

    expect($result['errors'])
        ->toBeEmpty()
        ->and($result['changed'])->toHaveCount(1)
        ->and($result['changed'][0])->toContain('database/migrations');
});

it('accepts withTypeCoverageDocblockLevel() on the app preset', function (): void {
    copyFixture('laravel-app', $this->root);

    $result = runRector($this->root, 'Preset::app(projectRoot: __DIR__)->withTypeCoverageDocblockLevel(2)');

    expect($result['errors'])
        ->toBeEmpty();
});

it('rejects withTypeCoverageDocblockLevel() on the package preset unless typeDeclarationDocblocks is off', function (): void {
    copyFixture('package-project', $this->root);

    $rejected = runRector($this->root, 'Preset::package(projectRoot: __DIR__)->withTypeCoverageDocblockLevel(2)');
    $accepted = runRector($this->root, 'Preset::package(projectRoot: __DIR__, typeDeclarationDocblocks: false)->withTypeCoverageDocblockLevel(2)');

    expect(implode("\n", $rejected['errors']))->toContain('type declaration docblocks')
        ->and($accepted['errors'])
        ->toBeEmpty();
});

it('runs the preset without a Rector warning', function (string $fixture, string $presetCall): void {
    copyFixture($fixture, $this->root);

    expect(rectorWarnings($this->root, $presetCall))->toBeEmpty();
})->with([
    'package' => ['package-project', 'Preset::package(projectRoot: __DIR__)->withPhpSets(php84: true)'],
    'app' => ['laravel-app', 'Preset::app(projectRoot: __DIR__)->withPhpSets(php84: true)'],
]);

it('rewrites plain PHP to a facade only in a package that uses Laravel package discovery', function (): void {
    copyFixture('package-project', $this->root);
    file_put_contents($this->root . '/src/Cleaner.php', <<<'PHP'
        <?php declare(strict_types=1);

        namespace Fixture\Package;

        final class Cleaner
        {
            public function clean(string $path): void
            {
                unlink($path);
            }
        }

        PHP);

    $withoutDiscovery = runRector($this->root, packagePresetCall());

    file_put_contents($this->root . '/composer.json', '{"extra": {"laravel": {"providers": ["Fixture\\\\Package\\\\Provider"]}}}');
    $withDiscovery = runRector($this->root, packagePresetCall());

    expect($withoutDiscovery['errors'])
        ->toBeEmpty()
        ->and(implode("\n", $withoutDiscovery['changed']))->not->toContain('src/Cleaner.php')
        ->and($withDiscovery['errors'])
        ->toBeEmpty()
        ->and(implode("\n", $withDiscovery['changed']))->toContain('src/Cleaner.php')
        ->and(rectorWarnings($this->root, packagePresetCall()))
        ->toBeEmpty();
})->group('extensions');

it('proves the warning check sees a skipped rule that no set registers', function (): void {
    copyFixture('laravel-app', $this->root);

    // The app preset turns codingStyle off, and only that set registers this rule.
    $warnings = rectorWarnings(
        $this->root,
        'Preset::app(projectRoot: __DIR__)->withPhpSets(php84: true)->withSkip([' . SplitDoubleAssignRector::class . '::class])',
    );

    expect(implode("\n", $warnings))->toContain('never registered');
});

it('boots the README example', function (): void {
    copyFixture('laravel-app', $this->root);

    $readmeExample = <<<'PHP'
        Preset::app(projectRoot: __DIR__, unskip: [Rector\Php74\Rector\Property\RestoreDefaultNullToNullableTypePropertyRector::class])
                ->withPhpSets(php84: true)
                ->withSkip([__DIR__ . '/app/Models/Example.php'])
                ->withFluentCallNewLine(false)
        PHP;

    $result = runRector($this->root, $readmeExample);

    expect($result['errors'])
        ->toBeEmpty();
});

it('makes Rector load the Laravel extension and run its bootstrap file', function (): void {
    copyFixture('laravel-app', $this->root);
    $output = $this->root . '/bootstrap-output';
    PresetHarness::installFile($this->root, 'larastan/larastan', 'extension.neon', "parameters:\n    earlyTerminatingFunctionCalls:\n        - from_extension_neon\n");
    // Rector gives a bootstrap file the PHPStan container, so this writes what Rector read from the config above.
    PresetHarness::installFile(
        $this->root,
        'larastan/larastan',
        'bootstrap.php',
        '<?php file_put_contents(' . var_export($output, true) . ", implode(',', \$container->getParameter('earlyTerminatingFunctionCalls')));",
    );
    $harness = '\\' . PresetHarness::class;

    $result = runRector($this->root, "{$harness}::build(\\" . Profile::class . "::App, {$harness}::project(__DIR__, ['larastan/larastan']))->withPhpSets(php84: true)");

    expect($result['errors'])
        ->toBeEmpty()
        ->and($result['exit'])->toBeIn([0, 2])
        ->and($output)->toBeFile()
        ->and((string) file_get_contents($output))->toContain('from_extension_neon');
});

it('applies the opt-in rules of rector-rules, also when the project registers them itself', function (string $ownRules): void {
    copyFixture('laravel-app', $this->root);
    $file = $this->root . '/app/Models/CachedValue.php';
    file_put_contents($file, <<<'PHP'
        <?php declare(strict_types=1);

        namespace App\Models;

        use Illuminate\Support\Facades\Cache;

        final class CachedValue
        {
            public function get(): mixed
            {
                return Cache::get('key');
            }
        }

        PHP);

    $result = runRector($this->root, 'Preset::app(projectRoot: __DIR__)->withPaths([__DIR__ . "/app/Models/CachedValue.php"])' . $ownRules);

    expect($result['errors'])
        ->toBeEmpty()
        ->and($result['changed'])->toHaveCount(1);
})->with([
    'preset only' => '',
    'registered twice' => '->withRules([\\' . FacadeToHelperFunctionRector::class . '::class])',
])->group('extensions');
