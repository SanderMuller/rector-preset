<?php declare(strict_types=1);

use Hihaho\RectorRules\Set\HihahoSetList;
use Rector\Arguments\Rector\ClassMethod\ArgumentAdderRector;
use Rector\CodeQuality\Rector\ClassMethod\InlineArrayReturnAssignRector;
use Rector\CodeQuality\Rector\If_\ExplicitNullableObjectInstanceRector;
use Rector\CodeQuality\Rector\NullsafeMethodCall\CleanupUnneededNullsafeOperatorRector;
use Rector\Configuration\Deprecation\Contract\DeprecatedInterface;
use Rector\DeadCode\Rector\ClassMethod\RemoveUselessParamTagRector;
use Rector\DeadCode\Rector\ClassMethod\RemoveUselessReturnTagRector;
use Rector\Php74\Rector\Closure\ClosureToArrowFunctionRector;
use Rector\Php74\Rector\Property\RestoreDefaultNullToNullableTypePropertyRector;
use Rector\Php80\Rector\Ternary\TernaryToNullsafeCoalesceRector;
use Rector\PHPUnit\CodeQuality\Rector\Class_\PreferPHPUnitSelfCallRector;
use Rector\PHPUnit\CodeQuality\Rector\Class_\PreferPHPUnitThisCallRector;
use Rector\PHPUnit\Set\PHPUnitSetList;
use Rector\Privatization\Rector\ClassMethod\PrivatizeFinalClassMethodRector;
use Rector\Privatization\Rector\Property\PrivatizeFinalClassPropertyRector;
use Rector\Set\ValueObject\SetList;
use Rector\TypeDeclaration\Rector\ArrowFunction\AddArrowFunctionReturnTypeRector;
use RectorLaravel\Rector\Coalesce\ApplyDefaultInsteadOfNullCoalesceRector;
use RectorLaravel\Rector\MethodCall\EloquentQueryToModelStaticMethodRector;
use RectorLaravel\Rector\MethodCall\ReplaceServiceContainerCallArgRector;
use SanderMuller\RectorPreset\Internal\ComposerProject;
use SanderMuller\RectorPreset\Internal\PresetFactory;
use SanderMuller\RectorPreset\Internal\Profile;
use SanderMuller\RectorPreset\Tests\Support\BuilderInspector;
use SanderMuller\RectorPreset\Tests\Support\PresetHarness;

beforeEach(function (): void {
    $this->root = PresetHarness::temporaryRoot();
});

afterEach(function (): void {
    PresetHarness::remove($this->root);
});

/**
 * @param list<string> $installed
 * @param array<string, bool> $sets
 * @param list<string> $unskip
 */
function presetOf(
    Profile $profile,
    string $root,
    array $installed = [],
    array $sets = [],
    ?bool $carbon = null,
    array $unskip = [],
    bool $detect = true,
    ?bool $composerBased = null,
    ?string $containerCacheDirectory = null,
    string $rectorVersion = '2.9.8.0',
): BuilderInspector {
    return new BuilderInspector(PresetHarness::build(
        $profile,
        PresetHarness::project($root, $installed, rectorVersion: $rectorVersion),
        $sets,
        $carbon,
        $unskip,
        $detect,
        $composerBased,
        $containerCacheDirectory,
    ));
}

/**
 * Rector 2.9.5 added this rule. The standalone rector-laravel keeps Rector below that version.
 *
 * @return list<string>
 */
function rulesThisRectorLacks(): array
{
    return ComposerProject::current()->isOlderThan('rector/rector', '2.9.5')
        ? [EloquentQueryToModelStaticMethodRector::class]
        : [];
}

it('turns on the package prepared sets', function (): void {
    $sets = presetOf(Profile::Package, $this->root, detect: false)->sets();

    expect($sets)->toContain(
        SetList::DEAD_CODE,
        SetList::CODE_QUALITY,
        SetList::CODING_STYLE,
        SetList::TYPE_DECLARATION,
        SetList::TYPE_DECLARATION_DOCBLOCKS,
        SetList::PRIVATIZATION,
        SetList::RECTOR_PRESET,
        PHPUnitSetList::PHPUNIT_CODE_QUALITY,
    )->not->toContain(SetList::CARBON);
});

it('turns on the app prepared sets and leaves the package-only sets off', function (): void {
    $sets = presetOf(Profile::App, $this->root, detect: false)->sets();

    expect($sets)->toContain(
        SetList::DEAD_CODE,
        SetList::CODE_QUALITY,
        SetList::TYPE_DECLARATION,
        SetList::RECTOR_PRESET,
        PHPUnitSetList::PHPUNIT_CODE_QUALITY,
    )->not->toContain(SetList::CODING_STYLE, SetList::PRIVATIZATION, SetList::TYPE_DECLARATION_DOCBLOCKS);
});

