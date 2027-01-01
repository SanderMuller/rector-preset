<?php declare(strict_types=1);

namespace SanderMuller\RectorPreset\Internal;

/**
 * The PHPStan extension for Laravel. Rector does not read phpstan/extension-installer, so the preset loads it.
 *
 * @internal
 */
final readonly class LaravelExtension
{
    /**
     * The first match wins. phpstan-laravel is a fork of Larastan, so only one of them may load.
     */
    public const array PACKAGES = ['calebdw/phpstan-laravel', 'larastan/larastan'];

    private function __construct(
        public string $config,
        public string $bootstrapFile,
    ) {}

    /**
     * Rector ignores `bootstrapFiles` in a PHPStan config. It only runs the files passed to withBootstrapFiles().
     */
    public static function detect(ComposerProject $project): ?self
    {
        foreach (self::PACKAGES as $package) {
            $config = $project->installedFile($package, 'extension.neon');
            $bootstrapFile = $project->installedFile($package, 'bootstrap.php');

            if ($config !== null && $bootstrapFile !== null) {
                return new self($config, $bootstrapFile);
            }
        }

        return null;
    }
}
