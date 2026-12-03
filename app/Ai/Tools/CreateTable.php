<?php

namespace App\Ai\Tools;

use App\Services\Chat\AnalysisSession;
use App\Services\Dataset\DatasetQueryException;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class CreateTable implements Tool
{
    public function __construct(private readonly AnalysisSession $session) {}

    public function name(): string
    {
        return 'create_table';
    }

    public function description(): Stringable|string
    {
        return 'Show a query_dataset result as a table on the user\'s canvas. Rows come straight from the result; '
            .'optionally pick and order which result columns to include.';
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'result_id' => $schema->string()->description('The result_id returned by query_dataset.')->required(),
            'title' => $schema->string()->required(),
            'columns' => $schema->array()->items($schema->string())->description('Optional subset of result columns, in display order.'),
            'description' => $schema->string()->description('One sentence on what the table shows. Provenance is added automatically.'),
        ];
    }

    public function handle(Request $request): Stringable|string
    {
        $args = $request->all();

        try {
            $artifact = $this->session->addTable(
                resultId: trim((string) ($args['result_id'] ?? '')),
                title: trim((string) ($args['title'] ?? '')),
                columns: empty($args['columns']) ? null : array_values(array_map('strval', (array) $args['columns'])),
                description: ($args['description'] ?? null),
            );
        } catch (DatasetQueryException $exception) {
            return json_encode(['error' => $exception->getMessage()]) ?: 'Table failed.';
        }

        return json_encode([
            'status' => 'Table added to the canvas.',
            'artifact_id' => $artifact['id'],
            'rows' => count($artifact['data']['rows']),
        ]) ?: 'Table added.';
    }
}
