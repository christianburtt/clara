import { useHttp } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, ref } from 'vue';
import type { Ref } from 'vue';
import { store as storeMessageAction } from '@/actions/App/Http/Controllers/ChatController';
import type {
    Artifact,
    ChatMessage,
    ChatServerEvent,
    SendMessageResponse,
} from '@/types';

interface UseClaraChatOptions {
    datasetId: number;
    initialMessages: ChatMessage[];
    /** Fired whenever an assistant message arrives with artifacts. */
    onArtifacts?: (artifacts: Artifact[]) => void;
}

function createClientId(): string {
    return typeof crypto !== 'undefined' && 'randomUUID' in crypto
        ? crypto.randomUUID()
        : `${Date.now()}-${Math.random().toString(16).slice(2)}`;
}

/**
 * Owns the conversation state for a dataset: sending user messages,
 * receiving Clara T.'s replies, and applying pushed server events.
 */
export function useClaraChat(options: UseClaraChatOptions) {
    const messages: Ref<ChatMessage[]> = ref(
        options.initialMessages.map((message) => ({
            ...message,
            status: message.status ?? 'complete',
        })),
    );

    const lastError = ref<string | null>(null);

    const http = useHttp<
        { content: string; client_id: string | null },
        SendMessageResponse
    >({
        content: '',
        client_id: null,
    });

    /** True while Clara T. is working on a reply (request in flight or streaming). */
    const isClaraThinking = computed<boolean>(
        () =>
            http.processing ||
            messages.value.some((message) => message.status === 'streaming'),
    );

    const artifacts = computed<Artifact[]>(() =>
        messages.value.flatMap((message) => message.artifacts),
    );

    function findMessageIndex(id: string): number {
        return messages.value.findIndex(
            (message) => message.id === id || message.client_id === id,
        );
    }

    function upsertMessage(message: ChatMessage): void {
        const index = findMessageIndex(message.client_id ?? message.id);
        const normalized: ChatMessage = {
            ...message,
            status: message.status ?? 'complete',
        };

        if (index === -1) {
            messages.value.push(normalized);
        } else {
            messages.value.splice(index, 1, normalized);
        }

        if (
            normalized.role === 'assistant' &&
            normalized.artifacts.length > 0
        ) {
            options.onArtifacts?.(normalized.artifacts);
        }
    }

    function markFailed(clientId: string, error: string): void {
        const index = findMessageIndex(clientId);
        if (index !== -1) {
            messages.value[index] = {
                ...messages.value[index],
                status: 'failed',
                error,
            };
        }
        lastError.value = error;
    }

    async function send(rawContent: string): Promise<void> {
        const content = rawContent.trim();
        if (!content || isClaraThinking.value) {
            return;
        }

        lastError.value = null;
        const clientId = createClientId();

        // Optimistically show the user's message right away.
        messages.value.push({
            id: clientId,
            client_id: clientId,
            role: 'user',
            content,
            created_at: new Date().toISOString(),
            artifacts: [],
            status: 'pending',
        });

        await post(content, clientId);
    }

    async function retry(messageId: string): Promise<void> {
        const index = findMessageIndex(messageId);
        const message = messages.value[index];
        if (!message || message.status !== 'failed' || isClaraThinking.value) {
            return;
        }

        const clientId = message.client_id ?? message.id;
        messages.value[index] = { ...message, status: 'pending', error: null };
        lastError.value = null;

        await post(message.content, clientId);
    }

    async function post(content: string, clientId: string): Promise<void> {
        http.content = content;
        http.client_id = clientId;

        try {
            await http.post(storeMessageAction.url(options.datasetId), {
                onSuccess: (response) => {
                    upsertMessage({
                        ...response.user_message,
                        client_id: clientId,
                        status: 'complete',
                    });

                    // When replies move to streaming, the backend will return
                    // only the user message and push the reply via events.
                    if (response.assistant_message) {
                        upsertMessage(response.assistant_message);
                    }
                },
                onError: (errors) => {
                    markFailed(
                        clientId,
                        String(
                            errors.content ??
                                'Clara T. could not read that message.',
                        ),
                    );
                },
                onHttpException: () => {
                    markFailed(
                        clientId,
                        'Clara T. hit a server error. Try again.',
                    );
                },
                onNetworkError: () => {
                    markFailed(
                        clientId,
                        'Network hiccup. Check your connection and retry.',
                    );
                },
            });
        } catch {
            // Errors are handled by the callbacks above; swallow the rejection.
            const message = messages.value[findMessageIndex(clientId)];
            if (message?.status === 'pending') {
                markFailed(clientId, 'Something went wrong. Try again.');
            }
        }
    }

    /**
     * Apply an event pushed from the backend (streaming tokens, new artifacts…).
     * Transport-agnostic: call this from an SSE, Echo/Reverb, or polling handler.
     */
    function applyServerEvent(event: ChatServerEvent): void {
        switch (event.type) {
            case 'message.started':
                upsertMessage({ ...event.message, status: 'streaming' });
                break;
            case 'message.delta': {
                const index = findMessageIndex(event.message_id);
                if (index !== -1) {
                    const message = messages.value[index];
                    messages.value[index] = {
                        ...message,
                        content: message.content + event.delta,
                        status: 'streaming',
                    };
                }
                break;
            }
            case 'message.completed':
                upsertMessage({ ...event.message, status: 'complete' });
                break;
            case 'message.failed':
                markFailed(event.message_id, event.error);
                break;
            case 'artifact.created': {
                const index = findMessageIndex(event.message_id);
                if (index !== -1) {
                    const message = messages.value[index];
                    messages.value[index] = {
                        ...message,
                        artifacts: [...message.artifacts, event.artifact],
                    };
                    options.onArtifacts?.([event.artifact]);
                }
                break;
            }
            case 'artifact.updated':
                messages.value = messages.value.map((message) => ({
                    ...message,
                    artifacts: message.artifacts.map((artifact) =>
                        artifact.id === event.artifact.id
                            ? event.artifact
                            : artifact,
                    ),
                }));
                break;
        }
    }

    /**
     * TODO: Subscribe to the conversation's live channel once the backend
     * streams replies. For example, with Laravel Echo + Reverb:
     *
     *   echo.private(`chat.${options.datasetId}`)
     *       .listen('.clara.event', applyServerEvent);
     *
     * or with Server-Sent Events:
     *
     *   const source = new EventSource(`/chat/${options.datasetId}/stream`);
     *   source.onmessage = (e) => applyServerEvent(JSON.parse(e.data));
     *
     * Return a cleanup function; it runs automatically on unmount.
     */
    function connectStream(): () => void {
        return () => {};
    }

    const disconnectStream = connectStream();
    onBeforeUnmount(() => disconnectStream());

    return {
        messages,
        artifacts,
        isClaraThinking,
        lastError,
        send,
        retry,
        applyServerEvent,
    };
}
