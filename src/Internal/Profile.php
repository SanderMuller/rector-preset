<?php declare(strict_types=1);

namespace SanderMuller\RectorPreset\Internal;

use Hihaho\RectorRules\Rector\CodeQuality\FacadeToHelperFunctionRector;
use Hihaho\RectorRules\Rector\CodeQuality\RemoveUnnecessaryNullsafeOperatorRector;
use Hihaho\RectorRules\Rector\Eloquent\FirstPropertyToValueRector;
use Hihaho\RectorRules\Rector\Eloquent\PluckToModelKeysRector;
use Hihaho\RectorRules\Rector\Eloquent\ToBaseBeforeKeyPluckRector;
use Hihaho\RectorRules\Rector\Eloquent\WhereInToWhereIntegerInRawRector;
use Hihaho\RectorRules\Set\HihahoSetList;
use Rector\Arguments\Rector\ClassMethod\ArgumentAdderRector;
use Rector\CodeQuality\Rector\ClassMethod\InlineArrayReturnAssignRector;
use Rector\CodeQuality\Rector\If_\ExplicitNullableObjectInstanceRector;
use Rector\CodeQuality\Rector\NullsafeMethodCall\CleanupUnneededNullsafeOperatorRector;
use Rector\Contract\Rector\RectorInterface;
use Rector\DeadCode\Rector\ClassMethod\RemoveUselessParamTagRector;
use Rector\DeadCode\Rector\ClassMethod\RemoveUselessReturnTagRector;
use Rector\Php74\Rector\Closure\ClosureToArrowFunctionRector;
use Rector\Php74\Rector\Property\RestoreDefaultNullToNullableTypePropertyRector;
use Rector\Php80\Rector\Ternary\TernaryToNullsafeCoalesceRector;
use Rector\PHPUnit\CodeQuality\Rector\Class_\PreferPHPUnitSelfCallRector;
use Rector\PHPUnit\CodeQuality\Rector\Class_\PreferPHPUnitThisCallRector;
use Rector\Privatization\Rector\ClassMethod\PrivatizeFinalClassMethodRector;
use Rector\Privatization\Rector\Property\PrivatizeFinalClassPropertyRector;
use Rector\TypeDeclaration\Rector\ArrowFunction\AddArrowFunctionReturnTypeRector;
use RectorLaravel\Rector\Coalesce\ApplyDefaultInsteadOfNullCoalesceRector;
use RectorLaravel\Rector\MethodCall\EloquentQueryToModelStaticMethodRector;
use RectorLaravel\Rector\MethodCall\ReplaceServiceContainerCallArgRector;
use RectorLaravel\Set\LaravelSetList;

/**
 * What separates the two presets: their skip lists and the rules the app preset adds.
 *
 * The lists come from a survey of 27 repos (specs/shared-rector-preset-package.md, §1.4 and §4.3).
 * Rules that do nothing in any supported Rector version (deprecated, or in no set) are left out on purpose.
 *
 * @internal
 */
enum Profile
{
    case App;
    case Package;

    /**
     * Rules that hihaho/rector-rules keeps out of HihahoSetList::ALL. The app preset turns them on.
     */
    public const array HIHAHO_OPT_IN_RULES = [
        FacadeToHelperFunctionRector::class,
        FirstPropertyToValueRector::class,
        PluckToModelKeysRector::class,
        ToBaseBeforeKeyPluckRector::class,
        WhereInToWhereIntegerInRawRector::class,
    ];

    /**
     * Every rule the preset can skip, whatever sets are on. The skip-health check reads this list.
     *
     * @return list<string>
     */
    public function skips(): array
    {
        return array_keys($this->skipSources());
    }

