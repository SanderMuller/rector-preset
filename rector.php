<?php declare(strict_types=1);

use Hihaho\RectorRules\Set\HihahoSetList;
use RectorPest\Set\PestSetList;
use SanderMuller\FluentValidationRector\Set\FluentValidationSetList;
use SanderMuller\RectorPreset\Preset;

// This repository runs its own preset from src/. The extensions are dev dependencies for the
// tests only, so their detected sets stay off. The Pest coding-style set stays on.
return Preset::package(withoutSets: [
    FluentValidationSetList::ALL,
    FluentValidationSetList::POLISH,
    FluentValidationSetList::RULE_SET,
    FluentValidationSetList::SCHEMA,
    FluentValidationSetList::SIMPLIFY,
    FluentValidationSetList::VALIDATED_INPUT,
    HihahoSetList::ALL,
    PestSetList::PEST_CHAIN,
    PestSetList::PEST_CODE_QUALITY,
])
    ->withPhpSets(php84: true)
    ->withSkip([
        // Project trees that the boot tests run Rector on; not package code.
        __DIR__ . '/tests/Fixtures',
    ]);
