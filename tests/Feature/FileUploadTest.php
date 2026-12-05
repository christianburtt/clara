<?php

use App\Enums\FileHeaderType;
use App\Models\SavedFile;
use App\Services\Parser\CsvParserService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Ai\Classification;
use Laravel\Ai\Responses\Data\ChoiceAnswer;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

test('home page renders the welcome view with Clara T. agent', function () {
    $response = $this->get(route('home'));

    $response->assertOk();
    $response->assertInertia(fn (Assert $page) => $page->component('Welcome'));
});

/**
 * Fake the column-type classifier so every column is typed with the given choice and confidence.
 */
function fakeHeaderType(string $choice = 'number', float $confidence = 0.95): void
{
    Classification::fake(fn ($prompt) => array_map(
        fn () => new ChoiceAnswer($choice, [$choice => $confidence], $confidence),
        $prompt->questions,
    ))->preventStrayClassifications();
}

test('user can upload and store a csv file', function () {
    Storage::fake('local');
    fakeHeaderType();

    $file = UploadedFile::fake()->createWithContent('customers.csv', "revenue\n100\n250\n");

    $response = $this->post(route('upload.store'), [
        'file' => $file,
    ]);

    $response->assertRedirect();
    $response->assertSessionHas('success');
    $response->assertSessionHas('uploaded_file');

    $uploadedFile = session('uploaded_file');
    expect($uploadedFile['original_name'])->toBe('customers.csv')
        ->and($uploadedFile['extension'])->toBe('csv')
        ->and($uploadedFile['path'])->not->toBeEmpty();

    Storage::disk('local')->assertExists($uploadedFile['path']);

    $savedFile = SavedFile::sole();
    expect($savedFile->headers()->sole())
        ->header_name->toBe('revenue')
        ->header_type->toBe(FileHeaderType::NUMBER);
    $this->assertDatabaseCount('file_data_rows', 2);
});

/**
 * Fake the column-type classifier with one type per column, in column order.
 *
 * @param  list<string>  $types
 */
function fakeHeaderTypes(array $types): void
{
    Classification::fake(fn ($prompt) => collect($prompt->questions)
        ->map(fn ($question, string $key) => new ChoiceAnswer($types[(int) substr($key, strlen(CsvParserService::QUESTION_KEY_PREFIX))], [], 0.95))
        ->all()
    )->preventStrayClassifications();
}

/**
 * Upload a CSV and return each stored row's values, keyed by header name.
 *
 * @return array<int, array<string, string|null>>
 */
function uploadAndReadRows(string $csv): array
{
    test()->post(route('upload.store'), [
        'file' => UploadedFile::fake()->createWithContent('data.csv', $csv),
    ])->assertRedirect();

    $savedFile = SavedFile::sole();
    $headerNames = $savedFile->headers()->pluck('header_name', 'id');

    return $savedFile->cells()->orderBy('id')->get()
        ->groupBy('row_number')
        ->map(fn ($cells) => $cells->mapWithKeys(fn ($cell) => [$headerNames[$cell->file_header_id] => $cell->value])->all())
        ->all();
}

test('a text value split by an unquoted comma is rejoined so later columns stay aligned', function () {
    Storage::fake('local');
    fakeHeaderTypes(['string', 'number', 'date']);

    expect(uploadAndReadRows("name,amount,ordered_on\nSmith, Jane,100,2026-01-05\nAda,50,2026-01-06\n"))->toBe([
        1 => ['name' => 'Smith, Jane', 'amount' => '100', 'ordered_on' => '2026-01-05'],
        2 => ['name' => 'Ada', 'amount' => '50', 'ordered_on' => '2026-01-06'],
    ]);
});

test('realigning a row checks a date column without crashing on text that is not a date', function () {
    Storage::fake('local');
    fakeHeaderTypes(['string', 'date']);

    expect(uploadAndReadRows("name,ordered_on\nSmith, Jane,2026-01-05\n"))->toBe([
        1 => ['name' => 'Smith, Jane', 'ordered_on' => '2026-01-05'],
    ]);
});

test('the last text column takes any leftover cells', function () {
    Storage::fake('local');
    fakeHeaderTypes(['number', 'string']);

    expect(uploadAndReadRows("id,notes\n1,Good, fast delivery\n"))->toBe([
        1 => ['id' => '1', 'notes' => 'Good, fast delivery'],
    ]);
});

test('extra cells that fit no column are dropped instead of failing the upload', function () {
    Storage::fake('local');
    fakeHeaderTypes(['number', 'number']);

    expect(uploadAndReadRows("units,price\n3,10,99\n"))->toBe([
        1 => ['units' => '3', 'price' => '10'],
    ]);
});

