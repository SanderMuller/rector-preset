<?php declare(strict_types=1);

use Hihaho\RectorRules\Set\HihahoSetList;
use Pest\Rector\Set\PestSetList as OfficialPestSetList;
use Rector\PHPUnit\Set\PHPUnitSetList;
use Rector\Set\ValueObject\SetList;
use Rector\Symfony\Set\SymfonySetList;
use RectorLaravel\Rector\Coalesce\ApplyDefaultInsteadOfNullCoalesceRector;
use RectorLaravel\Rector\MethodCall\ReplaceServiceContainerCallArgRector;
use RectorLaravel\Set\LaravelSetList;
use RectorPest\Set\PestSetList as CommunityPestSetList;
use SanderMuller\FluentValidationRector\Set\FluentValidationSetList;
use SanderMuller\RectorPreset\Internal\ComposerProject;
use SanderMuller\RectorPreset\Internal\Detection;
use SanderMuller\RectorPreset\Internal\Profile;
use SanderMuller\RectorPreset\Tests\Support\BuilderInspector;
use SanderMuller\RectorPreset\Tests\Support\PartialSetList;
use SanderMuller\RectorPreset\Tests\Support\PresetHarness;

beforeEach(function (): void {
    $this->root = PresetHarness::temporaryRoot();
});

afterEach(function (): void {
    PresetHarness::remove($this->root);
});

function makeDirectories(string $root, string ...$directories): void
{
    foreach ($directories as $directory) {
        mkdir($root . '/' . $directory, recursive: true);
    }
}

/**
 * @param list<string> $installed
 * @param array<string, bool> $sets
 * @param list<string> $unskip
 * @param list<string> $withoutSets
 */
function detected(
    Profile $profile,
    string $root,
    array $installed = [],
    array $sets = [],
    ?bool $carbon = null,
    array $unskip = [],
    bool $detect = true,
    ?bool $composerBased = null,
    ?string $containerCacheDirectory = null,
    array $withoutSets = [],
): BuilderInspector {
    return new BuilderInspector(PresetHarness::build(
        $profile,
        PresetHarness::project($root, $installed),
        $sets,
        $carbon,
        $unskip,
        $detect,
        $composerBased,
        $containerCacheDirectory,
        $withoutSets,
    ));
}

it('scans the app folders that exist, but never database/migrations', function (): void {
    makeDirectories($this->root, 'app', 'config', 'routes', 'database/factories', 'database/seeders', 'database/migrations', 'tests', 'bootstrap/cache', 'lang');

    expect(detected(Profile::App, $this->root)->paths())->toBe([
        $this->root . '/app',
        $this->root . '/config',
        $this->root . '/routes',
        $this->root . '/database/factories',
        $this->root . '/database/seeders',
        $this->root . '/tests',
        $this->root . '/bootstrap',
    ]);
});

it('scans the package folders that exist', function (): void {
    makeDirectories($this->root, 'src', 'tests', 'workbench', 'config');

    expect(detected(Profile::Package, $this->root)->paths())->toBe([
        $this->root . '/src',
        $this->root . '/config',
        $this->root . '/tests',
        $this->root . '/workbench',
    ]);
});

it('skips bootstrap/cache and .cache when they exist', function (): void {
    makeDirectories($this->root, 'bootstrap/cache');

    $skip = detected(Profile::App, $this->root)->skip();

    // .cache always exists: the preset creates the container cache directory in it.
    expect($skip)->toContain($this->root . '/bootstrap/cache', $this->root . '/.cache');
});

it('skips the workbench migrations, which the workbench path would otherwise scan', function (): void {
    makeDirectories($this->root, 'workbench/database/migrations');

    expect(detected(Profile::Package, $this->root)->skip())->toContain($this->root . '/workbench/database/migrations');
});

it('leaves the path list empty when none of the folders exists', function (): void {
    expect(detected(Profile::Package, $this->root)->paths())
        ->toBeEmpty();
});

