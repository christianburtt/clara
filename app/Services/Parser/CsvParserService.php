<?php

namespace App\Services\Parser;

use App\Enums\FileHeaderType;
use App\Models\FileHeader;
use App\Models\SavedFile;
use App\Services\Agents\DecisionAgents\JevAgent;
use Carbon\Carbon;
use Carbon\Exceptions\InvalidDateException;
use Illuminate\Support\Facades\Storage;

class CsvParserService
{
    const string STATE = 'The header column name is: ';

    const string QUESTION = 'What is the most likely data type for this column?';

    const array OPTIONS = ['string' => 'text based', 'number' => 'numeric', 'date' => 'a specific date, not a range or timestamp', 'other' => 'anything else'];

    public function __construct(private readonly SavedFileService $savedFileService) {}

    public function parseFile(SavedFile $savedFile): void
    {
        $file = Storage::disk('local')->readStream($savedFile->path);

        if (! $file) {
            throw new \Exception('File not found');
        }
        $headerData = $this->parseHeader($file, $savedFile->id);

        $rowCount = 1;

        while (($row = fgetcsv($file)) !== false) {
            $this->addRow($row, $headerData);
            $rowCount++;
        }
        fclose($file);

    }

    /**
     * @param  resource  $file
     * @return array<FileHeader>
     *
     * @throws \Exception
     */
    private function parseHeader(mixed $file, int $savedFileId): array
    {
        $headerData = [];
        $headerRow = fgetcsv($file);

        $jevAgent = app(JevAgent::class);

        /**
         * @var $i int
         * @var $header string
         */
        foreach ($headerRow as $i => $header) {
            $header = trim($header);

            if (blank($header)) {
                $headerData[] = $this->savedFileService->addHeader(
                    header_name: 'unknown',
                    header_type: FileHeaderType::OTHER,
                    position: $i,
                    saved_file_id: $savedFileId);

                continue;
            }

            $headerData[] = $this->savedFileService->addHeader(
                header_name: $header,
                header_type: $jevAgent->option(self::STATE.$header, self::QUESTION, self::OPTIONS),
                position: $i,
                saved_file_id: $savedFileId);
        }

        return $headerData;
    }

    /**
     * @param  array<FileHeader>  $headerData
     */
    private function addRow(array|false $csvData, array $headerData): void
    {
        $strictValidation = count($csvData) > count($headerData);

        foreach ($csvData as $i => $value) {
            if (blank($value) && $headerData[$i]->header_type === FileHeaderType::OTHER) {
                continue;
            }

            if ($strictValidation) {
                $isValidData = $this->validateDataForHeader($value, $headerData[$i]->header_type);

                if ($isValidData) {
                    $this->savedFileService
                        ->addData(
                            $value,
                            $headerData[$i]->id,
                            $headerData[$i]->saved_file_id);

                    continue;
                }

                // check next column against current header
                // if a string had a comma in it, the data would be off by one
                $isValidData = $this->validateDataForHeader($csvData[$i + 1], $headerData[$i]->header_type);
                if ($isValidData) {
                    $this->savedFileService
                        ->addData(
                            $value,
                            $headerData[$i]->id,
                            $headerData[$i]->saved_file_id);

                    continue;
                }

                // TODO more in-depth validation here
                continue;
            }

            $this->savedFileService
                ->addData(
                    $value,
                    $headerData[$i]->id,
                    $headerData[$i]->saved_file_id);
        }
    }

    private function validateDate($testValue): bool
    {
        try {
            Carbon::parse($testValue);

            return true;
        } catch (InvalidDateException $e) {
            return false;
        }
    }

    private function validateDataForHeader(mixed $value, FileHeaderType $headerType): bool
    {
        return match ($headerType) {
            FileHeaderType::NUMBER => is_numeric($value),
            FileHeaderType::DATE => $this->validateDate($value),
            default => true,
        };
    }
}
