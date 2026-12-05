<?php

namespace App\Services\Chat;

use App\Models\SavedFile;
use App\Services\Dataset\DatasetQueryException;
use App\Services\Dataset\DatasetQueryService;
use App\Services\Dataset\QueryResult;
use Illuminate\Support\Str;

/**
 * State for one reply from Clara T.: the queries she ran and the artifacts she
 * built from them.
 *
 * Artifacts can only be built from a QueryResult held here, so every number
 * on the canvas comes from the uploaded file rather than from the model.
 *
 * @phpstan-import-type ChatArtifact from ClaraChatService
 * @phpstan-import-type ChartArtifact from ClaraChatService
 * @phpstan-import-type TableArtifact from ClaraChatService
 * @phpstan-import-type MarkdownArtifact from ClaraChatService
 */
class AnalysisSession
{
    public const int MAX_CHART_POINTS = 200;

    public const int MAX_CHART_SERIES = 12;

    /** @var array<string, QueryResult> */
    private array $results = [];

    /** @var list<ChatArtifact> */
    private array $artifacts = [];

    /** @var list<int|float> */
    private array $knownNumbers = [];

    private int $queryCount = 0;

    public function __construct(
        public readonly SavedFile $savedFile,
        private readonly DatasetQueryService $queries,
    ) {}

    /**
     * Run a query and remember its result for later artifacts.
     *
     * @param  array<string, mixed>  $spec
     */
    public function query(array $spec): QueryResult
    {
        $id = 'q'.(++$this->queryCount);
        $result = $this->queries->run($this->savedFile, $spec, $id);

        $this->results[$id] = $result;
        $this->rememberNumbers($result->numbers());

        return $result;
    }

    public function result(string $id): QueryResult
    {
        return $this->results[trim($id)] ?? throw new DatasetQueryException(
            "Unknown result_id \"{$id}\". Run query_dataset first and use the result_id it returns".
            ($this->results === [] ? '.' : ' (available: '.implode(', ', array_keys($this->results)).').')
        );
    }

    /**
     * Build a chart from a query result.
     *
     * With a series_column the result is pivoted: one series per distinct
     * value of that column, e.g. revenue by month, split by region.
     *
     * @param  list<string>  $valueColumns
     * @return ChartArtifact
     */
    public function addChart(
        string $resultId,
        string $kind,
        string $title,
        string $labelColumn,
        array $valueColumns,
        ?string $seriesColumn = null,
        ?string $xLabel = null,
        ?string $yLabel = null,
        ?string $description = null,
    ): array {
        $result = $this->result($resultId);

        if (! in_array($kind, ['bar', 'line'], true)) {
            throw new DatasetQueryException('Chart kind must be "bar" or "line".');
        }

        $labelIndex = $this->requireColumn($result, $labelColumn);
        $valueIndexes = array_map(fn (string $c) => $this->requireColumn($result, $c), $valueColumns);

        if ($valueIndexes === []) {
            throw new DatasetQueryException('Provide at least one value column for the chart.');
        }

        if (filled($seriesColumn)) {
            if (count($valueIndexes) !== 1) {
                throw new DatasetQueryException('When series_column is set, give exactly one value column.');
            }

            [$labels, $series] = $this->pivot($result, $labelIndex, $this->requireColumn($result, $seriesColumn), $valueIndexes[0]);
        } else {
            $labels = array_map(fn (array $row) => $this->label($row[$labelIndex]), $result->rows);
            $series = array_map(fn (int $index) => [
                'name' => $result->columns[$index],
                'values' => array_map(fn (array $row) => $this->numeric($row[$index], $result->columns[$index]), $result->rows),
            ], $valueIndexes);
        }

        if (count($labels) > self::MAX_CHART_POINTS) {
            throw new DatasetQueryException('That chart would have '.count($labels).' points; the maximum is '.self::MAX_CHART_POINTS.'. Re-run the query with a lower limit or a coarser grouping (e.g. a month bucket instead of day).');
        }

        return $this->push([
            'id' => (string) Str::uuid(),
            'type' => 'chart',
            'title' => $title,
            'description' => $this->describe($description, $result),
            'source' => $this->source($result),
            'data' => [
                'kind' => $kind,
                'x_label' => $xLabel ?: $result->columns[$labelIndex],
                'y_label' => $yLabel,
                'labels' => $labels,
                'series' => $series,
            ],
        ]);
    }

    /**
     * Build a table from a query result.
     *
     * @param  list<string>|null  $columns
     * @return TableArtifact
     */
    public function addTable(string $resultId, string $title, ?array $columns = null, ?string $description = null): array
    {
        $result = $this->result($resultId);
        $indexes = $columns ? array_map(fn (string $c) => $this->requireColumn($result, $c), $columns) : array_keys($result->columns);

        return $this->push([
            'id' => (string) Str::uuid(),
            'type' => 'table',
            'title' => $title,
            'description' => $this->describe($description, $result),
            'source' => $this->source($result),
            'data' => [
                'columns' => array_map(fn (int $i) => $result->columns[$i], $indexes),
                'rows' => array_map(fn (array $row) => array_map(fn (int $i) => $row[$i] ?? null, $indexes), $result->rows),
            ],
        ]);
    }