it('lets a repo replace the detected paths', function (): void {
    makeDirectories($this->root, 'src', 'tests');

    $builder = PresetHarness::build(Profile::Package, PresetHarness::project($this->root))
        ->withPaths([$this->root . '/src']);

    expect(new BuilderInspector($builder)->paths())->toBe([$this->root . '/src']);
});

it('turns on the composer-based sets of the installed frameworks in app()', function (): void {
    $sets = detected(Profile::App, $this->root, ['laravel/framework', 'phpunit/phpunit'])->sets();

    expect($sets)->toContain(LaravelSetList::COMPOSER_BASED, PHPUnitSetList::COMPOSER_BASED);
})->group('extensions');

it('does not treat a Symfony component as a Symfony application', function (): void {
    $sets = detected(Profile::App, $this->root, ['laravel/framework', 'symfony/console', 'symfony/http-kernel'])->sets();

    expect($sets)->not->toContain(SymfonySetList::COMPOSER_BASED);
});

it('turns on the Symfony composer-based set for a Symfony application', function (): void {
    expect(detected(Profile::App, $this->root, ['symfony/framework-bundle'])->sets())->toContain(SymfonySetList::COMPOSER_BASED);
});

it('turns on only the PHPUnit composer-based set in package(), because the framework sets follow the installed version', function (): void {
    $sets = detected(Profile::Package, $this->root, ['laravel/framework', 'phpunit/phpunit'])->sets();

    expect($sets)->toContain(PHPUnitSetList::COMPOSER_BASED)
        ->not->toContain(LaravelSetList::COMPOSER_BASED);
})->group('extensions');

it('lets a package that supports one major version opt in to the framework composer-based sets', function (): void {
    $sets = detected(Profile::Package, $this->root, ['laravel/framework'], composerBased: true)->sets();

    expect($sets)->toContain(LaravelSetList::COMPOSER_BASED);
})->group('extensions');

it('leaves the PHPUnit composer-based set off for a Pest suite', function (Profile $profile): void {
    $sets = detected($profile, $this->root, ['phpunit/phpunit', 'pestphp/pest'])->sets();

    expect($sets)->not->toContain(PHPUnitSetList::COMPOSER_BASED);
})->with([Profile::App, Profile::Package]);

it('turns every composer-based set off with composerBased: false', function (): void {
    $sets = detected(Profile::App, $this->root, ['laravel/framework', 'phpunit/phpunit'], composerBased: false)->sets();

    expect($sets)->not->toContain(LaravelSetList::COMPOSER_BASED, PHPUnitSetList::COMPOSER_BASED);
})->group('extensions');

it('adds the Laravel sets', function (Profile $profile, string $package, string $composerJson): void {
    file_put_contents($this->root . '/composer.json', $composerJson);

    expect(detected($profile, $this->root, [$package])->sets())->toContain(
        LaravelSetList::LARAVEL_CODE_QUALITY,
        LaravelSetList::LARAVEL_ARRAYACCESS_TO_METHOD_CALL,
        LaravelSetList::LARAVEL_CONTAINER_STRING_TO_FULLY_QUALIFIED_NAME,
        LaravelSetList::LARAVEL_FACADE_ALIASES_TO_FULL_NAMES,
        LaravelSetList::LARAVEL_COLLECTION,
    );
})->with([
    'app() with Laravel' => [Profile::App, 'laravel/framework', '{}'],
    'app() with the standalone rector-laravel' => [Profile::App, 'driftingly/rector-laravel', '{}'],
    'package() with Laravel package discovery' => [Profile::Package, 'laravel/framework', '{"extra": {"laravel": {"providers": ["Acme\\\\Provider"]}}}'],
    'package() with the standalone rector-laravel' => [Profile::Package, 'driftingly/rector-laravel', '{}'],
])->group('extensions');

