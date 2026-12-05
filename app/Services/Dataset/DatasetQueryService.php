<?php

namespace App\Services\Dataset;

use App\Enums\FileHeaderType;
use App\Models\FileDataRow;
use App\Models\SavedFile;
use Carbon\CarbonImmutable;
use Generator;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Executes structured queries against an uploaded file's normalized cells.
 *
 * Files are stored cell-by-cell (file_data_rows), so queries stream records
 * back in row order and aggregate in PHP. Memory stays proportional to the
 * number of groups rather than the number of rows.
 *
 * @phpstan-type Filter array{column: string, operator: string, value?: mixed}
 * @phpstan-type GroupBy array{column: string, bucket?: string|null}
 * @phpstan-type Metric array{function: string, column?: string|null, alias?: string|null}
 * @phpstan-type Sort array{column: string, direction?: string|null}
 * @phpstan-type QuerySpec array{select?: list<string>|null, filters?: list<Filter>|null, group_by?: list<GroupBy>|null, metrics?: list<Metric>|null, sort?: list<Sort>|null, limit?: int|null}
 */
class DatasetQueryService
{
    public const int DEFAULT_LIMIT = 100;

    public const int MAX_LIMIT = 1000;

    public const array OPERATORS = ['=', '!=', '>', '>=', '<', '<=', 'contains', 'not_contains', 'in', 'not_in', 'is_empty', 'not_empty'];

    public const array FUNCTIONS = ['count', 'count_distinct', 'sum', 'avg', 'min', 'max', 'median'];

    public const array BUCKETS = ['day', 'week', 'month', 'quarter', 'year', 'weekday'];

    private const int CHUNK_ROWS = 2000;

    private const string BLANK = '(blank)';

    public function __construct(private readonly ValueParser $parser) {}

    /**
     * The file's columns, with duplicate or empty header names made unique.
     *
     * @return list<DatasetColumn>
     */
    public function columns(SavedFile $savedFile): array
    {
        $columns = [];
        $seen = [];

        foreach ($savedFile->headers()->get() as $header) {
            $name = trim($header->header_name) !== '' ? trim($header->header_name) : 'column_'.($header->position + 1);
            $key = Str::lower($name);

            if (isset($seen[$key])) {
                $seen[$key]++;
                $name .= ' ('.$seen[$key].')';
            } else {
                $seen[$key] = 1;
            }

            $columns[] = new DatasetColumn($name, $header->header_type ?? FileHeaderType::OTHER, $header->id, $header->position);
        }

        return $columns;
    }

    /**
     * Number of records in the file.
     */
    public function rowCount(SavedFile $savedFile): int
    {
        return (int) $savedFile->cells()->max('row_number');
    }

    /**
     * Whether the file's cells carry row numbers (files ingested before row
     * tracking was added cannot be reassembled into records).
     */
    public function isQueryable(SavedFile $savedFile): bool
    {
        return ! $savedFile->cells()->whereNull('row_number')->exists();
    }

    /**
     * Stream every record as [headerId => raw value].
     *
     * @return Generator<int, array<int, string|null>>
     */
    public function records(SavedFile $savedFile): Generator
    {
        if (! $this->isQueryable($savedFile)) {
            throw new DatasetQueryException('This file was uploaded before Clara T. tracked row numbers, so its rows cannot be reassembled. Ask the user to re-upload the file.');
        }

        $maxRow = $this->rowCount($savedFile);

        for ($start = 1; $start <= $maxRow; $start += self::CHUNK_ROWS) {
            $cells = FileDataRow::query()
                ->where('saved_file_id', $savedFile->id)
                ->whereBetween('row_number', [$start, $start + self::CHUNK_ROWS - 1])
                ->orderBy('row_number')
                ->get(['row_number', 'file_header_id', 'value']);

            $current = null;
            $record = [];

            foreach ($cells as $cell) {
                if ($current !== null && $cell->row_number !== $current) {
                    yield $current => $record;
                    $record = [];
                }

                $current = $cell->row_number;
                $record[$cell->file_header_id] = $cell->value;
            }

            if ($current !== null) {
                yield $current => $record;
            }
        }
    }

