<?php declare(strict_types=1);

use SanderMuller\PhpstanPreset\Preset;

return Preset::package()
    // Project trees that the boot tests run Rector on; not package code.
    ->withExcludePaths([
        'tests/Fixtures',
    ])
    ->build();
