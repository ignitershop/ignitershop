<?php

declare(strict_types=1);

// Fixture of Tests\Unit\App\TextOverridesTest: the namespace registered
// first, which the framework alone would let the second one override.
return [
    'line'  => 'first',
    'group' => [
        'kept'     => 'first',
        'replaced' => 'first',
    ],
];