    /**
     * A one-pass statistical profile of every column, cached per file.
     *
     * @return array{file: string, row_count: int, columns: list<array<string, mixed>>}
     */
    public function profile(SavedFile $savedFile): array
    {
        return Cache::rememberForever("clara:dataset-profile:v1:{$savedFile->id}:{$savedFile->stored_name}", function () use ($savedFile): array {
            $columns = $this->columns($savedFile);

            /** @var array<int, array{filled: int, distinct: array<array-key, int>, numeric: int, min: int|float|null, max: int|float|null, sum: int|float, dmin: CarbonImmutable|null, dmax: CarbonImmutable|null}> $stats */
            $stats = [];

            foreach ($columns as $column) {
                $stats[$column->headerId] = ['filled' => 0, 'distinct' => [], 'numeric' => 0, 'min' => null, 'max' => null, 'sum' => 0, 'dmin' => null, 'dmax' => null];
            }

            $rows = 0;

            foreach ($this->records($savedFile) as $record) {
                $rows++;

                foreach ($columns as $column) {
                    $raw = $record[$column->headerId] ?? null;
                    if ($raw === null || trim($raw) === '') {
                        continue;
                    }

                    $s = &$stats[$column->headerId];
                    $s['filled']++;
                    $value = trim($raw);

                    if (count($s['distinct']) < 1000 || isset($s['distinct'][$value])) {
                        $s['distinct'][$value] = ($s['distinct'][$value] ?? 0) + 1;
                    }

                    if ($column->type === FileHeaderType::NUMBER && ($n = $this->parser->number($value)) !== null) {
                        $s['numeric']++;
                        $s['sum'] += $n;
                        $s['min'] = $s['min'] === null ? $n : min($s['min'], $n);
                        $s['max'] = $s['max'] === null ? $n : max($s['max'], $n);
                    }

                    if ($column->type === FileHeaderType::DATE && ($d = $this->parser->date($value)) !== null) {
                        $s['dmin'] = $s['dmin'] === null || $d->lt($s['dmin']) ? $d : $s['dmin'];
                        $s['dmax'] = $s['dmax'] === null || $d->gt($s['dmax']) ? $d : $s['dmax'];
                    }

                    unset($s);
                }
            }

            return [
                'file' => $savedFile->original_name,
                'row_count' => $rows,
                'columns' => array_map(function (DatasetColumn $column) use ($stats): array {
                    $s = $stats[$column->headerId];
                    arsort($s['distinct']);
                    $distinct = count($s['distinct']);

                    $profile = [
                        'name' => $column->name,
                        'type' => $column->type->value,
                        'non_empty' => $s['filled'],
                        'distinct_values' => $distinct >= 1000 ? '1000+' : $distinct,
                        'sample_values' => array_slice(array_map('strval', array_keys($s['distinct'])), 0, 5),
                    ];

                    if ($column->type === FileHeaderType::NUMBER && $s['numeric'] > 0) {
                        $profile += [
                            'min' => $s['min'],
                            'max' => $s['max'],
                            'sum' => round($s['sum'], 6),
                            'mean' => round($s['sum'] / $s['numeric'], 6),
                        ];
                    }

                    if ($column->type === FileHeaderType::DATE && $s['dmin'] !== null) {
                        $profile += [
                            'earliest' => $s['dmin']->toDateString(),
                            'latest' => $s['dmax']->toDateString(),
                        ];
                    }

                    if ($column->type === FileHeaderType::STRING && $distinct <= 50) {
                        $profile['top_values'] = array_slice($s['distinct'], 0, 10, true);
                    }

                    return $profile;
                }, $columns),
            ];
        });
    }

    /**
     * Run a query spec against the file.
     *
     * @param  QuerySpec  $spec
     */
    public function run(SavedFile $savedFile, array $spec, string $resultId): QueryResult
    {
        $columns = $this->columns($savedFile);
        $filters = $this->normalizeFilters($spec['filters'] ?? [], $columns);
        $groupBy = $this->normalizeGroupBy($spec['group_by'] ?? [], $columns);
        $metrics = $this->normalizeMetrics($spec['metrics'] ?? [], $columns);
        $limit = max(1, min(self::MAX_LIMIT, (int) ($spec['limit'] ?? self::DEFAULT_LIMIT)));

        if ($groupBy !== [] && $metrics === []) {
            $metrics = [['function' => 'count', 'column' => null, 'alias' => 'count']];
        }

        $aggregate = $groupBy !== [] || $metrics !== [];

        return $aggregate
            ? $this->runAggregate($savedFile, $spec, $resultId, $filters, $groupBy, $metrics, $limit)
            : $this->runSelect($savedFile, $spec, $resultId, $columns, $filters, $limit);
    }

