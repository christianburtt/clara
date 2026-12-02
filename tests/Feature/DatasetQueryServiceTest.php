<?php

use App\Models\FileDataRow;
use App\Services\Dataset\DatasetQueryException;
use App\Services\Dataset\DatasetQueryService;

beforeEach(function () {
    $this->queries = app(DatasetQueryService::class);
});

test('it sums a number column grouped by a string column, largest first', function () {
    $result = $this->queries->run(salesDataset(), [
        'group_by' => [['column' => 'region']],
        'metrics' => [['function' => 'sum', 'column' => 'Revenue']],
    ], 'q1');

    expect($result->columns)->toBe(['Region', 'sum_Revenue'])
        ->and($result->rows)->toBe([
            ['North', 2500.5],
            ['South', 700],
            ['East', 450.25],
            ['West', null],
        ])
        ->and($result->rowsScanned)->toBe(7)
        ->and($result->rowsMatched)->toBe(7);
});

test('filters are applied before aggregating', function () {
    $result = $this->queries->run(salesDataset(), [
        'filters' => [
            ['column' => 'Status', 'operator' => '=', 'value' => 'PAID'],
            ['column' => 'Revenue', 'operator' => '>=', 'value' => '400'],
        ],
        'metrics' => [
            ['function' => 'count'],
            ['function' => 'avg', 'column' => 'Revenue', 'alias' => 'average'],
        ],
    ], 'q1');

    expect($result->columns)->toBe(['count', 'average'])
        ->and($result->rows)->toBe([[3, 816.916667]])
        ->and($result->rowsMatched)->toBe(3);
});

test('date columns can be bucketed by month and are sorted chronologically', function () {
    $result = $this->queries->run(salesDataset(), [
        'group_by' => [['column' => 'Order Date', 'bucket' => 'month']],
        'metrics' => [['function' => 'count']],
    ], 'q1');

    expect($result->columns)->toBe(['Order Date (month)', 'count'])
        ->and($result->rows)->toBe([['2026-01', 2], ['2026-02', 3], ['2026-03', 2]]);
});

test('date filters compare as dates', function () {
    $result = $this->queries->run(salesDataset(), [
        'filters' => [['column' => 'Order Date', 'operator' => '>', 'value' => 'February 28, 2026']],
        'select' => ['Region'],
    ], 'q1');

    expect($result->rows)->toBe([['North'], ['West']]);
});

test('row mode returns sorted, limited records and reports truncation', function () {
    $result = $this->queries->run(salesDataset(), [
        'select' => ['Region', 'Revenue'],
        'sort' => [['column' => 'Revenue', 'direction' => 'desc']],
        'limit' => 2,
    ], 'q1');

    expect($result->rows)->toBe([['North', 1200.5], ['North', 1000]])
        ->and($result->truncated)->toBeTrue()
        ->and($result->rowsMatched)->toBe(7);
});

test('pivot-ready results group by two columns', function () {
    $result = $this->queries->run(salesDataset(), [
        'group_by' => [['column' => 'Order Date', 'bucket' => 'month'], ['column' => 'Region']],
        'metrics' => [['function' => 'sum', 'column' => 'Revenue', 'alias' => 'revenue']],
        'filters' => [['column' => 'Region', 'operator' => 'in', 'value' => ['North', 'South']]],
    ], 'q1');

    expect($result->rows)->toBe([
        ['2026-01', 'North', 1200.5],
        ['2026-01', 'South', 800],
        ['2026-02', 'North', 1000],
        ['2026-02', 'South', -100],
        ['2026-03', 'North', 300],
    ]);
});

test('unknown columns produce an error that lists the real ones', function () {
    $this->queries->run(salesDataset(), ['group_by' => [['column' => 'Country']]], 'q1');
})->throws(DatasetQueryException::class, 'Unknown column "Country". Available columns: "Region", "Revenue", "Order Date", "Status".');

test('the profile summarizes every column', function () {
    $profile = $this->queries->profile(salesDataset());

    expect($profile['row_count'])->toBe(7)
        ->and($profile['columns'][1])->toMatchArray(['name' => 'Revenue', 'type' => 'number', 'non_empty' => 6, 'min' => -100, 'max' => 1200.5, 'sum' => 3650.75])
        ->and($profile['columns'][2])->toMatchArray(['earliest' => '2026-01-15', 'latest' => '2026-03-07'])
        ->and($profile['columns'][0]['top_values'])->toBe(['North' => 3, 'South' => 2, 'East' => 1, 'West' => 1]);
});

test('files ingested without row numbers are not queryable', function () {
    $savedFile = salesDataset();
    FileDataRow::where('saved_file_id', $savedFile->id)->update(['row_number' => null]);

    expect($this->queries->isQueryable($savedFile))->toBeFalse();
});
