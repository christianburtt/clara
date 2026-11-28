<?php

use App\Services\Agents\DecisionAgents\JevAgent;

test('it returns a proper value for options', function () {
    $jevAgent = new JevAgent;
    $response = $jevAgent->option('The column is profit', 'What type of data can we expect?', ['string' => 'text based', 'number' => 'numeric', 'other' => 'anything else']);
    expect($response)->toBe('number');
});
