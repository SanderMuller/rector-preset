<?php declare(strict_types=1);

use SanderMuller\PhpstanPreset\Preset;

return Preset::package()
    // Project trees that the boot tests run Rector on; not package code.
    ->withExcludePaths([
        'tests/Fixtures',
    ])
    // The tests exercise the package's own @internal classes. Pest test files have no
    // namespace, so PHPStan counts them as outside the SanderMuller root namespace.
    ->withIgnoredError(identifier: 'classConstant.internalEnum', paths: ['tests/*'])
    ->withIgnoredError(identifier: 'staticMethod.internalClass', paths: ['tests/*'])
    ->withIgnoredError(identifier: 'classConstant.internalClass', paths: ['tests/*'])
    ->withIgnoredError(identifier: 'parameter.internalEnum', paths: ['tests/*'])
    ->withIgnoredError(identifier: 'new.internalClass', paths: ['tests/*'])
    ->withIgnoredError(identifier: 'return.internalClass', paths: ['tests/*'])
    ->withIgnoredError(identifier: 'property.internalClass', paths: ['tests/*'])
    ->withIgnoredError(identifier: 'method.internalEnum', paths: ['tests/*'])
    ->build();
