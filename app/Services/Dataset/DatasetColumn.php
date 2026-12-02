<?php

namespace App\Services\Dataset;

use App\Enums\FileHeaderType;

final readonly class DatasetColumn
{
    public function __construct(
        public string $name,
        public FileHeaderType $type,
        public int $headerId,
        public int $position,
    ) {}
}