test('all column headers are classified in a single call', function () {
    Storage::fake('local');
    fakeHeaderType();

    $this->post(route('upload.store'), [
        'file' => UploadedFile::fake()->createWithContent('orders.csv', "units,,price\n3,,10\n"),
    ])->assertRedirect();

    Classification::assertClassified(fn ($prompt) => $prompt->state === [CsvParserService::STATE => ['units', 'price']]
        && array_keys($prompt->questions) === ['column_0', 'column_2']
        && $prompt->questions['column_2']->instructions === CsvParserService::QUESTION.' Column: "price"'
        && $prompt->questions['column_2']->options === CsvParserService::OPTIONS);

    expect(SavedFile::sole()->headers()->orderBy('position')->get()->map(fn ($h) => [$h->header_name, $h->header_type])->all())
        ->toBe([['units', FileHeaderType::NUMBER], ['unknown', FileHeaderType::OTHER], ['price', FileHeaderType::NUMBER]]);
});

test('columns fall back to other when the classifier is not confident', function () {
    Storage::fake('local');
    fakeHeaderType(confidence: 0.5);

    $this->post(route('upload.store'), [
        'file' => UploadedFile::fake()->createWithContent('customers.csv', "revenue\n100\n"),
    ])->assertRedirect();

    expect(SavedFile::sole()->headers()->sole()->header_type)->toBe(FileHeaderType::OTHER);
});

test('parsed cells record their row number so records can be reassembled', function () {
    Storage::fake('local');
    fakeHeaderType();

    $this->post(route('upload.store'), [
        'file' => UploadedFile::fake()->createWithContent('orders.csv', "units,price\n3,10\n5,20\n"),
    ])->assertRedirect();

    $cells = SavedFile::sole()->cells()->orderBy('id')->get(['row_number', 'value']);

    expect($cells->map(fn ($cell) => [$cell->row_number, $cell->value])->all())
        ->toBe([[1, '3'], [1, '10'], [2, '5'], [2, '20']]);
});

/**
 * Build an .xlsx upload from rows of cell values. Cells given as DateTime are
 * stored as Excel dates; strings starting with "=" become formulas.
 *
 * @param  list<list<mixed>>  $rows
 */
function fakeXlsx(string $name, array $rows): UploadedFile
{
    $spreadsheet = new Spreadsheet;
    $sheet = $spreadsheet->getActiveSheet();

    foreach ($rows as $r => $row) {
        foreach ($row as $c => $value) {
            $coordinate = [$c + 1, $r + 1];

            if ($value instanceof DateTimeInterface) {
                $sheet->setCellValue($coordinate, ExcelDate::PHPToExcel($value));
                $sheet->getStyle($coordinate)->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_DATE_YYYYMMDD);
            } else {
                $sheet->setCellValue($coordinate, $value);
            }
        }
    }

    $path = tempnam(sys_get_temp_dir(), 'xlsx');
    (new Xlsx($spreadsheet))->save($path);

    return UploadedFile::fake()->createWithContent($name, (string) file_get_contents($path));
}

test('user can upload an xlsx file and its rows are parsed', function () {
    Storage::fake('local');
    fakeHeaderTypes(['string', 'number', 'date', 'number']);

    $this->post(route('upload.store'), [
        'file' => fakeXlsx('sales_q4.xlsx', [
            ['region', 'units', 'ordered_on', 'total'],
            ['North', 3, new DateTimeImmutable('2026-01-05'), '=B2*10'],
            [],
            ['South', 2.5, new DateTimeImmutable('2026-01-06'), '=B4*10'],
        ]),
    ])->assertRedirect()->assertSessionHas('success');

    expect(session('uploaded_file')['extension'])->toBe('xlsx');

    $savedFile = SavedFile::sole();
    $headerNames = $savedFile->headers()->pluck('header_name', 'id');

    $rows = $savedFile->cells()->orderBy('id')->get()
        ->groupBy('row_number')
        ->map(fn ($cells) => $cells->mapWithKeys(fn ($cell) => [$headerNames[$cell->file_header_id] => $cell->value])->all())
        ->all();

    expect($rows)->toBe([
        1 => ['region' => 'North', 'units' => '3', 'ordered_on' => '2026-01-05', 'total' => '30'],
        2 => ['region' => 'South', 'units' => '2.5', 'ordered_on' => '2026-01-06', 'total' => '25'],
    ]);
});

test('file upload requires a file', function () {
    Storage::fake('local');

    $response = $this->post(route('upload.store'), []);

    $response->assertSessionHasErrors('file');
});

test('file upload rejects unsupported file types', function () {
    Storage::fake('local');

    $file = UploadedFile::fake()->create('document.pdf', 150, 'application/pdf');

    $response = $this->post(route('upload.store'), [
        'file' => $file,
    ]);

    $response->assertSessionHasErrors('file');
});

test('supports json upload responses', function () {
    Storage::fake('local');
    fakeHeaderType();

    $file = UploadedFile::fake()->createWithContent('metrics.csv', "visits\n42\n");

    $response = $this->postJson(route('upload.store'), [
        'file' => $file,
    ]);

    $response->assertCreated();
    $response->assertJsonStructure([
        'message',
        'file' => [
            'id',
            'original_name',
            'stored_name',
            'path',
            'size',
            'extension',
            'mime_type',
            'uploaded_at',
        ],
    ]);
});
