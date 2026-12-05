<?php

namespace App\Services\Parser;

use App\Enums\FileHeaderType;
use App\Models\FileHeader;
use App\Models\SavedFile;
use Carbon\Carbon;
use Carbon\Exceptions\InvalidDateException;
use Illuminate\Support\Facades\Storage;
use Laravel\Ai\Classification;
use Laravel\Ai\Classification\Choice;

class CsvParserService
{
    /** State key under which every column name in the file is sent to the classifier. */
    const string STATE = 'column_names';

    const string QUESTION = 'What is the most likely data type for this column?';

    const string QUESTION_KEY_PREFIX = 'column_';

    const array OPTIONS = ['string' => 'text based', 'number' => 'numeric', 'date' => 'a specific date, not a range or timestamp', 'other' => 'anything else'];

    /** Below this confidence a column is typed as OTHER rather than trusting the classifier's guess. */
    const float CONFIDENCE_THRESHOLD = 0.7;

    public function __construct(private readonly SavedFileService $savedFileService) {}

    public function parseFile(SavedFile $savedFile): void
    {
        $file = Storage::disk('local')->readStream($savedFile->path);

        if (! $file) {
            throw new \Exception('File not found');
        }
        $headerData = $this->parseHeader($file, $savedFile->id);

        $rowNumber = 1;

        while (($row = fgetcsv($file)) !== false) {
            $this->addRow($row, $headerData, $rowNumber);
            $rowNumber++;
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
        $headerRow = array_map(fn (?string $header): string => trim((string) $header), fgetcsv($file));
        $headerTypes = $this->classifyHeaders(array_filter($headerRow, filled(...)));

        $headerData = [];

        foreach ($headerRow as $i => $header) {
            $headerData[] = $this->savedFileService->addHeader(
                header_name: blank($header) ? 'unknown' : $header,
                header_type: $headerTypes[$i] ?? FileHeaderType::OTHER,
                position: $i,
                saved_file_id: $savedFileId);
        }

        return $headerData;
    }

    /**
     * Ask the classifier which data type each column most likely holds, in a single call.
     *
     * Every column gets its own question, keyed by position, and the classifier
     * sees all the column names as context.
     *
     * @param  array<int, string>  $headers  Non-blank header names keyed by column position.
     * @return array<int, FileHeaderType>
     */
    private function classifyHeaders(array $headers): array
    {
        if ($headers === []) {
            return [];
        }

        $questions = [];

        foreach ($headers as $i => $header) {
            $questions[self::QUESTION_KEY_PREFIX.$i] = new Choice(self::QUESTION.' Column: "'.$header.'"', self::OPTIONS);
        }

        $response = Classification::of([self::STATE => array_values($headers)])
            ->questions($questions)
            ->classify();

        $types = [];

        foreach ($headers as $i => $header) {
            $answer = $response->answer(self::QUESTION_KEY_PREFIX.$i);
            $confidence = $answer->confidence ?? $answer->probabilityOf($answer->choice);

            $types[$i] = $confidence >= self::CONFIDENCE_THRESHOLD
                ? FileHeaderType::tryFrom($answer->choice) ?? FileHeaderType::OTHER
                : FileHeaderType::OTHER;
        }

        return $types;
    }

    /**
     * @param  array<FileHeader>  $headerData
     * @param  int  $rowNumber  1-based data row index, used to reassemble cells into records.
     */
    private function addRow(array|false $csvData, array $headerData, int $rowNumber): void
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
                            $headerData[$i]->saved_file_id,
                            $rowNumber);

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
                            $headerData[$i]->saved_file_id,
                            $rowNumber);

                    continue;
                }

                // TODO more in-depth validation here
                continue;
            }

            $this->savedFileService
                ->addData(
                    $value,
                    $headerData[$i]->id,
                    $headerData[$i]->saved_file_id,
                    $rowNumber);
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
