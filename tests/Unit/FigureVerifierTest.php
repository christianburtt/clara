<?php

use App\Services\Chat\FigureVerifier;

test('figures that match known values, allowing for rounding and shorthand, are verified', function () {
    $verifier = new FigureVerifier;

    $text = 'North brought in $2,500.50 (about $2.5k), South 700. Total 3.65 thousand over 7 orders in 2026.';

    expect($verifier->unverified($text, [2500.5, 700, 3650.75, 7]))->toBe([]);
});

test('invented figures are reported', function () {
    $verifier = new FigureVerifier;

    expect($verifier->unverified('Revenue was $9,999 and grew 37.5%.', [2500.5, 700]))
        ->toBe(['$9,999', '37.5%']);
});

test('one-step arithmetic on known values is allowed', function () {
    $verifier = new FigureVerifier;

    // 2500.5 - 700 = 1800.5; 700 / 2500.5 = 28%; (2500.5 - 700) / 700 = 257%
    $text = 'North beat South by 1,800.50. South is 28% of North; North is 257% higher.';

    expect($verifier->unverified($text, [2500.5, 700]))->toBe([]);
});

test('small integers, years, dates and figures from the question are ignored', function () {
    $verifier = new FigureVerifier;

    $text = 'Here are the top 5 regions for 2026, from 2026-01-15 to 03/07/2026, above your 450 threshold.';

    expect($verifier->unverified($text, [], 'Which regions sold more than 450?'))->toBe([]);
});
