<?php declare(strict_types=1);

use Composer\Semver\Semver;
use Hihaho\RectorRules\Set\HihahoSetList;
use Rector\Set\ValueObject\SetList;
use SanderMuller\RectorPreset\Preset;
use SanderMuller\RectorPreset\Tests\Support\BuilderInspector;

it('autoloads the Preset entry point', function (): void {
    expect(class_exists(Preset::class))->toBeTrue();
});

it('requires the Rector minor this package version mirrors', function (): void {
    $composer = json_decode((string) file_get_contents(dirname(__DIR__, 2) . '/composer.json'), true, flags: JSON_THROW_ON_ERROR);

    assert(is_array($composer) && is_array($composer['require'] ?? null));

    expect($composer['require']['rector/rector'] ?? null)->toBe('~2.9.2');
});

/*
 * hihaho/rector-rules has this preset as a dev dependency. Without git history, as in a Dependabot run,
 * Composer gives that root package the version "1.0.0+no-version-set". Semver ignores the part after
 * the plus sign, so the conflict has to let the real 1.0.0 through as well. Detection refuses that one.
 */
it('conflicts with old hihaho/rector-rules versions, but not with a checkout that has no version', function (string $version, bool $conflicts): void {
    $composer = json_decode((string) file_get_contents(dirname(__DIR__, 2) . '/composer.json'), true, flags: JSON_THROW_ON_ERROR);

    assert(is_array($composer) && is_array($composer['conflict'] ?? null) && is_string($composer['conflict']['hihaho/rector-rules'] ?? null));

    expect(Semver::satisfies($version, $composer['conflict']['hihaho/rector-rules']))->toBe($conflicts);
})->with([
    ['0.22.0', true],
    ['1.0.0+no-version-set', false],
    ['1.1.0', true],
    ['1.2.0', true],
    ['1.2.1', false],
]);

it('builds both presets through the public entry point', function (): void {
    $app = new BuilderInspector(Preset::app(detect: false));
    $package = new BuilderInspector(Preset::package(detect: false));

    expect($app->get('containerCacheDirectory'))->toBe(realpath(dirname(__DIR__, 2)) . '/.cache/phpstan')
        ->and($app->sets())->not->toContain(SetList::CODING_STYLE)
        ->and($package->sets())->toContain(SetList::CODING_STYLE);
});

it('passes withoutSets through the public entry point', function (): void {
    $app = new BuilderInspector(Preset::app());
    $withoutHihaho = new BuilderInspector(Preset::package(withoutSets: [HihahoSetList::ALL]));

    expect($app->sets())->toContain(HihahoSetList::ALL)
        ->and($withoutHihaho->sets())->not->toContain(HihahoSetList::ALL);
})->group('extensions');
