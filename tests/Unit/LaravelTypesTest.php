<?php declare(strict_types=1);

use Hihaho\RectorRules\Rector\CodeQuality\RemoveUnnecessaryNullsafeOperatorRector;
use Hihaho\RectorRules\Set\HihahoSetList;
use SanderMuller\RectorPreset\Internal\Profile;
use SanderMuller\RectorPreset\Preset;
use SanderMuller\RectorPreset\Tests\Support\BuilderInspector;
use SanderMuller\RectorPreset\Tests\Support\PresetHarness;

beforeEach(function (): void {
    $this->root = PresetHarness::temporaryRoot();
});

afterEach(function (): void {
    PresetHarness::remove($this->root);
});

/**
 * @return array{config: string, bootstrap: string}
 */
function installLaravelExtension(string $root, string $package): array
{
    return [
        'config' => PresetHarness::installFile($root, $package, 'extension.neon'),
        'bootstrap' => PresetHarness::installFile($root, $package, 'bootstrap.php'),
    ];
}

/**
 * @param list<string> $withoutSets
 * @return array<int|string, mixed>
 */
function skipsWithLaravelExtension(string $root, array $withoutSets = [], ?bool $laravelTypes = null, string $hihahoVersion = '1.10.0.0'): array
{
    installLaravelExtension($root, 'larastan/larastan');
    $project = PresetHarness::project($root, ['larastan/larastan', 'hihaho/rector-rules'], packageVersions: ['hihaho/rector-rules' => $hihahoVersion]);

    return new BuilderInspector(
        PresetHarness::build(Profile::App, $project, withoutSets: $withoutSets, laravelTypes: $laravelTypes),
    )->skip();
}

it('loads the installed extension into the app preset', function (string $package): void {
    $files = installLaravelExtension($this->root, $package);

    $inspector = new BuilderInspector(PresetHarness::build(Profile::App, PresetHarness::project($this->root, [$package])));

    expect($inspector->get('phpstanConfigs'))->toBe([$files['config']])
        ->and($inspector->get('bootstrapFiles'))->toBe([$files['bootstrap']]);
})->with(['larastan/larastan', 'calebdw/phpstan-laravel']);

it('loads phpstan-laravel only, when both are installed', function (): void {
    installLaravelExtension($this->root, 'larastan/larastan');
    $files = installLaravelExtension($this->root, 'calebdw/phpstan-laravel');
    $project = PresetHarness::project($this->root, ['larastan/larastan', 'calebdw/phpstan-laravel']);

    $inspector = new BuilderInspector(PresetHarness::build(Profile::App, $project));

    expect($inspector->get('phpstanConfigs'))->toBe([$files['config']])
        ->and($inspector->get('bootstrapFiles'))->toBe([$files['bootstrap']]);
});

it('loads nothing when the extension is off or not installed', function (Profile $profile, array $installed, bool $detect, ?bool $laravelTypes): void {
    installLaravelExtension($this->root, 'larastan/larastan');
    /** @var list<string> $installed */
    $project = PresetHarness::project($this->root, $installed);

    $inspector = new BuilderInspector(PresetHarness::build($profile, $project, detect: $detect, laravelTypes: $laravelTypes));

    expect($inspector->get('phpstanConfigs'))->toBeEmpty()
        ->and($inspector->get('bootstrapFiles'))->toBeEmpty();
})->with([
    'not installed' => [Profile::App, [], true, null],
    'laravelTypes: false' => [Profile::App, ['larastan/larastan'], true, false],
    'detect: false' => [Profile::App, ['larastan/larastan'], false, null],
    'package() by default' => [Profile::Package, ['larastan/larastan'], true, null],
]);

it('loads the extension into the package preset with laravelTypes: true', function (): void {
    $files = installLaravelExtension($this->root, 'larastan/larastan');
    $project = PresetHarness::project($this->root, ['larastan/larastan']);

    $inspector = new BuilderInspector(PresetHarness::build(Profile::Package, $project, laravelTypes: true));

    expect($inspector->get('phpstanConfigs'))->toBe([$files['config']]);
});

it('adds the rector-rules extension when the installed release has one', function (): void {
    $files = installLaravelExtension($this->root, 'larastan/larastan');
    $project = PresetHarness::project($this->root, ['larastan/larastan', 'hihaho/rector-rules']);

    $before = new BuilderInspector(PresetHarness::build(Profile::App, $project));
    $hihaho = PresetHarness::installFile($this->root, 'hihaho/rector-rules', 'extension.neon');
    $after = new BuilderInspector(PresetHarness::build(Profile::App, $project));

    expect($before->get('phpstanConfigs'))->toBe([$files['config']])
        ->and($after->get('phpstanConfigs'))->toBe([$files['config'], $hihaho]);
})->group('extensions');

// The Pest check reads the working directory, which is this repository.
it('keeps the Pest.php search limit next to the extension', function (): void {
    $files = installLaravelExtension($this->root, 'larastan/larastan');
    $project = PresetHarness::project($this->root, ['larastan/larastan', 'pestphp/pest-plugin-rector']);

    $inspector = new BuilderInspector(PresetHarness::build(Profile::App, $project));

    expect($inspector->get('phpstanConfigs'))->toBe([
        dirname(__DIR__, 2) . '/resources/pest-config-paths.neon',
        $files['config'],
    ]);
})->group('extensions');

it('skips the nullsafe rule of rector-rules below 1.11 when its set and the extension are both on', function (): void {
    expect(skipsWithLaravelExtension($this->root))->toContain(RemoveUnnecessaryNullsafeOperatorRector::class)
        ->and(skipsWithLaravelExtension($this->root, hihahoVersion: '1.11.0.0'))->not->toContain(RemoveUnnecessaryNullsafeOperatorRector::class)
        ->and(skipsWithLaravelExtension($this->root, laravelTypes: false))->not->toContain(RemoveUnnecessaryNullsafeOperatorRector::class)
        ->and(skipsWithLaravelExtension($this->root, withoutSets: [HihahoSetList::ALL]))->not->toContain(RemoveUnnecessaryNullsafeOperatorRector::class);
})->group('extensions');

it('is on by default in app() and off in package()', function (string $method, bool $default): void {
    expect(new ReflectionParameter([Preset::class, $method], 'laravelTypes')->getDefaultValue())->toBe($default);
})->with([['app', true], ['package', false]]);
