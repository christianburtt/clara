<?php

use App\Enums\FileHeaderType;
use App\Services\Agents\DecisionAgents\JevAgent;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    config(['services.jev.base_url' => 'https://jev.test']);
    Http::preventStrayRequests();
});

test('it returns the chosen header type when jev is confident', function () {
    Http::fake([
        'jev.test/*' => Http::response([
            'answers' => ['question_name' => ['choice' => 'number', 'confidence' => 0.92]],
        ]),
    ]);

    $response = (new JevAgent)->option('The column is profit', 'What type of data can we expect?', ['string' => 'text based', 'number' => 'numeric', 'other' => 'anything else']);

    expect($response)->toBe(FileHeaderType::NUMBER);
});

test('it falls back to other when jev confidence is below the threshold', function () {
    Http::fake([
        'jev.test/*' => Http::response([
            'answers' => ['question_name' => ['choice' => 'number', 'confidence' => 0.5]],
        ]),
    ]);

    $response = (new JevAgent)->option('The column is profit', 'What type of data can we expect?', []);

    expect($response)->toBe(FileHeaderType::OTHER);
});

test('it throws when the jev request fails', function () {
    Http::fake(['jev.test/*' => Http::response(status: 500)]);

    (new JevAgent)->option('The column is profit', 'What type of data can we expect?', []);
})->throws(Exception::class);
