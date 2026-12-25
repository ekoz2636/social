<?php

declare(strict_types=1);

use PhpCsFixer\Config;
use PhpCsFixer\Finder;
use PhpCsFixer\Runner\Parallel\ParallelConfigFactory;

$finder = new Finder()
    ->in(__DIR__)
    ->exclude(['bootstrap/cache', 'node_modules', 'resources/views', 'storage', 'vendor'])
    ->ignoreDotFiles(false)
    ->notPath('#^\.worktrees/#')
    ->name('*.php')
    ->append([__DIR__ . '/artisan']);

return new Config('social')
    ->setRules([
        '@Symfony' => true,
        '@PER-CS2x0' => true,
        '@PHP8x5Migration' => true,
        'yoda_style' => ['equal' => false, 'identical' => false, 'less_and_greater' => false],
        'concat_space' => ['spacing' => 'one'],
        'phpdoc_align' => false,
        'phpdoc_no_alias_tag' => [
            'replacements' => ['type' => 'var', 'link' => 'see'],
        ],
        'phpdoc_summary' => false,
        'phpdoc_to_comment' => false,
        'protected_to_private' => false,
        'single_line_throw' => false,
        'no_superfluous_phpdoc_tags' => [
            'allow_mixed' => true,
            'allow_unused_params' => false,
            'remove_inheritdoc' => false,
        ],
        'no_alternative_syntax' => ['fix_non_monolithic_code' => false],
        'echo_tag_syntax' => ['format' => 'short', 'shorten_simple_statements_only' => false],
        'native_function_invocation' => ['include' => ['@compiler_optimized'], 'strict' => false],
        'method_argument_space' => ['on_multiline' => 'ignore'],
        'heredoc_indentation' => false,
        'logical_operators' => true,
        'is_null' => true,
        'modernize_types_casting' => true,
        'no_useless_sprintf' => true,
        'no_homoglyph_names' => true,
        'combine_nested_dirname' => true,
        'self_accessor' => true,
        'types_spaces' => ['space' => 'single'],
        'global_namespace_import' => false,
        'increment_style' => false,
        'fopen_flags' => ['b_mode' => true],
        'ordered_imports' => ['imports_order' => ['class', 'function', 'const']],
        'combine_consecutive_issets' => true,
        'single_line_comment_spacing' => false,
        'array_indentation' => true,
        'no_multiline_whitespace_around_double_arrow' => false,
        'fully_qualified_strict_types' => false,
        'nullable_type_declaration_for_default_null_value' => false,
        'declare_strict_types' => true,
        'modernize_strpos' => true,
        'use_arrow_functions' => true,
    ])
    ->setFinder($finder)
    ->setUsingCache(false)
    ->setParallelConfig(ParallelConfigFactory::detect())
    ->setRiskyAllowed(true);
