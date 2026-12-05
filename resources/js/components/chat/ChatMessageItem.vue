<script setup lang="ts">
import { computed } from 'vue';
import { renderMarkdown } from '@/lib/markdown';
import type { Artifact, ChatMessage } from '@/types';
import ArtifactCard from './ArtifactCard.vue';

const props = defineProps<{
    message: ChatMessage;
    activeArtifactId?: string | null;
}>();

const emit = defineEmits<{
    openArtifact: [artifact: Artifact];
    retry: [messageId: string];
}>();

const isAssistant = computed(() => props.message.role === 'assistant');
const html = computed(() => renderMarkdown(props.message.content));

const timestamp = computed(() => {
    try {
        return new Date(props.message.created_at).toLocaleTimeString([], {
            hour: '2-digit',
            minute: '2-digit',
        });
    } catch {
        return '';
    }
});
</script>

<template>
    <!-- Clara T. -->
    <div v-if="isAssistant" class="flex items-start gap-3 md:gap-4">
        <div
            class="relative mt-0.5 flex h-9 w-9 shrink-0 items-center justify-center rounded-xl border border-cyan-400/40 bg-linear-to-br from-cyan-500/20 via-indigo-500/20 to-purple-500/20 shadow-lg shadow-cyan-950/50"
        >
            <img src="/clara.jpeg" class="rounded-xl" alt="Clara T." />
        </div>
        <div class="min-w-0 grow space-y-3">
            <div class="flex items-center gap-2">
                <span
                    class="font-mono text-xs font-semibold tracking-wider text-cyan-400 uppercase"
                    >Clara T.</span
                >
                <span class="font-mono text-xs text-zinc-500"
                    >• {{ timestamp }}</span
                >
                <span
                    v-if="message.status === 'streaming'"
                    class="font-mono text-[10px] text-indigo-300"
                    >typing…</span
                >
            </div>

            <!-- eslint-disable-next-line vue/no-v-html -- renderMarkdown escapes input -->
            <div
                class="clara-prose font-serif text-[1.05rem] leading-relaxed text-zinc-100"
                v-html="html"
            />

            <div
                v-if="message.artifacts.length"
                class="flex flex-col gap-2 pt-1"
            >
                <ArtifactCard
                    v-for="artifact in message.artifacts"
                    :key="artifact.id"
                    :artifact="artifact"
                    :is-active="artifact.id === activeArtifactId"
                    @open="emit('openArtifact', $event)"
                />
            </div>

            <p
                v-if="message.status === 'failed'"
                class="font-mono text-xs text-red-300"
            >
                {{ message.error }}
            </p>
        </div>
    </div>

    <!-- User -->
    <div v-else class="flex flex-col items-end gap-1.5">
        <div
            class="max-w-[85%] rounded-2xl rounded-br-md border px-4 py-3 font-mono text-sm leading-relaxed whitespace-pre-wrap shadow-lg transition"
            :class="[
                message.status === 'failed'
                    ? 'border-red-500/40 bg-red-950/30 text-red-100'
                    : 'border-cyan-800/50 bg-cyan-950/30 text-zinc-100 shadow-cyan-950/20',
                message.status === 'pending' ? 'opacity-70' : '',
            ]"
        >
            {{ message.content }}
        </div>
        <div
            class="flex items-center gap-2 font-mono text-[10px] text-zinc-500"
        >
            <template v-if="message.status === 'failed'">
                <span class="text-red-300">{{ message.error }}</span>
                <button
                    type="button"
                    class="cursor-pointer rounded border border-red-500/40 px-1.5 py-0.5 text-red-200 hover:bg-red-950/50"
                    @click="emit('retry', message.client_id ?? message.id)"
                >
                    Retry
                </button>
            </template>
            <span v-else-if="message.status === 'pending'">Sending…</span>
            <span v-else>You • {{ timestamp }}</span>
        </div>
    </div>
</template>