it('lets an app use withTypeCoverageDocblockLevel(), because typeDeclarationDocblocks is off', function (): void {
    $builder = PresetHarness::build(Profile::App, PresetHarness::project($this->root), detect: false)
        ->withTypeCoverageDocblockLevel(2);

    expect(new BuilderInspector($builder)->sets())->not->toContain(SetList::TYPE_DECLARATION_DOCBLOCKS);
});

it('lets a parameter override a prepared-set default', function (): void {
    $sets = presetOf(Profile::App, $this->root, sets: ['codingStyle' => true, 'deadCode' => false], detect: false)->sets();

    expect($sets)->toContain(SetList::CODING_STYLE)->not->toContain(SetList::DEAD_CODE);
});

it('turns the carbon set on only when nesbot/carbon is installed', function (): void {
    expect(presetOf(Profile::Package, $this->root, detect: false)->sets())->not->toContain(SetList::CARBON)
        ->and(presetOf(Profile::Package, $this->root, ['nesbot/carbon'], detect: false)->sets())->toContain(SetList::CARBON)
        ->and(presetOf(Profile::Package, $this->root, carbon: true, detect: false)->sets())->toContain(SetList::CARBON)
        ->and(presetOf(Profile::App, $this->root, ['nesbot/carbon'], carbon: false, detect: false)->sets())->not->toContain(SetList::CARBON);
});

it('skips the package rules', function (): void {
    expect(presetOf(Profile::Package, $this->root, detect: false)->skip())->toBe([
        AddArrowFunctionReturnTypeRector::class,
        InlineArrayReturnAssignRector::class,
        PrivatizeFinalClassMethodRector::class,
        RemoveUselessParamTagRector::class,
        RemoveUselessReturnTagRector::class,
        TernaryToNullsafeCoalesceRector::class,
        ExplicitNullableObjectInstanceRector::class,
    ]);
});

it('skips the app rules, including the rector-laravel ones when they exist', function (): void {
    $ruleSkips = array_values(array_filter(
        presetOf(Profile::App, $this->root, ['driftingly/rector-laravel'])->skip(),
        static fn (mixed $skip): bool => is_string($skip) && ! str_starts_with($skip, '/'),
    ));

    expect($ruleSkips)->toBe([
        ApplyDefaultInsteadOfNullCoalesceRector::class,
        ReplaceServiceContainerCallArgRector::class,
        ArgumentAdderRector::class,
        PreferPHPUnitThisCallRector::class,
        RestoreDefaultNullToNullableTypePropertyRector::class,
        TernaryToNullsafeCoalesceRector::class,
        ExplicitNullableObjectInstanceRector::class,
    ]);
})->group('extensions');

it('skips EloquentQueryToModelStaticMethodRector only on a Rector that has it in the Laravel code-quality set', function (Profile $profile): void {
    $laravel = ['driftingly/rector-laravel'];

    expect(presetOf($profile, $this->root, $laravel, rectorVersion: '2.9.7.0')->skip())->toContain(EloquentQueryToModelStaticMethodRector::class)
        ->and(presetOf($profile, $this->root, rectorVersion: '2.9.7.0')->skip())->not->toContain(EloquentQueryToModelStaticMethodRector::class)
        ->and(presetOf($profile, $this->root, $laravel, rectorVersion: '2.9.8.0')->skip())->not->toContain(EloquentQueryToModelStaticMethodRector::class);
})->with([Profile::App, Profile::Package])->group('extensions')->skip(fn (): bool => rulesThisRectorLacks() !== [], 'Rector added the rule in 2.9.5');

it('skips the nullsafe rule of Rector only when the one of rector-rules 1.11 or later replaces it', function (Profile $profile): void {
    $hihaho = ['hihaho/rector-rules'];
    $withVersion = fn (string $version): array => new BuilderInspector(PresetHarness::build($profile, PresetHarness::project($this->root, $hihaho, packageVersions: ['hihaho/rector-rules' => $version])))->skip();
    $withoutSet = PresetHarness::build($profile, PresetHarness::project($this->root, $hihaho), withoutSets: [HihahoSetList::ALL]);

    expect($withVersion('1.11.0.0'))->toContain(CleanupUnneededNullsafeOperatorRector::class)
        ->and($withVersion('1.10.0.0'))->not->toContain(CleanupUnneededNullsafeOperatorRector::class)
        ->and(new BuilderInspector($withoutSet)->skip())->not->toContain(CleanupUnneededNullsafeOperatorRector::class)
        ->and(presetOf($profile, $this->root)->skip())->not->toContain(CleanupUnneededNullsafeOperatorRector::class)
        ->and(presetOf($profile, $this->root, $hihaho, sets: ['codeQuality' => false])->skip())->not->toContain(CleanupUnneededNullsafeOperatorRector::class);
})->with([Profile::App, Profile::Package])->group('extensions');

it('removes the unskipped rules from the skip list', function (): void {
    expect(presetOf(Profile::App, $this->root, unskip: [RestoreDefaultNullToNullableTypePropertyRector::class], detect: false)->skip())
        ->not->toContain(RestoreDefaultNullToNullableTypePropertyRector::class)
        ->toContain(ArgumentAdderRector::class);
});

