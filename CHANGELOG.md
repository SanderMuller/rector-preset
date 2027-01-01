# Changelog

All notable changes to `sandermuller/rector-preset` will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## v2.9.10 - 2027-01-01

### Changed

- With `hihaho/rector-rules` 1.11 or later, the presets skip Rector's `CleanupUnneededNullsafeOperatorRector`, which deletes the comments and line breaks in a call chain. `RemoveUnnecessaryNullsafeOperatorRector` from `hihaho/rector-rules` does the same job. Install `hihaho/rector-rules` 1.11.3 or later, because older versions of that rule delete them too.
- A `?->` directly after a plain function call, such as `get()?->name()`, now stays. To turn Rector's rule back on:
  ```php
  Preset::app(unskip: [CleanupUnneededNullsafeOperatorRector::class])
  ```

**Full changelog:** https://github.com/SanderMuller/rector-preset/compare/v2.9.9...v2.9.10

## v2.9.9 - 2027-01-01

### Changed

- The presets turn on three more sets when you have `sandermuller/laravel-fluent-validation-rector`: `RULE_SET`, `SCHEMA` and `VALIDATED_INPUT`. A set that your version does not have is left out. Check these points before the first run:
  - `SCHEMA` breaks a child class when its parent class is not in the run. Run Rector on the whole project.
  - `RULE_SET` ignores a custom validator factory.
  - `VALIDATED_INPUT` can give `null` where code reads a boolean, an array or a file as a string.

  To turn one off:
  ```php
  Preset::app(withoutSets: [FluentValidationSetList::SCHEMA])
  ```