    /**
     * @param  array<string, mixed>  $spec
     * @param  list<array{column: DatasetColumn, operator: string, value: mixed}>  $filters
     * @param  list<array{column: DatasetColumn, bucket: string|null, alias: string}>  $groupBy
     * @param  list<array{function: string, column: DatasetColumn|null, alias: string}>  $metrics
     */
    private function runAggregate(SavedFile $savedFile, array $spec, string $resultId, array $filters, array $groupBy, array $metrics, int $limit): QueryResult
    {
        $groups = [];
        $scanned = 0;
        $matched = 0;

        foreach ($this->records($savedFile) as $record) {
            $scanned++;

            if (! $this->passes($record, $filters)) {
                continue;
            }

            $matched++;
            $keyParts = [];

            foreach ($groupBy as $group) {
                $keyParts[] = $this->groupValue($record[$group['column']->headerId] ?? null, $group);
            }

            $key = implode("\x1F", $keyParts);
            $groups[$key] ??= ['keys' => $keyParts, 'acc' => array_fill(0, count($metrics), null)];

            foreach ($metrics as $i => $metric) {
                $groups[$key]['acc'][$i] = $this->accumulate($groups[$key]['acc'][$i], $metric, $metric['column'] ? ($record[$metric['column']->headerId] ?? null) : null);
            }
        }

        // An ungrouped aggregate over zero matches still yields one row.
        if ($groupBy === [] && $groups === []) {
            $groups[''] = ['keys' => [], 'acc' => array_fill(0, count($metrics), null)];
        }

        $outputColumns = [...array_column($groupBy, 'alias'), ...array_column($metrics, 'alias')];

        /** @var list<list<string|int|float|null>> $rows */
        $rows = array_values(array_map(function (array $group) use ($metrics): array {
            $row = $group['keys'];
            foreach ($metrics as $i => $metric) {
                $row[] = $this->finalize($group['acc'][$i], $metric['function']);
            }

            return $row;
        }, $groups));

        $sort = $this->normalizeSort($spec['sort'] ?? [], $outputColumns);
        if ($sort === []) {
            $sort = collect($groupBy)->contains(fn ($g) => $g['bucket'] !== null || $g['column']->type === FileHeaderType::DATE)
                ? [[0, 'asc']]
                : ($groupBy !== [] ? [[count($groupBy), 'desc']] : []);
        }

        $rows = $this->sortRows($rows, $sort);
        $total = count($rows);

        return new QueryResult(
            id: $resultId,
            columns: $outputColumns,
            rows: array_slice($rows, 0, $limit),
            rowsScanned: $scanned,
            rowsMatched: $matched,
            totalGroups: $total,
            truncated: $total > $limit,
            spec: $spec,
            summary: $this->describeAggregate($filters, $groupBy, $metrics, $sort, $outputColumns, $limit),
        );
    }

    /**
     * @param  array<string, mixed>  $spec
     * @param  list<DatasetColumn>  $columns
     * @param  list<array{column: DatasetColumn, operator: string, value: mixed}>  $filters
     */
    private function runSelect(SavedFile $savedFile, array $spec, string $resultId, array $columns, array $filters, int $limit): QueryResult
    {
        $selected = array_map(fn (string $name) => $this->resolveColumn($name, $columns), $spec['select'] ?? []) ?: $columns;
        $outputColumns = array_values(array_map(fn (DatasetColumn $c) => $c->name, $selected));
        $sort = $this->normalizeSort($spec['sort'] ?? [], $outputColumns);

        /** @var list<list<string|int|float|null>> $rows */
        $rows = [];
        $scanned = 0;
        $matched = 0;

        foreach ($this->records($savedFile) as $record) {
            $scanned++;

            if (! $this->passes($record, $filters)) {
                continue;
            }

            $matched++;

            if ($sort === [] && count($rows) >= $limit) {
                continue; // keep counting matches
            }

            $rows[] = array_values(array_map(fn (DatasetColumn $c) => $this->outputValue($record[$c->headerId] ?? null, $c), $selected));

            // Bounded top-k: periodically sort and trim instead of holding every row.
            if ($sort !== [] && count($rows) >= $limit * 10) {
                $rows = array_slice($this->sortRows($rows, $sort), 0, $limit);
            }
        }

        $rows = array_slice($this->sortRows($rows, $sort), 0, $limit);

        return new QueryResult(
            id: $resultId,
            columns: $outputColumns,
            rows: $rows,
            rowsScanned: $scanned,
            rowsMatched: $matched,
            totalGroups: $matched,
            truncated: $matched > $limit,
            spec: $spec,
            summary: 'rows ('.implode(', ', $outputColumns).')'.$this->describeFilters($filters).$this->describeSort($sort, $outputColumns).", limit {$limit}",
        );
    }

