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
}
