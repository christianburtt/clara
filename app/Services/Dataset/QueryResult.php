<?php

namespace App\Services\Dataset;

/**
 * The output of a query executed against an uploaded file. Every artifact
 * Clara T. produces is built from one of these, never from model-written values.
 */
final readonly class QueryResult
{
    /**
     * @param  list<string>  $columns
     * @param  list<list<string|int|float|null>>  $rows
     * @param  array<string, mixed>  $spec
     */
    public function __construct(
        public string $id,
        public array $columns,
        public array $rows,
        public int $rowsScanned,
        public int $rowsMatched,
        public int $totalGroups,
        public bool $truncated,
        public array $spec,
        public string $summary,
    ) {}

    public function columnIndex(string $name): ?int
    {
        foreach ($this->columns as $index => $column) {
            if (strcasecmp($column, $name) === 0) {
                return $index;
            }
        }

        return null;
    }

    /**
     * Every numeric value in the result, used to verify figures Clara T. quotes.
     *
     * @return list<int|float>
     */
    public function numbers(): array
    {
        $numbers = [$this->rowsScanned, $this->rowsMatched, $this->totalGroups];

        foreach ($this->rows as $row) {
            foreach ($row as $cell) {
                if (is_int($cell) || is_float($cell)) {
                    $numbers[] = $cell;
                }
            }
        }

        return $numbers;
    }

    /**
     * Compact representation handed back to the model as the tool result.
     *
     * @return array<string, mixed>
     */
    public function toToolPayload(): array
    {
        return [
            'result_id' => $this->id,
            'query' => $this->summary,
            'rows_scanned' => $this->rowsScanned,
            'rows_matched' => $this->rowsMatched,
            'result_row_count' => count($this->rows),
            'total_result_rows_before_limit' => $this->totalGroups,
            'truncated' => $this->truncated,
            'columns' => $this->columns,
            'rows' => $this->rows,
        ];
    }
}
