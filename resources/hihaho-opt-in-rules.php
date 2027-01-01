<?php declare(strict_types=1);

use Rector\Config\RectorConfig;
use SanderMuller\RectorPreset\Internal\Profile;

// A set, not withRules(): Rector stops when withRules() gets the same rule twice, and some projects register these already.
return static function (RectorConfig $rectorConfig): void {
    $rectorConfig->rules(array_values(array_filter(Profile::HIHAHO_OPT_IN_RULES, class_exists(...))));
};
