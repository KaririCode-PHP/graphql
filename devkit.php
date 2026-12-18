<?php

declare(strict_types=1);

// KaririCode Devkit (kcode) installs the toolchain into .kcode/ and runs it
// with the configs committed at the root (ADR-003). Versions are exact,
// so every run uses the toolchain the gates were last verified with (§32).
return [
    'quality_profile' => 'kariricode',
    'root_configs' => true,
    'tools' => [
        'phpunit' => '11.5.56',
        'phpstan' => '2.3.7',
        'phpstan/phpstan-strict-rules' => '2.1.2',
        'phpstan/phpstan-phpunit' => '2.1.4',
        'psalm' => '6.19.1',
        'php-cs-fixer' => '3.95.27',
        'infection/infection' => '0.35.5',
        'tomasvotruba/cognitive-complexity' => '1.2.0',
    ],
    // Instruction lanes of the request path (Specification 4.8.1 §13.4,
    // E-078; ADR-010): composer perf-cachegrind, which needs Valgrind.
    'performance' => [
        'benchmarks' => [
            'graphql-query' => ['script' => 'tools/quality/lane-query.php'],
            'graphql-input' => ['script' => 'tools/quality/lane-input.php'],
        ],
        'modes' => ['opcache', 'jit'],
        'tolerance' => 0.01,
        'instruction_baseline' => 'tools/quality/devkit-instructions.json',
    ],
];
