<?php

use App\Enums\FileHeaderType;
use App\Models\FileHeader;
use App\Models\SavedFile;
use App\Services\Parser\CsvParserService;
use Illuminate\Http\UploadedFile;
use Inertia\Testing\AssertableInertia as Assert;

test('chat page renders with the dataset and clara greeting', function () {
    $savedFile = SavedFile::factory()->create(['original_name' => 'sales.csv']);
    FileHeader::create([
        'saved_file_id' => $savedFile->id,
        'header_name' => 'revenue',
        'header_type' => FileHeaderType::NUMBER,
        'position' => 0,
    ]);

    $this->get(route('chat.show', $savedFile))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Chat')
            ->where('dataset.id', $savedFile->id)
            ->where('dataset.original_name', 'sales.csv')
            ->where('dataset.columns.0', ['name' => 'revenue', 'type' => 'number'])
            ->has('messages', 1)
            ->where('messages.0.role', 'assistant')
            ->where('messages.0.content', 'Ok, I have your data. Now where do we start?')
        );
});

test('chat page returns 404 for an unknown dataset', function () {
    $this->get(route('chat.show', 999))->assertNotFound();
});

test('sending a message returns the user message and a reply from clara', function () {
    $savedFile = SavedFile::factory()->create();

    $this->postJson(route('chat.messages.store', $savedFile), [
        'content' => '  What are the top products?  ',
        'client_id' => 'client-123',
    ])
        ->assertOk()
        ->assertJsonPath('user_message.role', 'user')
        ->assertJsonPath('user_message.content', 'What are the top products?')
        ->assertJsonPath('user_message.client_id', 'client-123')
        ->assertJsonPath('assistant_message.role', 'assistant')
        ->assertJsonCount(0, 'assistant_message.artifacts');
});

test('asking for a chart returns a chart artifact', function () {
    $savedFile = SavedFile::factory()->create();

    $this->postJson(route('chat.messages.store', $savedFile), ['content' => 'Make me a chart'])
        ->assertOk()
        ->assertJsonPath('assistant_message.artifacts.0.type', 'chart')
        ->assertJsonStructure(['assistant_message' => ['artifacts' => [['id', 'title', 'data' => ['kind', 'labels', 'series']]]]]);
});

test('sending an empty message fails validation', function () {
    $savedFile = SavedFile::factory()->create();

    $this->postJson(route('chat.messages.store', $savedFile), ['content' => ''])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('content');
});

test('upload response includes the saved file id for starting a chat', function () {
    Storage::fake('local');
    $this->mock(CsvParserService::class)->shouldReceive('parseFile')->once();

    $this->post(route('upload.store'), [
        'file' => UploadedFile::fake()->createWithContent('data.csv', "name,amount\nA,1\n"),
    ])->assertRedirect();

    expect(session('uploaded_file.id'))->toBe(SavedFile::first()->id);
});
