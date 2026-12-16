<?php

declare(strict_types=1);

// Static analysis only. Never load this file in an installed GLPI/plugin.
$root = getenv('GLPI_ANALYSIS_ROOT');
if ($root === false || !is_file($root . '/vendor/autoload.php')) {
    throw new RuntimeException('GLPI_ANALYSIS_ROOT must point to the CI GLPI checkout.');
}
require_once $root . '/vendor/autoload.php';
if (!defined('GLPI_VERSION') || GLPI_VERSION !== '12.0.3') {
    throw new RuntimeException('Unexpected GLPI version for static analysis.');
}

// GLPI 12.0.3 SystemConfigurator::computeConstants() initializes these
// defaults during application boot. Analysis needs their types/values but
// must not boot a GLPI instance, register handlers or connect to a database.
$source = file_get_contents($root . '/src/Glpi/Application/SystemConfigurator.php');
if ($source === false) {
    throw new RuntimeException('Missing native GLPI SystemConfigurator.');
}
foreach ([
    'GLPI_VAR_DIR' => '$this->root_dir . \'/files\'',
    'GLPI_DOC_DIR' => "'{GLPI_VAR_DIR}'",
    'GLPI_TMP_DIR' => "'{GLPI_VAR_DIR}/_tmp'",
] as $name => $expression) {
    if (!preg_match("/'" . $name . "'\\s*=>\\s*" . preg_quote($expression, '/') . '/', $source)) {
        throw new RuntimeException('GLPI path configuration changed: ' . $name);
    }
}

foreach ([
    'GLPI_VAR_DIR' => $root . '/files',
    'GLPI_DOC_DIR' => $root . '/files',
    'GLPI_TMP_DIR' => $root . '/files/_tmp',
] as $name => $value) {
    if (!defined($name)) {
        define($name, $value);
    }
    if (!is_string(constant($name))) {
        throw new RuntimeException('GLPI path constant is not a string: ' . $name);
    }
}
