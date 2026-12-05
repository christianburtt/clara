<?php

namespace App\Services\Chat;

use App\Ai\Agents\ClaraAgent;
use App\Ai\Guardrails\InputGuardrail;
use App\Models\ChatMessage;
use App\Models\FileHeader;
use App\Models\SavedFile;
use App\Services\Dataset\DatasetQueryService;
use Illuminate\Support\Facades\DB;
use Laravel\Ai\Messages\AssistantMessage;
use Laravel\Ai\Messages\Message;
use Laravel\Ai\Messages\UserMessage;

/**
 * Produces Clara T.'s side of the conversation.
 *
 * Every message returned here follows the shape the frontend expects
 * (see resources/js/types/chat.ts). Artifacts attached to a message are
 * rendered inline as cards and opened on the chat canvas.
 *
 * @phpstan-type ArtifactSource array{file: string, query?: string, queries?: list<string>, rows_scanned?: int, rows_matched?: int, truncated?: bool}
 * @phpstan-type ChartArtifact array{id: string, type: 'chart', title: string, description?: string|null, source?: ArtifactSource, data: array{kind: 'bar'|'line', x_label?: string|null, y_label?: string|null, labels: list<string>, series: list<array{name: string, values: list<int|float|null>}>}}
 * @phpstan-type TableArtifact array{id: string, type: 'table', title: string, description?: string|null, source?: ArtifactSource, data: array{columns: list<string>, rows: list<list<string|int|float|null>>}}
 * @phpstan-type MarkdownArtifact array{id: string, type: 'markdown', title: string, description?: string|null, source?: ArtifactSource, data: array{body: string}}
 * @phpstan-type ChatArtifact ChartArtifact|TableArtifact|MarkdownArtifact
 * @phpstan-type ChatMessagePayload array{id: string, client_id?: string|null, role: string, content: string, created_at: string|null, artifacts: list<array<string, mixed>>}
 */
class ClaraChatService
{
    public const string GREETING = 'Ok, I have your data. Now where do we start?';

    public function __construct(
        private readonly DatasetQueryService $queries,
        private readonly FigureVerifier $verifier,
        private readonly InputGuardrail $guardrail,
    ) {}

    /**
     * The conversation so far, opening with Clara T.'s greeting.
     *
     * @return list<ChatMessagePayload>
     */
    public function conversation(SavedFile $savedFile): array
    {
        return [
            $this->greeting($savedFile),
            ...$savedFile->chatMessages()->get()->map(fn (ChatMessage $m) => $m->toChatPayload())->all(),
        ];
    }

    /**
     * The opening message Clara T. sends once a dataset is ready. Not persisted.
     *
     * @return ChatMessagePayload
     */
    public function greeting(SavedFile $savedFile): array
    {
        return [
            'id' => 'greeting-'.$savedFile->id,
            'role' => 'assistant',
            'content' => self::GREETING,
            'created_at' => $savedFile->created_at?->toIso8601String(),
            'artifacts' => [],
        ];
    }

    /**
     * Answer a user message and persist both sides of the exchange.
     *
     * Messages are screened by the input guardrail before Clara T. sees them; a
     * blocked exchange is stored for the user but never sent back to the model.
     * Nothing is stored if the agent fails, so the client can safely retry.
     *
     * @return array{user_message: ChatMessagePayload, assistant_message: ChatMessagePayload}
     */
    public function reply(SavedFile $savedFile, string $content, ?string $clientId = null): array
    {
        $userMeta = null;

        if (! $this->queries->isQueryable($savedFile)) {
            [$answer, $artifacts, $meta] = ["I can't read the rows of **{$savedFile->original_name}** — it was uploaded before I could keep track of which values belong together. Please upload it again and I'll take it from there.", [], []];
        } else {
            $verdict = $this->guardrail->inspect($content, array_values($savedFile->headers->map(fn (FileHeader $header): string => $header->header_name)->all()));

            if ($verdict['allowed']) {
                [$answer, $artifacts, $meta] = $this->analyse($savedFile, $content);
            } else {
                $userMeta = ['blocked' => true];
                [$answer, $artifacts, $meta] = [$verdict['reason'], [], ['blocked' => true, 'guardrail_scores' => $verdict['scores']]];
            }
        }

        [$user, $assistant] = DB::transaction(fn () => [
            $savedFile->chatMessages()->create(['role' => 'user', 'content' => $content, 'meta' => $userMeta]),
            $savedFile->chatMessages()->create([
                'role' => 'assistant',
                'content' => $answer,
                'artifacts' => $artifacts,
                'meta' => $meta ?: null,
            ]),
        ]);

        return [
            'user_message' => [...$user->toChatPayload(), 'client_id' => $clientId],
            'assistant_message' => $assistant->toChatPayload(),
        ];
    }

