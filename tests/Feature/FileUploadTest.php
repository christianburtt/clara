<?php

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

test('home page renders the welcome view with Clara agent', function () {
    $response = $this->get(route('home'));

    $response->assertOk();
    $response->assertInertia(fn (Assert $page) => $page->component('Welcome'));
});

test('user can upload and store a csv file', function () {
    Storage::fake('local');

    $file = UploadedFile::fake()->create('customers.csv', 100, 'text/csv');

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
});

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

    $file = UploadedFile::fake()->create('metrics.csv', 50, 'text/csv');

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