it('adds no Laravel sets to a package that only has Laravel installed, as with Testbench', function (): void {
    $project = PresetHarness::project($this->root, ['laravel/framework']);

    expect(Detection::extensionSets($project, Profile::Package))
        ->toBeEmpty();
})->group('extensions');

it('adds no Laravel sets without laravel/framework or rector-laravel', function (): void {
    expect(detected(Profile::App, $this->root)->sets())->not->toContain(LaravelSetList::LARAVEL_CODE_QUALITY);
})->group('extensions');

it('adds the community Pest sets, and the Laravel one only with the Pest Laravel plugin', function (): void {
    $plain = detected(Profile::Package, $this->root, ['mrpunyapal/rector-pest'])->sets();
    $laravel = detected(Profile::Package, $this->root, ['mrpunyapal/rector-pest', 'pestphp/pest-plugin-laravel'])->sets();

    expect($plain)->toContain(CommunityPestSetList::PEST_CODE_QUALITY, CommunityPestSetList::PEST_CHAIN)
        ->not->toContain(CommunityPestSetList::PEST_LARAVEL)
        ->and($laravel)->toContain(CommunityPestSetList::PEST_LARAVEL);
})->group('extensions');

it('adds the official Pest coding-style set', function (): void {
    expect(detected(Profile::Package, $this->root, ['pestphp/pest-plugin-rector'])->sets())->toContain(OfficialPestSetList::CODING_STYLE);
})->group('extensions');

it('adds the hihaho set when hihaho/rector-rules is a dependency', function (): void {
    expect(detected(Profile::App, $this->root, ['hihaho/rector-rules'])->sets())->toContain(HihahoSetList::ALL);
})->group('extensions');

it('refuses hihaho/rector-rules 1.0.0, which the Composer conflict lets through', function (): void {
    $project = new ComposerProject('acme/app', $this->root, [
        'hihaho/rector-rules' => ['version' => '1.0.0.0', 'install_path' => $this->root . '/vendor/hihaho/rector-rules'],
    ]);

    Detection::extensionSets($project, Profile::App);
})->throws(RuntimeException::class, 'hihaho/rector-rules 1.0.0 does not work with this preset. Update it to 1.2.1 or later.');

it('does not add the hihaho set to hihaho/rector-rules itself', function (): void {
    $project = PresetHarness::project($this->root, name: 'hihaho/rector-rules');

    expect(Detection::extensionSets($project, Profile::Package))->not->toContain(HihahoSetList::ALL);
})->group('extensions');

it('adds the FluentValidation sets, with RULE_SET before the converters', function (): void {
    $project = PresetHarness::project($this->root, ['sandermuller/laravel-fluent-validation-rector']);

    expect(Detection::extensionSets($project, Profile::Package))->toBe([
        // The lowest version that the tests install has no RULE_SET.
        ...Detection::constants(FluentValidationSetList::class, ['RULE_SET']),
        FluentValidationSetList::ALL,
        FluentValidationSetList::POLISH,
        FluentValidationSetList::SIMPLIFY,
        FluentValidationSetList::SCHEMA,
        FluentValidationSetList::VALIDATED_INPUT,
    ]);
})->group('extensions');

it('leaves out the extension sets passed to withoutSets', function (): void {
    $sets = detected(Profile::App, $this->root, ['hihaho/rector-rules', 'driftingly/rector-laravel'], withoutSets: [HihahoSetList::ALL])->sets();

    expect($sets)->not->toContain(HihahoSetList::ALL)
        ->and($sets)->toContain(LaravelSetList::LARAVEL_CODE_QUALITY);
})->group('extensions');

it('refuses a prepared set in withoutSets', function (): void {
    detected(Profile::App, $this->root, withoutSets: [SetList::DEAD_CODE]);
})->throws(InvalidArgumentException::class, 'withoutSets only takes extension sets the preset detected');

