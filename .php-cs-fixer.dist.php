<?php

$fileHeaderComment = <<<COMMENT
This file is part of the YahyaErturan\Minifier.

(c) Yahya Erturan <root@yahyaerturan.com>

For the full copyright and license information, please view the LICENSE
file that was distributed with this source code.
COMMENT;

$finder = PhpCsFixer\Finder::create()
    ->in(__DIR__)
;

return (new PhpCsFixer\Config())
    ->setRiskyAllowed(true)
    ->setRules([
        '@Symfony' => true,
        '@Symfony:risky' => true,
        'header_comment' => [
            'header' => $fileHeaderComment,
            'separate' => 'both',
        ],
        'linebreak_after_opening_tag' => true,
        // IMPORTANT: keep byte-level functions for scanners; do not rewrite to mb_*
        'mb_str_functions' => false,
        'no_php4_constructor' => true,
        'no_unreachable_default_argument_value' => true,
        'no_useless_else' => true,
        'no_useless_return' => true,
        'php_unit_strict' => true,
        'phpdoc_order' => true,
        'phpdoc_summary' => false,
        'strict_comparison' => true,
        'strict_param' => true,
        'blank_line_between_import_groups' => false,
        'nullable_type_declaration' => true,
        'nullable_type_declaration_for_default_null_value' => true,
    ])
    ->setFinder($finder)
    ->setCacheFile(__DIR__.'/.php_cs_fixer.dist.cache')
;