    /**
     * Run the agent and check its figures against the data.
     *
     * @return array{0: string, 1: list<ChatArtifact>, 2: array<string, mixed>}
     */
    private function analyse(SavedFile $savedFile, string $content): array
    {
        $profile = $this->queries->profile($savedFile);
        $session = new AnalysisSession($savedFile, $this->queries);
        $previous = $savedFile->chatMessages()->reorder('id', 'desc')->limit((int) config('clara.history', 20))->get()
            ->reject(fn (ChatMessage $m) => ! empty($m->meta['blocked']))
            ->reverse()->values();

        $session->rememberNumbers($this->numbersIn($profile));
        foreach ($previous as $message) {
            $session->rememberNumbers($this->numbersIn($message->artifacts ?? []));
            if ($message->role === 'assistant' && empty($message->meta['unverified_figures'])) {
                $session->rememberNumbers(array_column($this->verifier->extract($message->content, includeTrivial: true), 'value'));
            }
        }

        $history = array_values($previous->map(fn (ChatMessage $m) => $this->toAgentMessage($m))->all());

        $answer = trim((new ClaraAgent($session, $profile, $history))->prompt($content)->text);
        $meta = [];

        if (config('clara.verify_figures')) {
            $unverified = $this->verifier->unverified($answer, $session->knownNumbers(), $content);

            if ($unverified !== []) {
                $revision = (new ClaraAgent($session, $profile, [...$history, new UserMessage($content), new AssistantMessage($answer)]))
                    ->prompt($this->revisionPrompt($unverified, $session))->text;

                $answer = trim($revision) ?: $answer;
                $unverified = $this->verifier->unverified($answer, $session->knownNumbers(), $content);
            }

            if ($unverified !== []) {
                $meta['unverified_figures'] = $unverified;
                $answer .= "\n\n> ⚠️ I couldn't trace these figures back to your file: ".implode(', ', $unverified).'. Treat them as unverified.';
            }
        }

        if ($answer === '') {
            $answer = $session->artifacts() === []
                ? "I wasn't able to finish that analysis. Could you rephrase or narrow the question?"
                : "I've added the results to the canvas.";
        }

        return [$answer, $session->artifacts(), $meta];
    }

    /**
     * @param  list<string>  $unverified
     */
    private function revisionPrompt(array $unverified, AnalysisSession $session): string
    {
        $artifacts = array_map(fn (array $a) => '"'.$a['title'].'"', $session->artifacts());

        return '[Automated accuracy check — not from the user] Your previous reply quoted figures that do not appear in any '
            .'query result: '.implode(', ', $unverified).'. Rewrite your reply to the user\'s last message so that every figure '
            .'comes from a query_dataset result (run more queries if needed) or remove those figures. '
            .($artifacts === [] ? '' : 'These artifacts are already on the canvas, so don\'t recreate them: '.implode(', ', $artifacts).'. ')
            .'Reply only with the revised answer; do not mention this check.';
    }

    /**
     * Represent a stored message to the model. Artifacts are summarized so
     * Clara T. knows what is already on the canvas.
     */
    private function toAgentMessage(ChatMessage $message): Message
    {
        if ($message->role === 'user') {
            return new UserMessage($message->content);
        }

        $content = $message->content;

        if (! empty($message->artifacts)) {
            $content .= "\n\n[Artifacts on the canvas from this reply: ".implode('; ', array_map(
                fn (array $a) => ($a['type'] ?? 'artifact').' "'.($a['title'] ?? '').'"'.(isset($a['source']['query']) ? ' — '.$a['source']['query'] : ''),
                $message->artifacts,
            )).']';
        }

        return new AssistantMessage($content);
    }

    /**
     * @return list<int|float>
     */
    private function numbersIn(mixed $data): array
    {
        $numbers = [];

        if (is_array($data)) {
            array_walk_recursive($data, function (mixed $value) use (&$numbers): void {
                if (is_int($value) || is_float($value)) {
                    $numbers[] = $value;
                }
            });
        }

        return $numbers;
    }
}
