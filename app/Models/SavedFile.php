<?php

namespace App\Models;

use Database\Factories\SavedFileFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['original_name', 'stored_name', 'path', 'size', 'extension', 'mime_type'])]

class SavedFile extends Model
{
    /** @use HasFactory<SavedFileFactory> */
    use HasFactory;

    /**
     * The normalized column headers parsed from this file.
     *
     * @return HasMany<FileHeader, $this>
     */
    public function headers(): HasMany
    {
        return $this->hasMany(FileHeader::class)->orderBy('position');
    }

    /**
     * The raw cells parsed from this file.
     *
     * @return HasMany<FileDataRow, $this>
     */
    public function cells(): HasMany
    {
        return $this->hasMany(FileDataRow::class);
    }

    /**
     * The conversation Clara has had about this file, oldest first.
     *
     * @return HasMany<ChatMessage, $this>
     */
    public function chatMessages(): HasMany
    {
        return $this->hasMany(ChatMessage::class)->orderBy('id');
    }
}
