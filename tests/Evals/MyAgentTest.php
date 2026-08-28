<?php

use App\Ai\Agents\MyAgent;

it('is helpful', function () {
    expect(MyAgent::class)
        ->prompt('Are you a helpful assistant?')
        ->toBeCorrect(expected: 'Yes');
});
