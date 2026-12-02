<?php

use App\Enums\FileHeaderType;
use App\Models\FileDataRow;
use App\Models\FileHeader;
use App\Models\SavedFile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind different classes or traits.
|
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

expect()->extend('toBeOne', function () {
    return $this->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

/**
 * Create a parsed dataset the way CsvParserService stores it: one header per
 * column and one cell per value, tagged with its row number.
 *
 * @param  array<string, string>  $columns  name => FileHeaderType value
 * @param  list<list<string|null>>  $rows
 */
function makeDataset(array $columns, array $rows, string $name = 'sales.csv'): SavedFile
{
    $savedFile = SavedFile::factory()->create(['original_name' => $name]);

    $headers = [];
    foreach (array_keys($columns) as $position => $column) {
        $headers[] = FileHeader::create([
            'saved_file_id' => $savedFile->id,
            'header_name' => $column,
            'header_type' => FileHeaderType::from($columns[$column]),
            'position' => $position,
        ]);
    }

    foreach ($rows as $index => $row) {
        foreach ($row as $position => $value) {
            if ($value === null) {
                continue;
            }

            FileDataRow::create([
                'saved_file_id' => $savedFile->id,
                'file_header_id' => $headers[$position]->id,
                'row_number' => $index + 1,
                'value' => $value,
            ]);
        }
    }

    return $savedFile;
}

function salesDataset(): SavedFile
{
    return makeDataset(
        ['Region' => 'string', 'Revenue' => 'number', 'Order Date' => 'date', 'Status' => 'string'],
        [
            ['North', '$1,200.50', '2026-01-15', 'paid'],
            ['South', '800', '2026-01-20', 'paid'],
            ['North', '1,000', '2026-02-03', 'refunded'],
            ['East', '450.25', '2026-02-10', 'paid'],
            ['South', '(100)', '2026-02-28', 'paid'],
            ['North', '300', '2026-03-05', 'paid'],
            ['West', null, '2026-03-07', 'pending'],
        ],
    );
}
