<?php

namespace App\Ai\Tools;

use App\Services\Chat\AnalysisSession;
use App\Services\Dataset\DatasetQueryException;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class CreateChart implements Tool
{
    public function __construct(private readonly AnalysisSession $session) {}

    public function name(): string
    {
        return 'create_chart';
    }

    public function description(): Stringable|string
    {
        return <<<'TEXT'
        Show a bar or line chart on the user's canvas, built from a query_dataset result.
        You choose which result columns to plot; the values themselves are taken from the result, so you never
        type data points. Use "line" for trends over time (sort the query by the date column ascending), "bar"
        for comparing categories (sort by the value descending).
        To split one value into several lines/bar groups (e.g. revenue per month for each region), group the query
        by both columns and set series_column to the splitting column with exactly one value column.
        TEXT;
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'result_id' => $schema->string()->description('The result_id returned by query_dataset.')->required(),
            'kind' => $schema->string()->enum(['bar', 'line'])->required(),
            'title' => $schema->string()->description('Short, specific chart title.')->required(),
            'label_column' => $schema->string()->description('Result column for the x-axis labels.')->required(),
            'value_columns' => $schema->array()->items($schema->string())->description('Result column(s) with the numbers to plot.')->required(),
            'series_column' => $schema->string()->description('Optional result column whose values become separate series.'),
            'x_label' => $schema->string(),
            'y_label' => $schema->string(),
            'description' => $schema->string()->description('One sentence on what the chart shows. Provenance is added automatically.'),
        ];
    }

    public function handle(Request $request): Stringable|string
    {
        $args = $request->all();

        try {
            $artifact = $this->session->addChart(
                resultId: trim((string) ($args['result_id'] ?? '')),
                kind: trim((string) ($args['kind'] ?? '')),
                title: trim((string) ($args['title'] ?? '')),
                labelColumn: trim((string) ($args['label_column'] ?? '')),
                valueColumns: array_values(array_map('strval', (array) ($args['value_columns'] ?? []))),
                seriesColumn: ($args['series_column'] ?? null),
                xLabel: ($args['x_label'] ?? null),
                yLabel: ($args['y_label'] ?? null),
                description: ($args['description'] ?? null),
            );
        } catch (DatasetQueryException $exception) {
            return json_encode(['error' => $exception->getMessage()]) ?: 'Chart failed.';
        }

        return json_encode([
            'status' => 'Chart added to the canvas.',
            'artifact_id' => $artifact['id'],
            'points' => count($artifact['data']['labels']),
            'series' => array_column($artifact['data']['series'], 'name'),
        ]) ?: 'Chart added.';
    }
}
