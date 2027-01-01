<?php declare(strict_types=1);

namespace SanderMuller\RectorPreset\Internal;

use Rector\Configuration\RectorConfigBuilder;

/**
 * withPHPStanConfigs() replaces the configs of an earlier call, so the preset calls it once.
 *
 * @internal
 */
final class PhpStanConfigs
{
    /**
     * @param list<string> $extensionSets the extension sets the preset turned on
     */
    public static function apply(
        RectorConfigBuilder $builder,
        ComposerProject $project,
        array $extensionSets,
        ?LaravelExtension $laravelExtension,
    ): void {
        $configs = [];

        if (Detection::searchesForPestConfig($extensionSets, (string) getcwd())) {
            $configs[] = dirname(__DIR__, 2) . '/resources/pest-config-paths.neon';
        }

        if ($laravelExtension instanceof LaravelExtension) {
            $configs[] = $laravelExtension->config;

            $hihahoConfig = $project->installedFile('hihaho/rector-rules', 'extension.neon');

            if ($hihahoConfig !== null) {
                $configs[] = $hihahoConfig;
            }

            $builder->withBootstrapFiles([$laravelExtension->bootstrapFile]);
        }

        if ($configs !== []) {
            $builder->withPHPStanConfigs($configs);
        }
    }
}