- If your config turns off the FluentValidation sets with `withoutSets`, add the three new sets to that list.
- The presets no longer turn on `withFluentCallNewLine()`, so `session()->invalidate()` stays on one line (#54). To get the line breaks back, add `->withFluentCallNewLine()` to your `rector.php`.

**Full changelog:** https://github.com/SanderMuller/rector-preset/compare/v2.9.8...v2.9.9

## v2.9.8 - 2027-01-01

### Changed

- `app()` turns on five more rules when you have `hihaho/rector-rules` and its `HihahoSetList::ALL` is on: `FacadeToHelperFunctionRector`, `FirstPropertyToValueRector`, `PluckToModelKeysRector`, `ToBaseBeforeKeyPluckRector` and `WhereInToWhereIntegerInRawRector`. The last four need `hihaho/rector-rules` 1.10 or later.
  Most of them can change behaviour, so read [what to check first](https://github.com/SanderMuller/rector-preset#opt-in-rules-of-hihahorector-rules). To turn one off:
  ```php
  Preset::app()->withSkip([ToBaseBeforeKeyPluckRector::class])
  ```
- If your config already registers these rules, remove them from `withRules()`. Rector warns when a rule is in both.

**Full changelog:** https://github.com/SanderMuller/rector-preset/compare/v2.9.7...v2.9.8

## v2.9.7 - 2027-01-01

### Added

- Added a `laravelTypes` parameter to `app()` and `package()`. It loads your installed Larastan or phpstan-laravel into Rector.

### Changed

- `app()` turns `laravelTypes` on by default. Rector then boots your application, as PHPStan does, and stops when it does not boot.
  Expect new changes in code that was clean before, and a longer run. To turn it off:
  ```php
  Preset::app(laravelTypes: false)
  ```
- If you call only one of `withPHPStanConfigs()` and `withBootstrapFiles()`, Rector can crash in `app()`. Pass the `extension.neon` and `bootstrap.php` of your Laravel extension in both calls, or pass `laravelTypes: false`.
- With `laravelTypes` on, the preset also loads the PHPStan extension of `hihaho/rector-rules` 1.10 or later.
- With `laravelTypes` on, the preset skips `RemoveUnnecessaryNullsafeOperatorRector` for `hihaho/rector-rules` below 1.11. It could remove a needed `?->`.

**Full changelog:** https://github.com/SanderMuller/rector-preset/compare/v2.9.6...v2.9.7

## v2.9.6 - 2026-12-28

### Changed

- With Rector 2.9.8, both presets replace a class's own name with `self`. Expect a large diff on the first run.
  To turn this off, skip the two rules:
  ```php
  ->withSkip([OwnClassTypeToSelfRector::class, OwnClassNameToSelfRector::class])
  ```

### Fixed

- Fixed the `never registered` warning about `EloquentQueryToModelStaticMethodRector` on Rector 2.9.8.

**Full changelog:** https://github.com/SanderMuller/rector-preset/compare/v2.9.5...v2.9.6

## v2.9.5 - 2026-12-23

### Changed

- Limited the `Pest.php` search to `tests` when the Pest set loads `pestphp/pest-plugin-phpstan` 5.3 or later (#50).
  To search other folders, set `pest.configPaths` in your own PHPStan config:
  ```php
  ->withPHPStanConfigs([__DIR__ . '/.config/rector-phpstan.neon'])
  ```

### Fixed

- Fixed slow Rector runs in a checkout with many worktrees under `.claude/worktrees` (#50).

**Full changelog:** https://github.com/SanderMuller/rector-preset/compare/v2.9.4...v2.9.5

## v2.9.4 - 2026-12-23

### Changed

- Raised the parallel job size from 15 to 60 files. Runs without a result cache restart workers less often. Each worker can use more memory (#49).

**Full changelog:** https://github.com/SanderMuller/rector-preset/compare/v2.9.3...v2.9.4

## v2.9.3 - 2026-12-16

<!-- verified-sha: 7649727e05e1b339943354e0a46ed1213a2a41a9 -->

## Changed

- Skipped `EloquentQueryToModelStaticMethodRector` in both presets: `Model::query()->with()` stays as written. Restore the rule with `unskip`.

**Full changelog:** https://github.com/SanderMuller/rector-preset/compare/v2.9.2...v2.9.3

## v2.9.2 - 2026-12-16

<!-- verified-sha: a153f8074426ff45477fb655bcefee36aac1fbbd -->

## Changed

- Moved the refusal of `hihaho/rector-rules` 1.0.0 from Composer to Rector startup. Update it to 1.2.1 or later (#34).

## Fixed

- Fixed Composer refusing the preset in a `hihaho/rector-rules` checkout without git history, as in a Dependabot run (#34).

**Full changelog:** https://github.com/SanderMuller/rector-preset/compare/v2.9.1...v2.9.2

## v2.9.1 - 2026-12-16

<!-- verified-sha: a512635e38613a2bae9644e71e10e5a58cdd8769 -->

## Changed

- Supported Rector 2.9.5 and 2.9.6, which bundle `driftingly/rector-laravel` and refuse the standalone package. With it installed, Rector stays at 2.9.4. To upgrade:
  ```
  composer remove --dev driftingly/rector-laravel
  composer update rector/rector --with-all-dependencies
  ```
- On Rector 2.9.5 and later, `app()` turns on the Laravel sets when `laravel/framework` is installed.
- On Rector 2.9.5 and later, `package()` turns on the Laravel sets when `extra.laravel` in `composer.json` lists `providers` or `aliases`. These sets rewrite plain PHP, such as `unlink()`, to facades. If your package also runs outside Laravel, leave them out with `withoutSets`.
- On Rector 2.9.5 and later, `package()` leaves the Laravel sets off without package discovery. Add them with `withSets()`, and remove them from `withoutSets`, which throws for a set that is not detected.

## Fixed

- Fixed `app()` and `package()` dropping every Laravel set on Rector 2.9.5 and 2.9.6.
- Fixed the `never registered` warning about `ClosureToArrowFunctionRector` in `app()` on Rector 2.9.5 and later.

**Full changelog:** https://github.com/SanderMuller/rector-preset/compare/v2.9.0...v2.9.1

## v2.9.0 - 2026-12-03

<!-- verified-sha: 48b65e0df6515de164bebd14a6cf9d376231051b -->
### Breaking

- Requires `rector/rector: ~2.9.2`. Rector 2.9.0 and 2.9.1 are refused: their code-quality set rewrites exceptions so `getCode()` returns 0.
- Rector 2.9 removed `SetList::INSTANCEOF`, `SetList::EARLY_RETURN`, `SetList::IF`, `SetList::NAMING` and `SetList::PHP_52` to `PHP_86`. Remove them from your own `rector.php`.

### Changed

- `package()` no longer adds blank lines after statements, or turns `pi()` into `M_PI`.
- Rector 2.9 rules skip more rewrites that could change behaviour.

```
composer require --dev "sandermuller/rector-preset:~2.9.0"
```
**Full changelog:** https://github.com/SanderMuller/rector-preset/compare/v2.8.1...2.9.0

## v2.8.1 - 2026-11-11

<!-- verified-sha: 5990c7e5042ee7bb1b4ba2a1d5c4f44c61825d31 -->
#### Added

- **`withoutSets`** on `Preset::app()` and `Preset::package()`. It leaves out one detected extension set and keeps the others. Use it when a project has an extension installed but runs only some of its rules:
  
  ```php
  return Preset::app(withoutSets: [HihahoSetList::ALL])
      ->withPhpSets()
      ->withRules([/* the hihaho rules you use */]);
  ```
  A set the preset did not detect throws an `InvalidArgumentException`, so a typo or a prepared set such as `SetList::DEAD_CODE` does not pass silently. Turn a prepared set off with its own parameter.
  

#### Changed

- Each rector-laravel skip in `app()` now depends on the set that registers its rule. `ApplyDefaultInsteadOfNullCoalesceRector` stays while `LARAVEL_CODE_QUALITY` is on, and `ReplaceServiceContainerCallArgRector` stays while `LARAVEL_CONTAINER_STRING_TO_FULLY_QUALIFIED_NAME` is on. With every Laravel set on, nothing changes. Before, both skips depended only on the installed package, so leaving out one of those sets made Rector warn about a skip it never used.

#### Compatibility

- Conflicts with `hihaho/rector-rules` below 1.2.1. In 1.2.0, `AliasImportRector` uses a class that Rector 2.8 does not have, so Rector fails once the preset turns on `HihahoSetList::ALL`.

### What's Changed

* Bump zizmorcore/zizmor-action from 0.6.0 to 0.8.1 by @dependabot[bot] in https://github.com/SanderMuller/rector-preset/pull/1

### New Contributors

* @dependabot[bot] made their first contribution in https://github.com/SanderMuller/rector-preset/pull/1

**Full Changelog**: https://github.com/SanderMuller/rector-preset/compare/v2.8.0...v2.8.1

## v2.8.0 - 2026-11-11

<!-- verified-sha: c64ac64836f2ef2457e60b8da1b4fdc2821fdefd -->
### 2.8.0

The first release. It requires `rector/rector: ~2.8.0`. From now on the major and minor version follow Rector, and the patch number belongs to this package.

##### Added

- **`Preset::app()` and `Preset::package()`.** Each returns Rector's `RectorConfigBuilder` with the cache, the parallel workers, the memory limit, import names, attribute sets, fluent new lines, the prepared sets and the shared skips set up. Your `rector.php` adds `withPhpSets()`, configured rules and project skips.
- **Detection.** The presets scan the folders that exist (never `database/migrations`). They add the Laravel, Pest, hihaho and FluentValidation sets when those extensions are installed. `app()` adds `withComposerBased()` for the installed frameworks. Both presets add the PHPUnit composer-based set when the tests are PHPUnit, not Pest.
- **CPU-aware parallel workers.** 2 cores stay free locally and none on CI, clamped to 2–15 workers.
- **Container cache in `.cache/phpstan`**, created when it is missing.
- **Shared skips** for `TernaryToNullsafeCoalesceRector` and `ExplicitNullableObjectInstanceRector`, plus a skip list for each preset.
- **Guarded skips.** A skip is added only when its rule class exists, so a Rector release that deletes a rule does not break your config. A skip also goes when you turn off the set that registers its rule, so Rector does not warn that it is never registered.

##### Compatibility

- Conflicts with `driftingly/rector-laravel` below 2.7.2. Versions 2.7.0 and 2.7.1 allow Rector 2.8, but their array-access set uses a class that Rector 2.8 removed.
- Requires PHP 8.4.

**Full Changelog**: https://github.com/SanderMuller/rector-preset/commits/v2.8.0

## [Unreleased]