    /**
     * @param  array<int, string|null>  $record
     * @param  list<array{column: DatasetColumn, operator: string, value: mixed}>  $filters
     */
    private function passes(array $record, array $filters): bool
    {
        foreach ($filters as $filter) {
            if (! $this->matches($record[$filter['column']->headerId] ?? null, $filter)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  array{column: DatasetColumn, operator: string, value: mixed}  $filter
     */
    private function matches(?string $raw, array $filter): bool
    {
        $raw = $raw === null ? '' : trim($raw);
        $operator = $filter['operator'];
        $target = $filter['value'];

        if ($operator === 'is_empty') {
            return $raw === '';
        }

        if ($operator === 'not_empty') {
            return $raw !== '';
        }

        if (in_array($operator, ['in', 'not_in'], true)) {
            $found = collect((array) $target)->contains(fn ($candidate) => $this->compare($raw, $candidate, $filter['column']) === 0);

            return $operator === 'in' ? $found : ! $found;
        }

        if (in_array($operator, ['contains', 'not_contains'], true)) {
            $found = Str::contains($raw, (string) $target, ignoreCase: true);

            return $operator === 'contains' ? $found : ! $found;
        }

        if ($raw === '') {
            return $operator === '!=';
        }

        $cmp = $this->compare($raw, $target, $filter['column']);
        if ($cmp === null) {
            return $operator === '!=';
        }

        return match ($operator) {
            '=' => $cmp === 0,
            '!=' => $cmp !== 0,
            '>' => $cmp > 0,
            '>=' => $cmp >= 0,
            '<' => $cmp < 0,
            '<=' => $cmp <= 0,
            default => false,
        };
    }

    /**
     * Compare a cell to a filter value using the column's type. Returns null
     * when the two cannot be compared (e.g. an unparseable date).
     */
    private function compare(string $raw, mixed $target, DatasetColumn $column): ?int
    {
        $target = is_scalar($target) ? trim((string) $target) : '';

        if ($column->type === FileHeaderType::DATE) {
            $a = $this->parser->date($raw);
            $b = $this->parser->date($target);

            if ($a !== null && $b !== null) {
                return $a->startOfDay() <=> $b->startOfDay();
            }
        }

        $a = $this->parser->number($raw);
        $b = $this->parser->number($target);

        if ($a !== null && $b !== null) {
            return $a <=> $b;
        }

        if ($column->type === FileHeaderType::NUMBER || $column->type === FileHeaderType::DATE) {
            return strcasecmp($raw, $target) === 0 ? 0 : null;
        }

        return strcasecmp($raw, $target) <=> 0;
    }

    /**
     * @param  array{column: DatasetColumn, bucket: string|null, alias: string}  $group
     */
    private function groupValue(?string $raw, array $group): string
    {
        $raw = $raw === null ? '' : trim($raw);

        if ($raw === '') {
            return self::BLANK;
        }

        if ($group['bucket'] !== null) {
            $date = $this->parser->date($raw);

            return $date ? $this->parser->bucket($date, $group['bucket']) : self::BLANK;
        }

        return $raw;
    }

    /**
     * @param  array{function: string, column: DatasetColumn|null, alias: string}  $metric
     */
    private function accumulate(mixed $acc, array $metric, ?string $raw): mixed
    {
        $function = $metric['function'];

        if ($function === 'count') {
            if ($metric['column'] !== null && ($raw === null || trim($raw) === '')) {
                return $acc ?? 0;
            }

            return ($acc ?? 0) + 1;
        }

        if ($function === 'count_distinct') {
            $acc ??= [];
            if ($raw !== null && trim($raw) !== '') {
                $acc[Str::lower(trim($raw))] = true;
            }

            return $acc;
        }

        $number = $this->parser->number($raw);

        if ($function === 'median') {
            $acc ??= [];
            if ($number !== null) {
                $acc[] = $number;
            }

            return $acc;
        }

        if ($number === null) {
            return $acc;
        }

        return match ($function) {
            'sum' => ($acc ?? 0) + $number,
            'avg' => ['sum' => ($acc['sum'] ?? 0) + $number, 'n' => ($acc['n'] ?? 0) + 1],
            'min' => $acc === null ? $number : min($acc, $number),
            'max' => $acc === null ? $number : max($acc, $number),
            default => $acc,
        };
    }

    private function finalize(mixed $acc, string $function): int|float|null
    {
        $value = match ($function) {
            'count' => $acc ?? 0,
            'count_distinct' => count($acc ?? []),
            'avg' => $acc === null ? null : $acc['sum'] / $acc['n'],
            'median' => $this->median($acc ?? []),
            default => $acc,
        };

        return is_float($value) ? round($value, 6) : $value;
    }

    /**
     * @param  list<int|float>  $values
     */
    private function median(array $values): int|float|null
    {
        if ($values === []) {
            return null;
        }

        sort($values);
        $mid = intdiv(count($values), 2);

        return count($values) % 2 ? $values[$mid] : ($values[$mid - 1] + $values[$mid]) / 2;
    }

    private function outputValue(?string $raw, DatasetColumn $column): string|int|float|null
    {
        if ($raw === null || trim($raw) === '') {
            return null;
        }

        if ($column->type === FileHeaderType::NUMBER) {
            return $this->parser->number($raw) ?? trim($raw);
        }

        return trim($raw);
    }

    /**
     * @param  list<list<string|int|float|null>>  $rows
     * @param  list<array{0: int, 1: string}>  $sort
     * @return list<list<string|int|float|null>>
     */
    private function sortRows(array $rows, array $sort): array
    {
        if ($sort === []) {
            return $rows;
        }

        usort($rows, function (array $a, array $b) use ($sort): int {
            foreach ($sort as [$index, $direction]) {
                // Nulls and blanks sort last whichever direction is asked for.
                $aBlank = ($a[$index] ?? null) === null || $a[$index] === self::BLANK;
                $bBlank = ($b[$index] ?? null) === null || $b[$index] === self::BLANK;
                if ($aBlank !== $bBlank) {
                    return $aBlank <=> $bBlank;
                }

                $cmp = $this->compareCells($a[$index] ?? null, $b[$index] ?? null);
                if ($cmp !== 0) {
                    return $direction === 'desc' ? -$cmp : $cmp;
                }
            }

            return 0;
        });

        return $rows;
    }

    private function compareCells(mixed $a, mixed $b): int
    {
        if ($a === null || $b === null || $a === self::BLANK || $b === self::BLANK) {
            return 0;
        }

        if (is_numeric($a) && is_numeric($b)) {
            return $a <=> $b;
        }

        return strnatcasecmp((string) $a, (string) $b);
    }

    /**
     * @param  list<DatasetColumn>  $columns
     */
    private function resolveColumn(mixed $name, array $columns): DatasetColumn
    {
        $name = trim((string) $name);

        foreach ($columns as $column) {
            if (strcasecmp($column->name, $name) === 0) {
                return $column;
            }
        }

        $available = implode(', ', array_map(fn (DatasetColumn $c) => '"'.$c->name.'"', $columns));

        throw new DatasetQueryException("Unknown column \"{$name}\". Available columns: {$available}.");
    }

    /**
     * @param  array<array-key, mixed>  $filters
     * @param  list<DatasetColumn>  $columns
     * @return list<array{column: DatasetColumn, operator: string, value: mixed}>
     */
    private function normalizeFilters(array $filters, array $columns): array
    {
        return array_map(function ($filter) use ($columns): array {
            $operator = Str::lower(trim((string) ($filter['operator'] ?? '=')));
            $operator = ['==' => '=', '<>' => '!=', 'eq' => '=', 'neq' => '!='][$operator] ?? $operator;

            if (! in_array($operator, self::OPERATORS, true)) {
                throw new DatasetQueryException("Unsupported filter operator \"{$operator}\". Use one of: ".implode(', ', self::OPERATORS).'.');
            }

            return [
                'column' => $this->resolveColumn($filter['column'] ?? '', $columns),
                'operator' => $operator,
                'value' => $filter['value'] ?? null,
            ];
        }, array_values($filters));
    }

    /**
     * @param  array<array-key, mixed>  $groupBy
     * @param  list<DatasetColumn>  $columns
     * @return list<array{column: DatasetColumn, bucket: string|null, alias: string}>
     */
    private function normalizeGroupBy(array $groupBy, array $columns): array
    {
        return array_map(function ($group) use ($columns): array {
            $group = is_string($group) ? ['column' => $group] : $group;
            $column = $this->resolveColumn($group['column'] ?? '', $columns);
            $bucket = isset($group['bucket']) && $group['bucket'] !== '' ? Str::lower($group['bucket']) : null;

            if ($bucket === null && $column->type === FileHeaderType::DATE) {
                $bucket = 'day';
            }

            if ($bucket !== null && ! in_array($bucket, self::BUCKETS, true)) {
                throw new DatasetQueryException("Unsupported date bucket \"{$bucket}\". Use one of: ".implode(', ', self::BUCKETS).'.');
            }

            return [
                'column' => $column,
                'bucket' => $bucket,
                'alias' => $bucket ? "{$column->name} ({$bucket})" : $column->name,
            ];
        }, array_values($groupBy));
    }

    /**
     * @param  array<array-key, mixed>  $metrics
     * @param  list<DatasetColumn>  $columns
     * @return list<array{function: string, column: DatasetColumn|null, alias: string}>
     */
    private function normalizeMetrics(array $metrics, array $columns): array
    {
        return array_map(function ($metric) use ($columns): array {
            $function = Str::lower(trim((string) ($metric['function'] ?? '')));
            $function = ['average' => 'avg', 'mean' => 'avg', 'total' => 'sum'][$function] ?? $function;

            if (! in_array($function, self::FUNCTIONS, true)) {
                throw new DatasetQueryException("Unsupported metric \"{$function}\". Use one of: ".implode(', ', self::FUNCTIONS).'.');
            }

            $columnName = $metric['column'] ?? null;
            $column = filled($columnName) ? $this->resolveColumn($columnName, $columns) : null;

            if ($column === null && $function !== 'count') {
                throw new DatasetQueryException("The \"{$function}\" metric needs a column.");
            }

            $alias = filled($metric['alias'] ?? null)
                ? trim($metric['alias'])
                : ($column ? "{$function}_{$column->name}" : 'count');

            return ['function' => $function, 'column' => $column, 'alias' => $alias];
        }, array_values($metrics));
    }

    /**
     * @param  array<array-key, mixed>  $sort
     * @param  list<string>  $outputColumns
     * @return list<array{0: int, 1: string}>
     */
    private function normalizeSort(array $sort, array $outputColumns): array
    {
        return array_map(function ($item) use ($outputColumns): array {
            $item = is_string($item) ? ['column' => $item] : $item;
            $name = trim((string) ($item['column'] ?? ''));
            $index = null;

            foreach ($outputColumns as $i => $column) {
                if (strcasecmp($column, $name) === 0) {
                    $index = $i;
                    break;
                }
            }

            if ($index === null) {
                throw new DatasetQueryException("Cannot sort by \"{$name}\": it is not an output column. Output columns are: ".implode(', ', $outputColumns).'.');
            }

            $direction = Str::lower((string) ($item['direction'] ?? 'asc')) === 'desc' ? 'desc' : 'asc';

            return [$index, $direction];
        }, array_values($sort));
    }

    /**
     * @param  list<array{column: DatasetColumn, operator: string, value: mixed}>  $filters
     */
    private function describeFilters(array $filters): string
    {
        if ($filters === []) {
            return '';
        }

        return ' where '.implode(' and ', array_map(function (array $f): string {
            $value = in_array($f['operator'], ['is_empty', 'not_empty'], true) ? '' : ' '.json_encode($f['value']);

            return "{$f['column']->name} {$f['operator']}{$value}";
        }, $filters));
    }

    /**
     * @param  list<array{0: int, 1: string}>  $sort
     * @param  list<string>  $outputColumns
     */
    private function describeSort(array $sort, array $outputColumns): string
    {
        if ($sort === []) {
            return '';
        }

        return ', sorted by '.implode(', ', array_map(fn ($s) => "{$outputColumns[$s[0]]} {$s[1]}", $sort));
    }

    /**
     * @param  list<array{column: DatasetColumn, operator: string, value: mixed}>  $filters
     * @param  list<array{column: DatasetColumn, bucket: string|null, alias: string}>  $groupBy
     * @param  list<array{function: string, column: DatasetColumn|null, alias: string}>  $metrics
     * @param  list<array{0: int, 1: string}>  $sort
     * @param  list<string>  $outputColumns
     */
    private function describeAggregate(array $filters, array $groupBy, array $metrics, array $sort, array $outputColumns, int $limit): string
    {
        $metricText = implode(', ', array_map(fn ($m) => $m['column'] ? "{$m['function']}({$m['column']->name})" : 'count(rows)', $metrics));
        $groupText = $groupBy === [] ? '' : ' by '.implode(', ', array_column($groupBy, 'alias'));

        return $metricText.$groupText.$this->describeFilters($filters).$this->describeSort($sort, $outputColumns).", limit {$limit}";
    }
}
