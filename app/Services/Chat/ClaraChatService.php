<?php

namespace App\Services\Chat;

use App\Models\SavedFile;
use Illuminate\Support\Str;

/**
 * Produces Clara's side of the conversation.
 *
 * Every message returned here follows the shape the frontend expects
 * (see resources/js/types/chat.ts). Artifacts attached to a message are
 * rendered inline as cards and opened on the chat canvas.
 *
 * @phpstan-type ChartArtifact array{id: string, type: 'chart', title: string, description?: string|null, data: array{kind: 'bar'|'line', x_label?: string|null, y_label?: string|null, labels: list<string>, series: list<array{name: string, values: list<int|float|null>}>}}
 * @phpstan-type TableArtifact array{id: string, type: 'table', title: string, description?: string|null, data: array{columns: list<string>, rows: list<list<string|int|float|null>>}}
 * @phpstan-type MarkdownArtifact array{id: string, type: 'markdown', title: string, description?: string|null, data: array{body: string}}
 * @phpstan-type ChatMessage array{id: string, role: 'user'|'assistant', content: string, created_at: string, artifacts: list<ChartArtifact|TableArtifact|MarkdownArtifact>}
 */
class ClaraChatService
{
    /**
     * The opening message Clara sends once a dataset is ready.
     *
     * @return ChatMessage
     */
    public function greeting(SavedFile $savedFile): array
    {
        return $this->assistantMessage('Ok, I have your data. Now where do we start?');
    }

    /**
     * Generate Clara's reply to a user message.
     *
     * TODO: Replace this stub with the real agent pipeline (LLM call, tool use
     * against the normalized file data, persisted conversation history).
     * Until then it echoes a placeholder and, when the message mentions
     * "chart" or "table", returns a demo artifact so the canvas can be exercised.
     *
     * @return ChatMessage
     */
    public function reply(SavedFile $savedFile, string $content): array
    {
        $artifacts = [];
        $normalizedContent = Str::lower($content);

        if (Str::contains($normalizedContent, 'chart')) {
            $artifacts[] = $this->demoChartArtifact();
        }

        if (Str::contains($normalizedContent, 'table')) {
            $artifacts[] = $this->demoTableArtifact($savedFile);
        }

        $reply = $artifacts === []
            ? "I heard you: \"{$content}\". My analysis engine isn't wired up yet, but this is where my answer will appear. (Try asking for a chart or a table to preview the canvas.)"
            : 'Here\'s a preview artifact. Open it on the canvas to take a closer look. This is placeholder data until my analysis engine is connected.';

        return $this->assistantMessage($reply, $artifacts);
    }

    /**
     * Build an assistant message payload.
     *
     * @param  list<ChartArtifact|TableArtifact|MarkdownArtifact>  $artifacts
     * @return ChatMessage
     */
    private function assistantMessage(string $content, array $artifacts = []): array
    {
        return [
            'id' => (string) Str::uuid(),
            'role' => 'assistant',
            'content' => $content,
            'created_at' => now()->toIso8601String(),
            'artifacts' => $artifacts,
        ];
    }

    /**
     * @return ChartArtifact
     */
    private function demoChartArtifact(): array
    {
        return [
            'id' => (string) Str::uuid(),
            'type' => 'chart',
            'title' => 'Monthly revenue (demo)',
            'description' => 'Placeholder data until the agent builds real charts.',
            'data' => [
                'kind' => 'line',
                'x_label' => 'Month',
                'y_label' => 'Revenue',
                'labels' => ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun'],
                'series' => [
                    ['name' => '2025', 'values' => [42, 48, 45, 61, 58, 72]],
                    ['name' => '2026', 'values' => [51, 55, 63, 70, 79, 88]],
                ],
            ],
        ];
    }

    /**
     * @return TableArtifact
     */
    private function demoTableArtifact(SavedFile $savedFile): array
    {
        $headers = $savedFile->headers()->get(['header_name', 'header_type', 'position']);

        return [
            'id' => (string) Str::uuid(),
            'type' => 'table',
            'title' => 'Detected columns',
            'description' => "Columns parsed from {$savedFile->original_name}.",
            'data' => [
                'columns' => ['#', 'Column', 'Type'],
                'rows' => $headers->map(fn ($header): array => [
                    $header->position,
                    $header->header_name,
                    $header->header_type?->value,
                ])->values()->all(),
            ],
        ];
    }
}