    /**
     * The skips that apply: a turned-on set registers the rule, and the installed versions need the skip.
     *
     * Rector warns on every run about a skipped rule that no set registers, so a skip goes when its
     * set is off. The PHP version sets come from the repo's own withPhpSets() call, which the preset
     * cannot see; their skips always stay.
     *
     * @param list<string> $extensionSets the extension sets the preset turned on
     * @return list<string>
     */
    public function activeSkips(PreparedSets $sets, array $extensionSets, ComposerProject $project, bool $laravelExtensionLoaded): array
    {
        $active = [];

        foreach ($this->skipSources() as $rule => $source) {
            $isOn = match ($source) {
                'php' => true,
                'phpBeforeRector295' => $project->isOlderThan('rector/rector', '2.9.5'),
                'laravelCodeQuality' => self::hasLaravelSet($extensionSets, 'LARAVEL_CODE_QUALITY'),
                'laravelCodeQualityBeforeRector298' => $project->isOlderThan('rector/rector', '2.9.8')
                    && self::hasLaravelSet($extensionSets, 'LARAVEL_CODE_QUALITY'),
                'laravelContainerString' => self::hasLaravelSet($extensionSets, 'LARAVEL_CONTAINER_STRING_TO_FULLY_QUALIFIED_NAME'),
                'hihahoBefore111WithLaravelTypes' => $laravelExtensionLoaded
                    && $project->isOlderThan('hihaho/rector-rules', '1.11.0')
                    && self::hasHihahoSet($extensionSets),
                'codeQualityWithHihaho111' => $sets->codeQuality
                    && self::hasHihahoSet($extensionSets)
                    && ! $project->isOlderThan('hihaho/rector-rules', '1.11.0'),
                'deadCode' => $sets->deadCode,
                'codeQuality' => $sets->codeQuality,
                'typeDeclarations' => $sets->typeDeclarations,
                'privatization' => $sets->privatization,
                'phpunitCodeQuality' => $sets->phpunitCodeQuality,
            };

            if ($isOn) {
                $active[] = $rule;
            }
        }

        return $active;
    }

    /**
     * @param list<string> $extensionSets
     */
    private static function hasLaravelSet(array $extensionSets, string $name): bool
    {
        return array_intersect(Detection::constants(LaravelSetList::class, [$name]), $extensionSets) !== [];
    }

    /**
     * @param list<string> $extensionSets
     */
    public static function hasHihahoSet(array $extensionSets): bool
    {
        return array_intersect(Detection::constants(HihahoSetList::class, ['ALL']), $extensionSets) !== [];
    }

    /**
     * Each skipped rule, with the set that registers it.
     *
     * @return array<string, 'php'|'phpBeforeRector295'|'laravelCodeQuality'|'laravelCodeQualityBeforeRector298'|'laravelContainerString'|'hihahoBefore111WithLaravelTypes'|'codeQualityWithHihaho111'|'deadCode'|'codeQuality'|'typeDeclarations'|'privatization'|'phpunitCodeQuality'>
     */
    private function skipSources(): array
    {
        $profileSkips = match ($this) {
            self::Package => [
                AddArrowFunctionReturnTypeRector::class => 'typeDeclarations',
                InlineArrayReturnAssignRector::class => 'codeQuality',
                PrivatizeFinalClassMethodRector::class => 'privatization',
                RemoveUselessParamTagRector::class => 'deadCode',
                RemoveUselessReturnTagRector::class => 'deadCode',
            ],
            self::App => [
                ApplyDefaultInsteadOfNullCoalesceRector::class => 'laravelCodeQuality',
                ReplaceServiceContainerCallArgRector::class => 'laravelContainerString',
                ArgumentAdderRector::class => 'php',
                ClosureToArrowFunctionRector::class => 'phpBeforeRector295',
                PreferPHPUnitThisCallRector::class => 'phpunitCodeQuality',
                RestoreDefaultNullToNullableTypePropertyRector::class => 'php',
            ],
        };

        return [
            ...$profileSkips,
            // Both presets, from the repo-init canonical setup (commit 76cac42).
            // Its `$x?->prop ?? $d` output fails PHPStan's nullsafe.neverNull.
            TernaryToNullsafeCoalesceRector::class => 'php',
            // On a nullable enum, its rewrite lets the deadCode set delete reachable code.
            ExplicitNullableObjectInstanceRector::class => 'codeQuality',
            // Keeps Model::query()->with() from becoming Model::with(). Rector has this rule since 2.9.5.
            EloquentQueryToModelStaticMethodRector::class => 'laravelCodeQualityBeforeRector298',
            // With phpstan-laravel loaded, it removed a needed `?->` from a property that can be null. Fixed in 1.11.0.
            RemoveUnnecessaryNullsafeOperatorRector::class => 'hihahoBefore111WithLaravelTypes',
            // Deletes the comments and line breaks in a call chain. The rule above does the same job.
            CleanupUnneededNullsafeOperatorRector::class => 'codeQualityWithHihaho111',
        ];
    }

    /**
     * @return list<class-string<RectorInterface>>
     */
    public function rules(bool $privatization): array
    {
        if ($this === self::Package) {
            return [];
        }

        // PrivatizeFinalClassPropertyRector is part of the privatization set. Adding it as well would
        // make Rector warn that the rule is registered in both a set and withRules().
        return $privatization
            ? [PreferPHPUnitSelfCallRector::class]
            : [PreferPHPUnitSelfCallRector::class, PrivatizeFinalClassPropertyRector::class];
    }
}
