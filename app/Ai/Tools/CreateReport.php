<?php

namespace App\Ai\Tools;

use App\Services\Chat\AnalysisSession;
use App\Services\Chat\FigureVerifier;
use App\Services\Dataset\DatasetQueryException;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class CreateReport implements Tool
{
    public function __construct(
        private readonly AnalysisSession $session,
        private readonly FigureVerifier $verifier,
    ) {}

    public function name(): string
    {
        return 'create_report';
    }

    public function description(): Stringable|string
    {
        return 'Add a written Markdown report (summary, findings, recommendations) to the user\'s canvas. '
            .'Every figure in the body must come from a query_dataset result in this conversation; the report is '
            .'rejected if it quotes numbers that cannot be traced to the data.';
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'title' => $schema->string()->required(),
            'body' => $schema->string()->description('Markdown. Headings, bullet lists and short paragraphs.')->required(),
            'result_ids' => $schema->array()->items($schema->string())->description('The query results the report is based on.'),
        ];
    }

    public function handle(Request $request): Stringable|string
    {
        $args = $request->all();

        $body = trim((string) ($args['body'] ?? ''));
        $unverified = $this->verifier->unverified($body, $this->session->knownNumbers());

        if ($unverified !== []) {
            return json_encode([
                'error' => 'Report rejected: these figures do not match any query result: '.implode(', ', $unverified)
                    .'. Run query_dataset to compute them, or remove them, then call create_report again.',
            ]) ?: 'Report rejected.';
        }

        try {
            $artifact = $this->session->addReport(
                title: trim((string) ($args['title'] ?? '')),
                body: $body,
                resultIds: array_values(array_map('strval', (array) ($args['result_ids'] ?? []))),
            );
        } catch (DatasetQueryException $exception) {
            return json_encode(['error' => $exception->getMessage()]) ?: 'Report failed.';
        }

        return json_encode(['status' => 'Report added to the canvas.', 'artifact_id' => $artifact['id']]) ?: 'Report added.';
    }
}
