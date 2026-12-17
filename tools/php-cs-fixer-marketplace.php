<?php

/** SPDX-License-Identifier: GPL-3.0-or-later
 * GLPI 12.0.3 PER-CS review, keeping plugin compatibility with PHP 8.3.
 * Do not enable PHP 8.4 migration rules or overwrite historical QA evidence.
 */
$root = dirname(__DIR__);
$finder = (new PhpCsFixer\Finder())
    ->in($root . '/src')
    ->append([$root . '/setup.php', $root . '/hook.php']);

return (new PhpCsFixer\Config())
    ->setRules([
        '@PER-CS3x0' => true,
        'fully_qualified_strict_types' => ['import_symbols' => true],
        'ordered_imports' => ['imports_order' => ['class', 'const', 'function']],
        'no_unused_imports' => true,
        'heredoc_indentation' => false,
        'phpdoc_scalar' => true,
        'phpdoc_types' => true,
        'new_expression_parentheses' => false,
    ])
    ->setFinder($finder);
