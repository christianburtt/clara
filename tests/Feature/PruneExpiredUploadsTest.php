<?php

use App\Models\ChatMessage;
use App\Models\FileDataRow;
use App\Models\FileHeader;
use App\Models\SavedFile;
use Illuminate\Support\Facades\Storage;

/**
 * Create a parsed dataset with a stored upload and one chat message.
 */
function uploadedDatasetWithChat(): SavedFile
{
    $savedFile = makeDataset(['Region' => 'string'], [['North'], ['South']]);

    Storage::disk('local')->put($savedFile->path, "Region\nNorth\nSouth\n");

    ChatMessage::create(['saved_file_id' => $savedFile->id, 'role' => 'user', 'content' => 'How many regions?']);

    return $savedFile;
}

test('pruning removes uploads older than 24 hours along with their parsed data, chat and stored file', function () {
    Storage::fake('local');
    $this->freezeTime();

    $savedFile = uploadedDatasetWithChat();

    $this->travel(24)->hours();

    $this->artisan('model:prune', ['--model' => [SavedFile::class]])->assertSuccessful();

    expect(SavedFile::count())->toBe(0)
        ->and(FileHeader::count())->toBe(0)
        ->and(FileDataRow::count())->toBe(0)
        ->and(ChatMessage::count())->toBe(0);

    Storage::disk('local')->assertMissing($savedFile->path);
});

test('pruning keeps uploads younger than 24 hours', function () {
    Storage::fake('local');
    $this->freezeTime();

    $savedFile = uploadedDatasetWithChat();

    $this->travel(24)->hours();
    $this->travel(-1)->minutes();

    $this->artisan('model:prune', ['--model' => [SavedFile::class]])->assertSuccessful();

    expect(SavedFile::count())->toBe(1)
        ->and(FileHeader::count())->toBe(1)
        ->and(FileDataRow::count())->toBe(2)
        ->and(ChatMessage::count())->toBe(1);

    Storage::disk('local')->assertExists($savedFile->path);
});

test('model prune is scheduled hourly', function () {
    $this->artisan('schedule:list')
        ->expectsOutputToContain('0 * * * *  php artisan model:prune')
        ->assertSuccessful();
});
