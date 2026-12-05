<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A single turn in the conversation about a dataset.
 *
 * @property int $id
 * @property int $saved_file_id
 * @property 'user'|'assistant' $role
 * @property string $content
 * @property list<array<string, mixed>>|null $artifacts
 * @property array<string, mixed>|null $meta
 * @property CarbonImmutable|null $created_at
 */
#[Fillable(['saved_file_id', 'role', 'content', 'artifacts', 'meta'])]
class ChatMessage extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'artifacts' => 'array',
            'meta' => 'array',
        ];
    }

    /**
     * @return BelongsTo<SavedFile, $this>
     */
    public function savedFile(): BelongsTo
    {
        return $this->belongsTo(SavedFile::class);
    }

    /**
     * The payload shape the frontend expects (resources/js/types/chat.ts).
     *
     * @return array{id: string, role: string, content: string, created_at: string|null, artifacts: list<array<string, mixed>>}
     */
    public function toChatPayload(): array
    {
        return [
            'id' => (string) $this->id,
            'role' => $this->role,
            'content' => $this->content,
            'created_at' => $this->created_at?->toIso8601String(),
            'artifacts' => $this->artifacts ?? [],
        ];
    }
}
