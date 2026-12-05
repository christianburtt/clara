<?php

namespace App\Models;

use App\Enums\FileHeaderType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FileHeader extends Model
{
    protected $fillable = [
        'header_name',
        'saved_file_id',
        'header_type',
        'position',
    ];

    protected $casts = [
        'header_type' => FileHeaderType::class,
    ];

    /**
     * @return BelongsTo<SavedFile, $this>
     */
    public function savedFile(): BelongsTo
    {
        return $this->belongsTo(SavedFile::class);
    }
}
