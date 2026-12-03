<?php

namespace App\Ai\Tools;

use App\Services\Chat\AnalysisSession;
use App\Services\Dataset\DatasetQueryException;
use App\Services\Dataset\DatasetQueryService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class QueryDataset implements Tool
{
    /** Rows echoed back to the model; the full result stays available for artifacts. */
    private const int MAX_ROWS_FOR_MODEL = 200;

    public function __construct(private readonly AnalysisSession $session) {}

    public function name(): string
    {
        return 'query_dataset';
    }

    public function description(): Stringable|string
    {
        return <<<'TEXT'
        Run a query against the user's uploaded file and get exact results computed from every row.
        This is the ONLY source of facts and figures about the data.

        Two modes:
        - Aggregate: set group_by and/or metrics (count, count_distinct, sum, avg, min, max, median).
          Example "revenue by region": group_by=[{column:"Region"}], metrics=[{function:"sum", column:"Revenue"}].
          Group date columns by period with bucket (day, week, month, quarter, year, weekday).
        - Rows: omit group_by and metrics to list matching records (optionally choose columns with select).

        Filters are ANDed. Output column names are the group-by column names (with " (bucket)" appended when
        bucketed) followed by metric aliases (default "<function>_<column>", or "count"). Use those names in sort.
        Returns a result_id; pass it to create_chart / create_table to show the result on the canvas.
        TEXT;
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'select' => $schema->array()->items($schema->string())
                ->description('Rows mode only: columns to return (default: all).'),
            'filters' => $schema->array()->items($schema->object([
                'column' => $schema->string()->required(),
                'operator' => $schema->string()->enum(DatasetQueryService::OPERATORS)->required(),
                'value' => $schema->string()->description('Comparison value. For "in"/"not_in", a comma-separated list. Omit for is_empty/not_empty.'),
            ])),
            'group_by' => $schema->array()->items($schema->object([
                'column' => $schema->string()->required(),
                'bucket' => $schema->string()->enum(DatasetQueryService::BUCKETS)->description('Date columns only.'),
            ])),
            'metrics' => $schema->array()->items($schema->object([
                'function' => $schema->string()->enum(DatasetQueryService::FUNCTIONS)->required(),
                'column' => $schema->string()->description('Required for everything except count.'),
                'alias' => $schema->string()->description('Optional output column name.'),
            ])),
            'sort' => $schema->array()->items($schema->object([
                'column' => $schema->string()->description('An output column name.')->required(),
                'direction' => $schema->string()->enum(['asc', 'desc']),
            ])),
            'limit' => $schema->integer()->min(1)->max(DatasetQueryService::MAX_LIMIT)
                ->description('Maximum result rows (default '.DatasetQueryService::DEFAULT_LIMIT.').'),
        ];
    }

    public function handle(Request $request): Stringable|string
    {
        $spec = $request->all();

        foreach ($spec['filters'] ?? [] as $i => $filter) {
            if (in_array($filter['operator'] ?? null, ['in', 'not_in'], true) && is_string($filter['value'] ?? null)) {
                $spec['filters'][$i]['value'] = array_map('trim', explode(',', $filter['value']));
            }
        }

        try {
            $payload = $this->session->query($spec)->toToolPayload();
        } catch (DatasetQueryException $exception) {
            return json_encode(['error' => $exception->getMessage()]) ?: 'Query failed.';
        }

        if (count($payload['rows']) > self::MAX_ROWS_FOR_MODEL) {
            $payload['rows'] = array_slice($payload['rows'], 0, self::MAX_ROWS_FOR_MODEL);
            $payload['note'] = 'Only the first '.self::MAX_ROWS_FOR_MODEL.' rows are shown to you; artifacts built from this result_id include all '.$payload['result_row_count'].'.';
        }

        return json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION) ?: 'Query returned unencodable data.';
    }
}