    /**
     * Build a written report. Its figures are checked against query results
     * by the caller before it is accepted.
     *
     * @param  list<string>  $resultIds
     * @return MarkdownArtifact
     */
    public function addReport(string $title, string $body, array $resultIds = []): array
    {
        $results = array_map(fn (string $id) => $this->result($id), $resultIds);

        return $this->push([
            'id' => (string) Str::uuid(),
            'type' => 'markdown',
            'title' => $title,
            'description' => 'Written from '.$this->savedFile->original_name.'.',
            'source' => [
                'file' => $this->savedFile->original_name,
                'queries' => array_map(fn (QueryResult $r) => $r->summary, $results),
            ],
            'data' => ['body' => $body],
        ]);
    }

    /**
     * @return list<ChatArtifact>
     */
    public function artifacts(): array
    {
        return $this->artifacts;
    }

    /**
     * Every figure Clara T. is allowed to quote: values from queries run this
     * turn, the dataset profile, and artifacts from earlier in the chat.
     *
     * @return list<int|float>
     */
    public function knownNumbers(): array
    {
        return $this->knownNumbers;
    }

    /**
     * @param  iterable<mixed>  $numbers
     */
    public function rememberNumbers(iterable $numbers): void
    {
        foreach ($numbers as $number) {
            if (is_int($number) || is_float($number)) {
                $this->knownNumbers[] = $number;
            }
        }
    }

    /**
     * @template TArtifact of ChatArtifact
     *
     * @param  TArtifact  $artifact
     * @return TArtifact
     */
    private function push(array $artifact): array
    {
        $this->artifacts[] = $artifact;

        return $artifact;
    }

    private function requireColumn(QueryResult $result, string $name): int
    {
        return $result->columnIndex($name) ?? throw new DatasetQueryException(
            "Result {$result->id} has no column \"{$name}\". Its columns are: ".implode(', ', array_map(fn ($c) => "\"{$c}\"", $result->columns)).'.'
        );
    }

    private function label(mixed $value): string
    {
        return $value === null ? '(blank)' : (string) $value;
    }

    private function numeric(mixed $value, string $column): int|float|null
    {
        if ($value === null || is_int($value) || is_float($value)) {
            return $value;
        }

        if (is_numeric($value)) {
            return $value + 0;
        }

        throw new DatasetQueryException("Column \"{$column}\" holds non-numeric values (e.g. \"{$value}\") and cannot be plotted. Plot an aggregate such as count or sum instead.");
    }

    /**
     * @return array{0: list<string>, 1: list<array{name: string, values: list<int|float|null>}>}
     */
    private function pivot(QueryResult $result, int $labelIndex, int $seriesIndex, int $valueIndex): array
    {
        $labels = [];
        $seriesNames = [];
        $cells = [];

        foreach ($result->rows as $row) {
            $label = $this->label($row[$labelIndex]);
            $series = $this->label($row[$seriesIndex]);
            $labels[$label] = true;
            $seriesNames[$series] = true;
            $cells[$series][$label] = $this->numeric($row[$valueIndex], $result->columns[$valueIndex]);
        }

        if (count($seriesNames) > self::MAX_CHART_SERIES) {
            throw new DatasetQueryException('That would create '.count($seriesNames).' series; the maximum is '.self::MAX_CHART_SERIES.'. Filter the query to the top series first.');
        }

        $labels = array_keys($labels);

        return [
            array_map('strval', $labels),
            array_map(fn ($name) => [
                'name' => (string) $name,
                'values' => array_map(fn ($label) => $cells[$name][$label] ?? null, $labels),
            ], array_keys($seriesNames)),
        ];
    }

    private function describe(?string $description, QueryResult $result): string
    {
        $provenance = 'Source: '.$this->savedFile->original_name.' — '.$result->summary.' ('.number_format($result->rowsMatched).' of '.number_format($result->rowsScanned).' rows)';

        if ($result->truncated) {
            $provenance .= ', showing '.count($result->rows).' of '.number_format($result->totalGroups).' results';
        }

        return trim(($description ? rtrim($description, '. ').'. ' : '').$provenance.'.');
    }

    /**
     * @return array{file: string, query: string, rows_scanned: int, rows_matched: int, truncated: bool}
     */
    private function source(QueryResult $result): array
    {
        return [
            'file' => $this->savedFile->original_name,
            'query' => $result->summary,
            'rows_scanned' => $result->rowsScanned,
            'rows_matched' => $result->rowsMatched,
            'truncated' => $result->truncated,
        ];
    }
}
