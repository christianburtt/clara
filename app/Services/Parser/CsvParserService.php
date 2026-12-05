<?php

namespace App\Services\Parser;

use App\Enums\FileHeaderType;
use App\Models\FileHeader;
use App\Models\SavedFile;
use App\Services\Dataset\ValueParser;
use Illuminate\Support\Facades\Storage;
use Laravel\Ai\Classification;
use Laravel\Ai\Classification\Choice;
use Laravel\Ai\Responses\Data\ChoiceAnswer;
use PhpOffice\PhpSpreadsheet\Calculation\Exception as CalculationException;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;

class CsvParserService
{
    /** State key under which every column name in the file is sent to the classifier. */
    const string STATE = 'column_names';

    const string QUESTION = 'What is the most likely data type for this column?';

    const string QUESTION_KEY_PREFIX = 'column_';

    const array OPTIONS = ['string' => 'text based', 'number' => 'numeric', 'date' => 'a specific date, not a range or timestamp', 'other' => 'anything else'];

    /** Below this confidence a column is typed as OTHER rather than trusting the classifier's guess. */
    const float CONFIDENCE_THRESHOLD = 0.7;

    /** Spreadsheet extensions read with PhpSpreadsheet; anything else is read as CSV. */
    const array SPREADSHEET_EXTENSIONS = ['xlsx', 'xls'];

    public function __construct(
        private readonly SavedFileService $savedFileService,
        private readonly ValueParser $valueParser,
    ) {}

    public function parseFile(SavedFile $savedFile): void
    {
        $rows = in_array(strtolower($savedFile->extension), self::SPREADSHEET_EXTENSIONS, true)
            ? $this->spreadsheetRows($savedFile)
            : $this->csvRows($savedFile);

        $headerData = null;
        $rowNumber = 1;

        foreach ($rows as $row) {
            if ($headerData === null) {
                $headerData = $this->parseHeader($row, $savedFile->id);

                continue;
            }

            $this->addRow($row, $headerData, $rowNumber);
            $rowNumber++;
        }
    }

    /**
     * @return \Generator<int, list<string|null>>
     *
     * @throws \Exception
     */
    private function csvRows(SavedFile $savedFile): \Generator
    {
        $file = Storage::disk('local')->readStream($savedFile->path);

        if (! $file) {
            throw new \Exception('File not found');
        }

        try {
            while (($row = fgetcsv($file)) !== false) {
                yield $row;
            }
        } finally {
            fclose($file);
        }
    }

    /**
     * Read the workbook's active sheet (the one shown when it is opened) row by row.
     *
     * Rows with no values are skipped, dates become Y-m-d strings and formulas
     * are replaced by their results, so cells look like they would in a CSV export.
     *
     * @return \Generator<int, list<string|null>>
     */
    private function spreadsheetRows(SavedFile $savedFile): \Generator
    {
        $spreadsheet = IOFactory::load(Storage::disk('local')->path($savedFile->path));
        $sheet = $spreadsheet->getActiveSheet();
        $lastColumn = $sheet->getHighestDataColumn();

        try {
            foreach ($sheet->getRowIterator(1, $sheet->getHighestDataRow()) as $row) {
                $cells = [];

                foreach ($row->getCellIterator('A', $lastColumn) as $cell) {
                    $cells[] = $this->spreadsheetCellValue($cell);
                }

                if (array_filter($cells, fn (?string $value): bool => $value !== null) !== []) {
                    yield $cells;
                }
            }
        } finally {
            $spreadsheet->disconnectWorksheets();
        }
    }

    private function spreadsheetCellValue(Cell $cell): ?string
    {
        try {
            $value = $cell->getCalculatedValue();
        } catch (CalculationException) {
            $value = $cell->getOldCalculatedValue();
        }

        if ($value === null || $value === '') {
            return null;
        }

        if (is_bool($value)) {
            return $value ? 'TRUE' : 'FALSE';
        }

        if (is_numeric($value) && ExcelDate::isDateTime($cell)) {
            $date = ExcelDate::excelToDateTimeObject((float) $value);

            return $date->format($date->format('His') === '000000' ? 'Y-m-d' : 'Y-m-d H:i:s');
        }

        return is_scalar($value) ? (string) $value : null;
    }

    /**
     * @param  list<string|null>  $headerRow
     * @return array<FileHeader>
     *
     * @throws \Exception
     */
    private function parseHeader(array $headerRow, int $savedFileId): array
    {
        $headerRow = array_map(fn (?string $header): string => trim((string) $header), $headerRow);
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

            if (! $answer instanceof ChoiceAnswer) {
                $types[$i] = FileHeaderType::OTHER;

                continue;
            }

            $confidence = $answer->confidence ?? $answer->probabilityOf($answer->choice);

            $types[$i] = $confidence >= self::CONFIDENCE_THRESHOLD
                ? FileHeaderType::tryFrom($answer->choice) ?? FileHeaderType::OTHER
                : FileHeaderType::OTHER;
        }

        return $types;
    }

    /**
     * Store one data row, realigning it first if it has more cells than there are headers.
     *
     * @param  list<string|null>  $csvData
     * @param  array<FileHeader>  $headerData
     * @param  int  $rowNumber  1-based data row index, used to reassemble cells into records.
     */
    private function addRow(array $csvData, array $headerData, int $rowNumber): void
    {
        foreach ($this->alignCells($csvData, $headerData) as $i => $value) {
            if ($value === null || (blank($value) && $headerData[$i]->header_type === FileHeaderType::OTHER)) {
                continue;
            }

            $this->savedFileService->addData($value, $headerData[$i]->id, $headerData[$i]->saved_file_id, $rowNumber);
        }
    }

    /**
     * Map a row's cells onto the headers by position.
     *
     * When a text value contains an unquoted comma it is split across extra
     * cells and everything after it shifts right. A text column takes the
     * following cells back while they don't fit the next column's type (or,
     * for the last column, takes whatever is left over). Leftover cells that
     * can't be placed are dropped.
     *
     * @param  list<string|null>  $csvData
     * @param  array<FileHeader>  $headerData
     * @return array<int, string|null> Cell values keyed by header index; null when the row is short.
     */
    private function alignCells(array $csvData, array $headerData): array
    {
        $extraCells = count($csvData) - count($headerData);
        $cursor = 0;
        $aligned = [];

        foreach ($headerData as $i => $header) {
            $value = $csvData[$cursor++] ?? null;

            while ($extraCells > 0 && $header->header_type === FileHeaderType::STRING
                && (! isset($headerData[$i + 1]) || ! $this->fitsType($csvData[$cursor], $headerData[$i + 1]->header_type))) {
                $value .= ','.$csvData[$cursor++];
                $extraCells--;
            }

            $aligned[$i] = $value;
        }

        return $aligned;
    }

    private function fitsType(?string $value, FileHeaderType $headerType): bool
    {
        return match ($headerType) {
            FileHeaderType::NUMBER => blank($value) || $this->valueParser->number($value) !== null,
            FileHeaderType::DATE => blank($value) || $this->valueParser->date($value) !== null,
            default => true,
        };
    }
}
