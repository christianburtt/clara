<script setup lang="ts">
import { nextTick, ref, watch } from 'vue';

const props = defineProps<{
    disabled?: boolean;
    suggestions?: string[];
}>();

const emit = defineEmits<{
    send: [content: string];
}>();

const draft = ref('');
const textarea = ref<HTMLTextAreaElement | null>(null);

function resize(): void {
    const el = textarea.value;
    if (!el) {
        return;
    }
    el.style.height = 'auto';
    el.style.height = `${Math.min(el.scrollHeight, 200)}px`;
}

watch(draft, () => nextTick(resize));

function submit(): void {
    const content = draft.value.trim();
    if (!content || props.disabled) {
        return;
    }
    emit('send', content);
    draft.value = '';
}

function onKeydown(event: KeyboardEvent): void {
    if (event.key === 'Enter' && !event.shiftKey && !event.isComposing) {
        event.preventDefault();
        submit();
    }
}

function useSuggestion(suggestion: string): void {
    if (props.disabled) {
        return;
    }
    emit('send', suggestion);
}

defineExpose({
    focus: () => textarea.value?.focus(),
});
</script>

<template>
    <div class="space-y-3">
        <div v-if="suggestions?.length" class="flex flex-wrap gap-2">
            <button
                v-for="suggestion in suggestions"
                :key="suggestion"
                type="button"
                :disabled="disabled"
                class="cursor-pointer rounded-full border border-zinc-800 bg-zinc-900/60 px-3 py-1.5 font-mono text-xs text-zinc-300 transition hover:border-cyan-700/60 hover:bg-cyan-950/30 hover:text-cyan-200 disabled:cursor-not-allowed disabled:opacity-50"
                @click="useSuggestion(suggestion)"
            >
                {{ suggestion }}
            </button>
        </div>

        <form
            class="relative flex items-end gap-2 rounded-2xl border border-zinc-800/90 bg-zinc-900/70 p-2 shadow-2xl backdrop-blur-xl transition focus-within:border-cyan-600/60 focus-within:shadow-cyan-950/40"
            @submit.prevent="submit"
        >
            <div
                class="pointer-events-none absolute -top-px right-10 left-10 h-px bg-linear-to-r from-transparent via-cyan-400/40 to-transparent"
            />
            <label for="clara-composer" class="sr-only">Message Clara T.</label>
            <textarea
                id="clara-composer"
                ref="textarea"
                v-model="draft"
                v-focus
                rows="1"
                placeholder="Ask Clara T. about your data…"
                class="max-h-50 min-h-11 grow resize-none bg-transparent px-3 py-2.5 font-mono text-sm text-zinc-100 placeholder:text-zinc-500 focus:outline-none"
                @keydown="onKeydown"
            />
            <button
                type="submit"
                :disabled="disabled || !draft.trim()"
                class="inline-flex h-11 shrink-0 cursor-pointer items-center gap-2 rounded-xl bg-cyan-500 px-4 font-mono text-sm font-semibold text-zinc-950 shadow-lg shadow-cyan-500/25 transition hover:bg-cyan-400 active:scale-95 disabled:cursor-not-allowed disabled:opacity-40 disabled:shadow-none"
                aria-label="Send message"
            >
                <svg
                    v-if="!disabled"
                    class="h-4 w-4"
                    viewBox="0 0 24 24"
                    fill="none"
                    stroke="currentColor"
                    stroke-width="2.2"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                >
                    <line x1="22" y1="2" x2="11" y2="13" />
                    <polygon points="22 2 15 22 11 13 2 9 22 2" />
                </svg>
                <svg
                    v-else
                    class="h-4 w-4 animate-spin"
                    viewBox="0 0 24 24"
                    fill="none"
                    stroke="currentColor"
                    stroke-width="2"
                >
                    <path d="M21 12a9 9 0 1 1-6.219-8.56" />
                </svg>
                <span class="hidden sm:inline">Send</span>
            </button>
        </form>
        <p class="text-center font-mono text-[10px] text-zinc-600">
            Enter to send · Shift + Enter for a new line
        </p>
    </div>
</template>