it('skips ClosureToArrowFunctionRector only on a Rector that still has it in the PHP version sets', function (): void {
    $older = PresetHarness::build(Profile::App, PresetHarness::project($this->root, rectorVersion: '2.9.4.0'), detect: false);
    $newer = PresetHarness::build(Profile::App, PresetHarness::project($this->root, rectorVersion: '2.9.5.0'), detect: false);

    expect(new BuilderInspector($older)->skip())->toContain(ClosureToArrowFunctionRector::class)
        ->and(new BuilderInspector($newer)->skip())->not->toContain(ClosureToArrowFunctionRector::class);
});

it('adds the app rules and no package rules', function (): void {
    expect(presetOf(Profile::App, $this->root, detect: false)->rules())
        ->toBe([PreferPHPUnitSelfCallRector::class, PrivatizeFinalClassPropertyRector::class])
        ->and(presetOf(Profile::Package, $this->root, detect: false)->rules())
        ->toBeEmpty();
});

it('adds the opt-in rules of rector-rules to the app preset, as long as its set is on', function (): void {
    $hihaho = ['hihaho/rector-rules'];
    $withoutSet = PresetHarness::build(Profile::App, PresetHarness::project($this->root, $hihaho), withoutSets: [HihahoSetList::ALL]);

    expect(presetOf(Profile::App, $this->root, $hihaho)->sets())->toContain(PresetFactory::HIHAHO_OPT_IN_SET)
        ->and(new BuilderInspector($withoutSet)->sets())->not->toContain(PresetFactory::HIHAHO_OPT_IN_SET)
        ->and(presetOf(Profile::App, $this->root)->sets())->not->toContain(PresetFactory::HIHAHO_OPT_IN_SET)
        ->and(presetOf(Profile::Package, $this->root, $hihaho)->sets())->not->toContain(PresetFactory::HIHAHO_OPT_IN_SET);
})->group('extensions');

it('does not add PrivatizeFinalClassPropertyRector to an app that turns privatization on', function (): void {
    $inspector = presetOf(Profile::App, $this->root, sets: ['privatization' => true], detect: false);

    expect($inspector->rules())->toBe([PreferPHPUnitSelfCallRector::class])
        ->and($inspector->sets())->toContain(SetList::PRIVATIZATION);
});

it('leaves fluent new lines off in both presets, and a repo can turn them on', function (): void {
    $builder = PresetHarness::build(Profile::App, PresetHarness::project($this->root), detect: false)
        ->withFluentCallNewLine();

    expect(presetOf(Profile::App, $this->root, detect: false)->get('isFluentNewLine'))->toBeNull()
        ->and(presetOf(Profile::Package, $this->root, detect: false)->get('isFluentNewLine'))->toBeNull()
        ->and(new BuilderInspector($builder)->get('isFluentNewLine'))->toBeTrue();
});

it('lets a repo call withPhpSets() on the preset', function (): void {
    $builder = PresetHarness::build(Profile::Package, PresetHarness::project($this->root), detect: false)
        ->withPhpSets(php84: true);

    expect(new BuilderInspector($builder)->get('isWithPhpSetsUsed'))->toBeTrue();
});

it('keeps every skipped and added rule existing and not deprecated', function (Profile $profile): void {
    $rules = array_diff([...$profile->skips(), ...$profile->rules(privatization: false), ...Profile::HIHAHO_OPT_IN_RULES], rulesThisRectorLacks());

    foreach ($rules as $rule) {
        expect(class_exists($rule))->toBeTrue($rule . ' no longer exists')
            ->and(is_a($rule, DeprecatedInterface::class, true))
            ->toBeFalse($rule . ' is deprecated');
    }
})->with([Profile::App, Profile::Package])->group('extensions', 'skip-health');

it('skips only the core app rules when the rector-laravel sets are off', function (): void {
    expect(presetOf(Profile::App, $this->root, detect: false)->skip())->toBe([
        ArgumentAdderRector::class,
        PreferPHPUnitThisCallRector::class,
        RestoreDefaultNullToNullableTypePropertyRector::class,
        TernaryToNullsafeCoalesceRector::class,
        ExplicitNullableObjectInstanceRector::class,
    ]);
});

it('drops the skips of a turned-off set, so Rector does not warn that they are never registered', function (): void {
    $skips = presetOf(Profile::Package, $this->root, sets: ['privatization' => false, 'codeQuality' => false, 'deadCode' => false], detect: false)->skip();

    expect($skips)->toBe([
        AddArrowFunctionReturnTypeRector::class,
        TernaryToNullsafeCoalesceRector::class,
    ]);
});

it('drops PreferPHPUnitThisCallRector when phpunitCodeQuality is off', function (): void {
    expect(presetOf(Profile::App, $this->root, sets: ['phpunitCodeQuality' => false], detect: false)->skip())
        ->not->toContain(PreferPHPUnitThisCallRector::class);
});
