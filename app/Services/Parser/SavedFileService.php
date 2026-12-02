<?php

namespace App\Services\Parser;

use App\Enums\FileHeaderType;
use App\Models\FileDataRow;
use App\Models\FileHeader;

class SavedFileService
{
    public function addHeader(string $header_name, FileHeaderType $header_type, int $position, int $saved_file_id): FileHeader
    {
        return FileHeader::create([
            'header_name' => $header_name,
            'header_type' => $header_type,
            'position' => $position,
            'saved_file_id' => $saved_file_id,
        ]);
    }

    public function addData(mixed $data, int $file_header_id, int $saved_file_id, ?int $row_number = null): FileDataRow
    {
        return FileDataRow::create([
            'file_header_id' => $file_header_id,
            'saved_file_id' => $saved_file_id,
            'value' => $data,
            'row_number' => $row_number,
        ]);
    }
}
