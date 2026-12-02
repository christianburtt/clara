<?php

namespace App\Http\Controllers;

use App\Http\Requests\SendChatMessageRequest;
use App\Models\SavedFile;
use App\Services\Chat\ClaraChatService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class ChatController extends Controller
{
    public function __construct(private ClaraChatService $claraChatService) {}

    /**
     * Open the chat workspace for an uploaded dataset.
     */
    public function show(SavedFile $savedFile): Response
    {
        $savedFile->load('headers');

        return Inertia::render('Chat', [
            'dataset' => [
                'id' => $savedFile->id,
                'original_name' => $savedFile->original_name,
                'extension' => $savedFile->extension,
                'size' => (int) $savedFile->size,
                'uploaded_at' => $savedFile->created_at?->toIso8601String(),
                'columns' => $savedFile->headers->map(fn ($header): array => [
                    'name' => $header->header_name,
                    'type' => $header->header_type?->value,
                ])->values()->all(),
            ],
            // TODO: Load persisted conversation history here once messages are stored.
            'messages' => [
                $this->claraChatService->greeting($savedFile),
            ],
        ]);
    }

    /**
     * Receive a user message and return Clara's reply.
     *
     * TODO: When replies move to a queued job + broadcasting/streaming, return
     * 202 with the user message only and push the assistant message over the
     * channel the frontend subscribes to in useClaraChat().
     */
    public function store(SendChatMessageRequest $request, SavedFile $savedFile): JsonResponse
    {
        $content = $request->string('content')->trim()->toString();

        $userMessage = [
            'id' => (string) Str::uuid(),
            'client_id' => $request->input('client_id'),
            'role' => 'user',
            'content' => $content,
            'created_at' => now()->toIso8601String(),
            'artifacts' => [],
        ];

        return response()->json([
            'user_message' => $userMessage,
            'assistant_message' => $this->claraChatService->reply($savedFile, $content),
        ]);
    }
}
