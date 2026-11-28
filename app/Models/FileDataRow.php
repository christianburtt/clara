<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FileDataRow extends Model
{
    protected $fillable = [
        'row_number',
        'value',
        'file_header_id',
        'saved_file_id',
    ];

    public function fileHeader(): BelongsTo
    {
        return $this->belongsTo(FileHeader::class);
    }

    public function savedFile(): BelongsTo
    {
        return $this->belongsTo(SavedFile::class);
    }
}
