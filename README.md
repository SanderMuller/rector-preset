# Rector Preset

[![Latest Version on Packagist](https://img.shields.io/packagist/v/sandermuller/rector-preset.svg?style=flat-square)](https://packagist.org/packages/sandermuller/rector-preset)
[![GitHub Tests Action Status](https://img.shields.io/github/actions/workflow/status/sandermuller/rector-preset/run-tests.yml?branch=main&label=tests&style=flat-square)](https://github.com/sandermuller/rector-preset/actions?query=workflow%3Arun-tests+branch%3Amain)
[![GitHub PHPStan Action Status](https://img.shields.io/github/actions/workflow/status/sandermuller/rector-preset/phpstan.yml?branch=main&label=phpstan&style=flat-square)](https://github.com/sandermuller/rector-preset/actions?query=workflow%3Aphpstan+branch%3Amain)
[![Total Downloads](https://img.shields.io/packagist/dt/sandermuller/rector-preset.svg?style=flat-square)](https://packagist.org/packages/sandermuller/rector-preset)
[![License](https://img.shields.io/packagist/l/sandermuller/rector-preset.svg?style=flat-square)](LICENSE)

Every project copies the same [Rector](https://getrector.com) setup into its `rector.php`, and the copies drift apart with each Rector release. This package keeps that setup in one preset for Laravel applications and one for Composer packages, so your `rector.php` holds only what is specific to your project.

## Installation

```bash
composer require --dev sandermuller/rector-preset:^2.9
```

Requires PHP 8.4 and `rector/rector` 2.9.2 or a later 2.9 patch. Rector 2.9.0 and 2.9.1 add `NarrowPreviousExceptionCodeArgRector` to the code-quality set, and that rule changes what `getCode()` returns. The preset refuses Rector extension versions that do not work with it: `driftingly/rector-laravel` below 2.7.2 and `hihaho/rector-rules` below 1.2.1. Composer accepts `hihaho/rector-rules` 1.0.0, so the preset refuses that version when Rector starts.

Rector 2.9.5 and later bundle `driftingly/rector-laravel` and conflict with the standalone package. While the standalone package is installed, Composer keeps Rector at 2.9.4. To get the newest Rector:

```bash
composer remove --dev driftingly/rector-laravel
composer update rector/rector --with-all-dependencies
```

In `package()`, [detection](#detection) of the Laravel sets then changes. When it no longer finds them, remove them from your `withoutSets` too.

## Usage

For a Laravel application:

```php
<?php declare(strict_types=1);

use SanderMuller\RectorPreset\Preset;

return Preset::app()
    ->withPhpSets(php85: true);
```

For a Composer package:

```php
<?php declare(strict_types=1);

use SanderMuller\RectorPreset\Preset;

return Preset::package()
    ->withPhpSets(php84: true);
```

Each method returns Rector's own `RectorConfigBuilder`. Add your PHP set, configured rules and project skips to it:

```php
return Preset::app(unskip: [Rector\Php74\Rector\Property\RestoreDefaultNullToNullableTypePropertyRector::class])
    ->withPhpSets(php84: true)
    ->withSkip([__DIR__ . '/app/Models/Example.php'])
    ->withFluentCallNewLine();
```

## What the presets set up

Both presets:

- Cache in `.cache/rector`, and Rector's container cache in `.cache/phpstan`, the directory PHPStan uses as `tmpDir`. The preset creates the directory when it is missing.
- Parallel workers from the CPU count: 2 cores stay free locally, none on CI, at least 2 and at most 15 workers.
- `withMemoryLimit('3G')`, `withImportNames()` and `withAttributesSets()`.
- The `carbon` set when `nesbot/carbon` is installed.

| Prepared set | `app()` | `package()` |
|---|---|---|
| `deadCode`, `codeQuality`, `typeDeclarations`, `rectorPreset`, `phpunitCodeQuality` | on | on |
| `codingStyle`, `privatization`, `typeDeclarationDocblocks` | off | on |

Each prepared set is a parameter, for example `Preset::app(codingStyle: true)`. `instanceOf` and `earlyReturn` are not: Rector 2.8 deprecated both sets and moved their rules into `codeQuality`.

Both presets skip `TernaryToNullsafeCoalesceRector` (its output fails PHPStan's `nullsafe.neverNull`) and `ExplicitNullableObjectInstanceRector` (on a nullable enum it lets `deadCode` delete reachable code). Below Rector 2.9.8, when the Laravel code-quality set is on, both also skip rector-laravel's `EloquentQueryToModelStaticMethodRector`, so `Model::query()->with()` does not become `Model::with()`; later versions no longer have that rule in a set.

With `hihaho/rector-rules` 1.11 or later, both also skip Rector's `CleanupUnneededNullsafeOperatorRector`. It deletes the comments and line breaks in a call chain, and `RemoveUnnecessaryNullsafeOperatorRector` from `hihaho/rector-rules` does the same job. A `?->` directly after a plain function call stays.

`package()` also skips `AddArrowFunctionReturnTypeRector`, `InlineArrayReturnAssignRector`, `PrivatizeFinalClassMethodRector`, `RemoveUselessParamTagRector` and `RemoveUselessReturnTagRector`.

`app()` also skips `ArgumentAdderRector`, `PreferPHPUnitThisCallRector` and `RestoreDefaultNullToNullableTypePropertyRector`, plus rector-laravel's `ApplyDefaultInsteadOfNullCoalesceRector` and `ReplaceServiceContainerCallArgRector`. It adds `PreferPHPUnitSelfCallRector`, and `PrivatizeFinalClassPropertyRector` while `privatization` is off. Below Rector 2.9.5 it skips `ClosureToArrowFunctionRector` too; later versions no longer have that rule in a set.

A skip is left out when its rule class does not exist, or when you turn off the set that registers the rule. The skips for PHP-version rules (`TernaryToNullsafeCoalesceRector`, `ArgumentAdderRector`, `RestoreDefaultNullToNullableTypePropertyRector`) always stay, so call `withPhpSets()` in your `rector.php`.

## Detection

With `detect: true` (the default), the preset looks at your folders and at the packages your project installs:

| When | The preset adds |
|---|---|
| The folder exists: `app`, `src`, `config`, `routes`, `database/factories`, `database/seeders`, `tests`, `workbench`, `bootstrap` | The folder to `withPaths()`. `database/migrations` is never scanned. `bootstrap/cache`, `.cache` and `workbench/database/migrations` are skipped. |
| `app()`, or `package(composerBased: true)` | `withComposerBased()` for the installed `laravel/framework`, `symfony/framework-bundle`, `doctrine/orm` and `twig/twig` |
| `phpunit/phpunit` without `pestphp/pest`, in both presets | `withComposerBased(phpunit: true)` |
| `laravel/framework` in `app()`, or Laravel package discovery in `package()`, with Rector 2.9.5 or later; `driftingly/rector-laravel` with an older Rector | `LARAVEL_CODE_QUALITY`, `LARAVEL_ARRAYACCESS_TO_METHOD_CALL`, `LARAVEL_CONTAINER_STRING_TO_FULLY_QUALIFIED_NAME`, `LARAVEL_FACADE_ALIASES_TO_FULL_NAMES`, `LARAVEL_COLLECTION` |
| `pestphp/pest-plugin-rector` | `CODING_STYLE`. With `pestphp/pest-plugin-phpstan` 5.3 or later, also a PHPStan config that limits its search for `Pest.php` to `tests`. Your own `withPHPStanConfigs()` replaces it. |
| `mrpunyapal/rector-pest` | `PEST_CODE_QUALITY`, `PEST_CHAIN`, and `PEST_LARAVEL` with `pestphp/pest-plugin-laravel` |
| `hihaho/rector-rules` | `HihahoSetList::ALL`. In `app()` also five opt-in rules, see [Opt-in rules](#opt-in-rules-of-hihahorector-rules) |
| `calebdw/phpstan-laravel` or `larastan/larastan`, in `app()` or `package(laravelTypes: true)` | Its PHPStan extension, see [Laravel types](#laravel-types) |
| `sandermuller/laravel-fluent-validation-rector` | `FluentValidationSetList::ALL`, `POLISH`, `SIMPLIFY`, [`SCHEMA`](https://sandermuller.github.io/laravel-fluent-validation-rector/schema), [`RULE_SET`](https://sandermuller.github.io/laravel-fluent-validation-rector/rule-set) and [`VALIDATED_INPUT`](https://sandermuller.github.io/laravel-fluent-validation-rector/validated-input). Run Rector on the whole project: `SCHEMA` breaks a child class when its parent is not in the run |

`package()` leaves the composer-based framework sets off, because Rector picks their rules from the installed version, not from the range your package supports. Pass `composerBased: true` when your package supports one major version. `composerBased: false` turns every composer-based set off, PHPUnit included.

An extension set is added only when its constant exists in the installed release.

The Laravel sets rewrite plain PHP, for example `unlink()` to the `File` facade, so `package()` turns them on only for a package that runs inside Laravel. With Rector 2.9.5 or later, it looks for `providers` or `aliases` under `extra.laravel` in your `composer.json`. An installed `laravel/framework` is not enough, because Testbench installs it too. For a Laravel package without package discovery, add the sets with `withSets()`.

To leave out one detected extension set, pass its constant to `withoutSets`. The other detected sets stay on:

```php
return Preset::app(withoutSets: [Hihaho\RectorRules\Set\HihahoSetList::ALL])
    ->withPhpSets()
    ->withRules([/* the hihaho rules you do use */]);
```

`withoutSets` throws an `InvalidArgumentException` for a set the preset did not detect. Turn a prepared set off with its own parameter.

Your own `withPaths()` call replaces the detected paths. `detect: false` turns all detection off.

### Opt-in rules of hihaho/rector-rules

With `HihahoSetList::ALL` on, `app()` adds these rules. Read the linked page before the first run, because most of them can change behaviour.

| Rule | Check first |
|---|---|
| [`FacadeToHelperFunctionRector`](https://hihaho.github.io/rector-rules/facade-to-helper-function) | Tests that replace a service in the container without `swap()` |
| [`FirstPropertyToValueRector`](https://hihaho.github.io/rector-rules/first-property-to-value) | Scopes that add a join, and `retrieved` listeners |
| [`PluckToModelKeysRector`](https://hihaho.github.io/rector-rules/pluck-to-model-keys) | New PHPStan errors |
| [`ToBaseBeforeKeyPluckRector`](https://hihaho.github.io/rector-rules/to-base-before-key-pluck) | `retrieved` listeners no longer run, nor does an `afterQuery()` callback that is registered outside the call chain. Skip it when your database driver returns integers as strings |
| [`WhereInToWhereIntegerInRawRector`](https://hihaho.github.io/rector-rules/where-in-to-where-integer-in-raw) | A `null` in the list becomes `0`. Without phpstan-laravel, a text column with an `integer` cast counts as an integer |

Turn one off with `withSkip([ToBaseBeforeKeyPluckRector::class])`. Remove these rules from your own `withRules()`, because Rector warns when a rule is in both.

### Laravel types

Rector does not read `phpstan/extension-installer`. `app()` therefore loads your installed Larastan or phpstan-laravel, so the rules know the types of your models. With it comes the PHPStan extension of `hihaho/rector-rules`, when you have that package.

- Rector then boots your application, as PHPStan does, and stops when it does not boot. In CI, give Rector the same environment as PHPStan. If Livewire makes Rector fail under `APP_ENV=testing`, use `APP_ENV=local`.
- Your own `withPHPStanConfigs()` or `withBootstrapFiles()` replaces the preset's files for that call only. Then pass the `extension.neon` and `bootstrap.php` of your Laravel extension yourself in both calls, or Rector can crash. Or pass `laravelTypes: false`.

## Parameters

Both methods take the same named parameters:

| Parameter | Default | Meaning |
|---|---|---|
| `projectRoot` | the Composer project root | The folder the paths and the cache resolve against |
| `containerCacheDirectory` | `.cache/phpstan` | Relative to the project root, or absolute |
| `deadCode` … `phpunitCodeQuality` | see the table above | The prepared sets |
| `carbon` | `null` | `null` turns it on when `nesbot/carbon` is installed |
| `unskip` | `[]` | Rules to remove from the preset's skip list |
| `detect` | `true` | Folder and package detection |
| `composerBased` | `null` | `null`: frameworks in `app()`, PHPUnit only in `package()`; `true`: all; `false`: none |
| `withoutSets` | `[]` | Detected extension sets to leave out |
| `laravelTypes` | `app()`: `true`, `package()`: `false` | Load the installed Larastan or phpstan-laravel into Rector |

## Things to know

- Do not call `withCache()` on the preset. Rector resets every cache argument you leave out, so you lose the container cache directory. Use the `containerCacheDirectory` parameter.
- `withPreparedSets()` only adds sets, and `withSkip()` only adds skips. To turn a preset set off, use its parameter. To remove a preset skip, use `unskip`.
- `withPhpSets()` is yours to call. Rector allows it only once.
- `withTypeCoverageDocblockLevel()` cannot be combined with the `typeDeclarationDocblocks` set. With `package()`, pass `typeDeclarationDocblocks: false`.

## Versioning

The major and minor version follow Rector: `2.9.x` requires `rector/rector: ~2.9.2`. A patch release can change what the presets do, and its release notes list each change. Run `rector --dry-run` in CI to see the effect of an update. See [PUBLIC_API.md](PUBLIC_API.md).

## Testing

```bash
composer test
```

## License

MIT. See [LICENSE](LICENSE).
