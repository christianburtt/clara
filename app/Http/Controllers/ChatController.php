<?php

namespace App\Http\Controllers;

use App\Http\Requests\SendChatMessageRequest;
use App\Models\SavedFile;
use App\Services\Chat\ClaraChatService;
use Illuminate\Http\JsonResponse;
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
                    'type' => $header->header_type->value,
                ])->values()->all(),
            ],
            'messages' => $this->claraChatService->conversation($savedFile),
        ]);
    }

    /**
     * Receive a user message and return Clara T.'s reply.
     *
     * Clara T. may run several queries and build artifacts before answering, so
     * this can take a while. Moving it to a queued job with streamed events is
     * the natural next step (useClaraChat() already handles those events).
     */
    public function store(SendChatMessageRequest $request, SavedFile $savedFile): JsonResponse
    {
        set_time_limit(max(60, (int) config('clara.timeout') * 2));

        return response()->json($this->claraChatService->reply(
            $savedFile,
            $request->string('content')->trim()->toString(),
            $request->input('client_id'),
        ));
    }
}
