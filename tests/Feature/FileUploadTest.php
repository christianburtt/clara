<?php

use App\Enums\FileHeaderType;
use App\Models\SavedFile;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

test('home page renders the welcome view with Clara agent', function () {
    $response = $this->get(route('home'));

    $response->assertOk();
    $response->assertInertia(fn (Assert $page) => $page->component('Welcome'));
});

/**
 * Point the Jev column-type agent at a fake endpoint that always answers "number".
 */
function fakeJevNumberResponse(): void
{
    config(['services.jev.base_url' => 'https://jev.test']);

    Http::preventStrayRequests();
    Http::fake([
        'jev.test/*' => Http::response([
            'answers' => ['question_name' => ['choice' => 'number', 'confidence' => 0.95]],
        ]),
    ]);
}

test('user can upload and store a csv file', function () {
    Storage::fake('local');
    fakeJevNumberResponse();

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

test('parsed cells record their row number so records can be reassembled', function () {
    Storage::fake('local');
    fakeJevNumberResponse();

    $this->post(route('upload.store'), [
        'file' => UploadedFile::fake()->createWithContent('orders.csv', "units,price\n3,10\n5,20\n"),
    ])->assertRedirect();

    $cells = SavedFile::sole()->cells()->orderBy('id')->get(['row_number', 'value']);

    expect($cells->map(fn ($cell) => [$cell->row_number, $cell->value])->all())
        ->toBe([[1, '3'], [1, '10'], [2, '5'], [2, '20']]);
});

// TODO: Re-enable once CsvParserService (or an Excel parser) can read XLSX files.
/*
test('user can upload and store an xlsx file', function () {
    Storage::fake('local');

    $file = UploadedFile::fake()->create('sales_q4.xlsx', 250, 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');

    $response = $this->post(route('upload.store'), [
        'file' => $file,
    ]);

    $response->assertRedirect();
    $response->assertSessionHas('uploaded_file');

    $uploadedFile = session('uploaded_file');
    expect($uploadedFile['original_name'])->toBe('sales_q4.xlsx')
        ->and($uploadedFile['extension'])->toBe('xlsx');

    Storage::disk('local')->assertExists($uploadedFile['path']);
});
*/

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
    fakeJevNumberResponse();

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
