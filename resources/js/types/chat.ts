/**
 * Chat + canvas contracts shared with the backend.
 * Mirrors the payloads documented in App\Services\Chat\ClaraChatService.
 */

export type ChatRole = 'user' | 'assistant';

/**
 * Client-side lifecycle of a message.
 * - pending:   optimistic user message, request in flight
 * - streaming: assistant message receiving deltas
 * - complete:  final
 * - failed:    request failed; can be retried
 */
export type ChatMessageStatus = 'pending' | 'streaming' | 'complete' | 'failed';

export interface ChartSeries {
    name: string;
    values: Array<number | null>;
}

export interface ChartArtifactData {
    kind: 'bar' | 'line';
    x_label?: string | null;
    y_label?: string | null;
    labels: string[];
    series: ChartSeries[];
}

export interface TableArtifactData {
    columns: string[];
    rows: Array<Array<string | number | null>>;
}

export interface MarkdownArtifactData {
    body: string;
}

/**
 * Where an artifact's data came from. Every chart and table is built from a
 * query Clara T. ran against the uploaded file.
 */
export interface ArtifactSource {
    file: string;
    query?: string;
    queries?: string[];
    rows_scanned?: number;
    rows_matched?: number;
    truncated?: boolean;
}

interface BaseArtifact<TType extends string, TData> {
    id: string;
    type: TType;
    title: string;
    description?: string | null;
    source?: ArtifactSource | null;
    data: TData;
}

export type ChartArtifact = BaseArtifact<'chart', ChartArtifactData>;
export type TableArtifact = BaseArtifact<'table', TableArtifactData>;
export type MarkdownArtifact = BaseArtifact<'markdown', MarkdownArtifactData>;

/**
 * Add new artifact kinds here, then register a renderer in
 * resources/js/components/canvas/artifactRegistry.ts.
 */
export type Artifact = ChartArtifact | TableArtifact | MarkdownArtifact;

export type ArtifactType = Artifact['type'];

export interface ChatMessage {
    id: string;
    client_id?: string | null;
    role: ChatRole;
    content: string;
    created_at: string;
    artifacts: Artifact[];
    status?: ChatMessageStatus;
    error?: string | null;
}

export interface DatasetColumn {
    name: string;
    type: string | null;
}

export interface ChatDataset {
    id: number;
    original_name: string;
    extension: string;
    size: number;
    uploaded_at: string | null;
    columns: DatasetColumn[];
}

/** Response from POST /chat/{savedFile}/messages. */
export interface SendMessageResponse {
    user_message: ChatMessage;
    assistant_message?: ChatMessage | null;
}

/**
 * Events the backend can push once streaming/broadcasting is wired up
 * (SSE, Reverb/Echo, etc). useClaraChat().applyServerEvent() already
 * knows how to apply each of these to local state.
 */
export type ChatServerEvent =
    | { type: 'message.started'; message: ChatMessage }
    | { type: 'message.delta'; message_id: string; delta: string }
    | { type: 'message.completed'; message: ChatMessage }
    | { type: 'message.failed'; message_id: string; error: string }
    | { type: 'artifact.created'; message_id: string; artifact: Artifact }
    | { type: 'artifact.updated'; artifact: Artifact };
