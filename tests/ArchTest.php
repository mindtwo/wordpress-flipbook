<?php

declare(strict_types=1);

arch('source files declare strict types')
    ->expect('Mindtwo\Flipbook\WordPress')
    ->toUseStrictTypes();

arch('no debugging calls')
    ->expect(['dd', 'dump', 'var_dump', 'print_r', 'ray'])
    ->not->toBeUsed();