it('refuses a withoutSets entry that the preset did not detect', function (): void {
    detected(Profile::App, $this->root, withoutSets: ['/vendor/acme/rector/config/sets/all.php']);
})->throws(InvalidArgumentException::class, 'Detected: none.');

it('drops a Laravel skip when withoutSets removes the set that registers its rule', function (): void {
    $installed = ['driftingly/rector-laravel'];

    $all = detected(Profile::App, $this->root, $installed)->skip();
    $withoutCodeQuality = detected(Profile::App, $this->root, $installed, withoutSets: [LaravelSetList::LARAVEL_CODE_QUALITY])->skip();
    $withoutContainer = detected(Profile::App, $this->root, $installed, withoutSets: [LaravelSetList::LARAVEL_CONTAINER_STRING_TO_FULLY_QUALIFIED_NAME])->skip();

    expect($all)->toContain(ApplyDefaultInsteadOfNullCoalesceRector::class, ReplaceServiceContainerCallArgRector::class)
        ->and($withoutCodeQuality)->not->toContain(ApplyDefaultInsteadOfNullCoalesceRector::class)
        ->and($withoutCodeQuality)->toContain(ReplaceServiceContainerCallArgRector::class)
        ->and($withoutContainer)->not->toContain(ReplaceServiceContainerCallArgRector::class)
        ->and($withoutContainer)->toContain(ApplyDefaultInsteadOfNullCoalesceRector::class);
})->group('extensions');

it('turns off every detection with detect: false', function (): void {
    makeDirectories($this->root, 'src', 'app');
    $installed = ['laravel/framework', 'driftingly/rector-laravel', 'hihaho/rector-rules', 'mrpunyapal/rector-pest'];

    $inspector = detected(Profile::App, $this->root, $installed, detect: false);

    expect($inspector->paths())
        ->toBeEmpty()
        ->and($inspector->sets())->not->toContain(
            LaravelSetList::COMPOSER_BASED,
            LaravelSetList::LARAVEL_CODE_QUALITY,
            HihahoSetList::ALL,
            CommunityPestSetList::PEST_CODE_QUALITY,
        );
})->group('extensions');

it('leaves out a set constant that an older extension release does not have', function (): void {
    expect(Detection::constants(PartialSetList::class, ['PRESENT', 'MISSING']))->toBe(['/sets/present.php'])
        ->and(Detection::constants('Acme\\Missing\\SetList', ['ALL']))
        ->toBeEmpty();
});

describe('the search for Pest.php', function (): void {
    beforeEach(function (): void {
        mkdir($this->root . '/tests');
        mkdir($this->root . '/vendor/pestphp/pest-plugin-phpstan', recursive: true);
        $this->extension = $this->root . '/vendor/pestphp/pest-plugin-phpstan/extension.neon';
        file_put_contents($this->extension, "parameters:\n    pest:\n        configPaths: null\n");
    });

    it('is limited when the Pest set loads a plugin that supports it', function (): void {
        expect(Detection::searchesForPestConfig([OfficialPestSetList::CODING_STYLE], $this->root))->toBeTrue();
    });

    it('is left alone without the Pest set', function (): void {
        expect(Detection::searchesForPestConfig([], $this->root))->toBeFalse();
    });

    it('is left alone for a plugin without the parameter', function (): void {
        file_put_contents($this->extension, "parameters:\n    scanDirectories:\n        - src\n");

        expect(Detection::searchesForPestConfig([OfficialPestSetList::CODING_STYLE], $this->root))->toBeFalse();
    });

    it('is left alone without the plugin', function (): void {
        unlink($this->extension);

        expect(Detection::searchesForPestConfig([OfficialPestSetList::CODING_STYLE], $this->root))->toBeFalse();
    });

    it('is left alone without a tests folder', function (): void {
        rmdir($this->root . '/tests');

        expect(Detection::searchesForPestConfig([OfficialPestSetList::CODING_STYLE], $this->root))->toBeFalse();
    });
})->group('extensions');
