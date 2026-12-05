<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { computed, nextTick, onMounted, ref, watch } from 'vue';
import ChatCanvas from '@/components/canvas/ChatCanvas.vue';
import ChatComposer from '@/components/chat/ChatComposer.vue';
import ChatMessageItem from '@/components/chat/ChatMessageItem.vue';
import { useCanvas } from '@/composables/useCanvas';
import { useClaraChat } from '@/composables/useClaraChat';
import { home } from '@/routes';
import type { ChatDataset, ChatMessage } from '@/types';

const props = defineProps<{
    dataset: ChatDataset;
    messages: ChatMessage[];
}>();

const scroller = ref<HTMLDivElement | null>(null);
const showColumns = ref(false);

const chat = useClaraChat({
    datasetId: props.dataset.id,
    initialMessages: props.messages,
    // Pop the newest artifact onto the canvas as soon as Clara T. makes it.
    onArtifacts: (artifacts) => {
        const newest = artifacts[artifacts.length - 1];
        if (newest) {
            canvas.open(newest);
        }
    },
});

const canvas = useCanvas(() => chat.artifacts.value);

const { messages, isClaraThinking } = chat;

const starterSuggestions = [
    'Summarize this dataset',
    'Chart the key trends',
    'Show the columns as a table',
    'Find anomalies or outliers',
];

const suggestions = computed<string[]>(() =>
    messages.value.some((message) => message.role === 'user')
        ? []
        : starterSuggestions,
);

/** Only show the typing indicator while waiting for the first token. */
const showTypingIndicator = computed<boolean>(
    () =>
        isClaraThinking.value &&
        !messages.value.some((message) => message.status === 'streaming'),
);

function isNearBottom(): boolean {
    const el = scroller.value;
    return !el || el.scrollHeight - el.scrollTop - el.clientHeight < 160;
}

function scrollToBottom(behavior: ScrollBehavior = 'smooth'): void {
    nextTick(() => {
        scroller.value?.scrollTo({
            top: scroller.value.scrollHeight,
            behavior,
        });
    });
}

watch(
    () => [
        messages.value.length,
        messages.value[messages.value.length - 1]?.content,
        showTypingIndicator.value,
    ],
    () => {
        if (isNearBottom()) {
            scrollToBottom();
        }
    },
);

onMounted(() => scrollToBottom('auto'));

async function onSend(content: string): Promise<void> {
    scrollToBottom();
    await chat.send(content);
}

function formatBytes(bytes: number): string {
    if (bytes === 0) {
        return '0 B';
    }
    const k = 1024;
    const sizes = ['B', 'KB', 'MB', 'GB'];
    const i = Math.floor(Math.log(bytes) / Math.log(k));
    return `${parseFloat((bytes / Math.pow(k, i)).toFixed(1))} ${sizes[i]}`;
}

const columnTypeDot: Record<string, string> = {
    number: 'bg-cyan-400',
    date: 'bg-indigo-400',
    string: 'bg-emerald-400',
    other: 'bg-zinc-500',
};
</script>

<template>
    <Head :title="`Chat — ${dataset.original_name}`" />

    <div
        class="relative flex h-dvh flex-col overflow-hidden bg-[#07080a] font-sans text-zinc-100 selection:bg-cyan-500/20 selection:text-cyan-200"
    >
        <!-- Ambient Glowing Background Accents -->
        <div
            class="pointer-events-none absolute -top-40 left-1/2 h-130 w-225 -translate-x-1/2 rounded-full bg-linear-to-b from-cyan-600/15 via-indigo-600/10 to-transparent opacity-75 blur-3xl"
        />
        <div
            class="pointer-events-none absolute top-1/3 -left-32 h-95 w-95 rounded-full bg-emerald-500/10 blur-3xl"
        />
        <div
            class="pointer-events-none absolute top-1/2 -right-32 h-105 w-105 rounded-full bg-indigo-500/10 blur-3xl"
        />

        <!-- Header -->
        <header
            class="relative z-20 w-full shrink-0 border-b border-zinc-900/80 bg-zinc-950/60 backdrop-blur-md"
        >
            <div
                class="mx-auto flex items-center justify-between gap-4 px-4 py-3 md:px-6"
            >
                <div class="flex min-w-0 items-center gap-3">
                    <div
                        class="relative flex h-10 w-10 shrink-0 items-center justify-center rounded-xl border border-cyan-500/40 bg-linear-to-br from-cyan-500/20 to-indigo-500/20 shadow-inner shadow-cyan-500/20"
                    >
                        <img
                            src="/clara.jpeg"
                            class="rounded-xl"
                            alt="clara-headshot"
                        />
                        <span
                            class="absolute -right-0.5 -bottom-0.5 flex h-3 w-3"
                        >
                            <span
                                class="absolute inline-flex h-full w-full rounded-full opacity-75"
                                :class="
                                    isClaraThinking
                                        ? 'animate-ping bg-indigo-400'
                                        : 'animate-ping bg-emerald-400'
                                "
                            />
                            <span
                                class="relative inline-flex h-3 w-3 rounded-full border-2 border-zinc-950"
                                :class="
                                    isClaraThinking
                                        ? 'bg-indigo-500'
                                        : 'bg-emerald-500'
                                "
                            />
                        </span>
                    </div>

                    <div class="min-w-0">
                        <div class="flex items-center gap-2">
                            <span
                                class="font-mono text-sm font-semibold tracking-wider text-zinc-100 uppercase"
                                >Clara T.</span
                            >
                            <span
                                class="rounded border border-cyan-800/60 bg-cyan-950/80 px-1.5 py-0.5 font-mono text-[10px] text-cyan-300"
                                >AI AGENT</span
                            >
                        </div>
                        <p class="truncate font-mono text-xs text-zinc-400">
                            {{
                                isClaraThinking
                                    ? 'Analyzing…'
                                    : 'Data Analysis & Conversations'
                            }}
                        </p>
                    </div>
                </div>

                <div class="flex shrink-0 items-center gap-2 font-mono text-xs">
                    <div
                        class="hidden max-w-64 items-center gap-2 rounded-full border border-zinc-800/80 bg-zinc-900/60 px-3 py-1 text-zinc-300 md:flex"
                        :title="dataset.original_name"
                    >
                        <span
                            class="h-1.5 w-1.5 shrink-0 rounded-full bg-emerald-400"
                        />
                        <span class="truncate">{{
                            dataset.original_name
                        }}</span>
                    </div>

                    <button
                        type="button"
                        class="inline-flex cursor-pointer items-center gap-2 rounded-lg border px-3 py-1.5 transition"
                        :class="
                            canvas.isOpen.value
                                ? 'border-indigo-500/50 bg-indigo-950/60 text-indigo-200'
                                : 'border-zinc-700/80 bg-zinc-800/60 text-zinc-200 hover:bg-zinc-700/60 hover:text-white'
                        "
                        :aria-pressed="canvas.isOpen.value"
                        @click="canvas.toggle()"
                    >
                        <svg
                            class="h-3.5 w-3.5"
                            viewBox="0 0 24 24"
                            fill="none"
                            stroke="currentColor"
                            stroke-width="2"
                            stroke-linecap="round"
                            stroke-linejoin="round"
                        >
                            <rect x="3" y="3" width="18" height="18" rx="2" />
                            <line x1="14" y1="3" x2="14" y2="21" />
                        </svg>
                        <span>Canvas</span>
                        <span
                            v-if="chat.artifacts.value.length"
                            class="rounded bg-zinc-950/70 px-1.5 text-[10px] text-cyan-300"
                            >{{ chat.artifacts.value.length }}</span
                        >
                    </button>

                    <Link
                        :href="home()"
                        class="hidden rounded-lg border border-zinc-700/80 bg-zinc-800/60 px-3 py-1.5 text-zinc-200 transition hover:bg-zinc-700/60 hover:text-white sm:inline-flex"
                    >
                        New dataset
                    </Link>
                </div>
            </div>
        </header>

        <!-- Workspace -->
        <div class="relative z-10 flex min-h-0 grow gap-4 lg:px-4 lg:py-4">
            <!-- Chat column -->
            <section
                class="flex min-h-0 min-w-0 flex-col transition-all duration-300"
                :class="[
                    canvas.isOpen.value
                        ? canvas.isExpanded.value
                            ? 'lg:hidden'
                            : 'w-full lg:w-[42%] lg:max-w-xl lg:shrink-0'
                        : 'w-full',
                ]"
            >
                <div ref="scroller" class="min-h-0 grow overflow-y-auto">
                    <div
                        class="mx-auto w-full max-w-3xl space-y-8 px-4 py-8 md:px-6"
                    >
                        <!-- Dataset context -->
                        <div
                            class="rounded-2xl border border-emerald-500/30 bg-emerald-950/15 p-4 backdrop-blur-xl"
                        >
                            <div
                                class="flex flex-wrap items-center justify-between gap-3"
                            >
                                <div class="flex min-w-0 items-center gap-3">
                                    <div
                                        class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg border border-emerald-500/40 bg-emerald-500/20 text-emerald-400"
                                    >
                                        <svg
                                            class="h-4 w-4"
                                            viewBox="0 0 24 24"
                                            fill="none"
                                            stroke="currentColor"
                                            stroke-width="2"
                                            stroke-linecap="round"
                                            stroke-linejoin="round"
                                        >
                                            <ellipse
                                                cx="12"
                                                cy="5"
                                                rx="9"
                                                ry="3"
                                            />
                                            <path
                                                d="M3 5v14c0 1.66 4 3 9 3s9-1.34 9-3V5"
                                            />
                                            <path
                                                d="M3 12c0 1.66 4 3 9 3s9-1.34 9-3"
                                            />
                                        </svg>
                                    </div>
                                    <div class="min-w-0">
                                        <p
                                            class="truncate font-mono text-sm font-semibold text-emerald-100"
                                        >
                                            {{ dataset.original_name }}
                                        </p>
                                        <p
                                            class="font-mono text-[11px] text-zinc-400"
                                        >
                                            {{
                                                dataset.extension.toUpperCase()
                                            }}
                                            · {{ formatBytes(dataset.size) }} ·
                                            {{ dataset.columns.length }} columns
                                        </p>
                                    </div>
                                </div>
                                <button
                                    v-if="dataset.columns.length"
                                    type="button"
                                    class="cursor-pointer font-mono text-[11px] text-emerald-300 hover:text-emerald-200"
                                    :aria-expanded="showColumns"
                                    @click="showColumns = !showColumns"
                                >
                                    {{
                                        showColumns
                                            ? 'Hide columns'
                                            : 'Show columns'
                                    }}
                                </button>
                            </div>
                            <div
                                v-if="showColumns"
                                class="mt-3 flex flex-wrap gap-1.5"
                            >
                                <span
                                    v-for="column in dataset.columns"
                                    :key="column.name"
                                    class="flex items-center gap-1.5 rounded-md border border-zinc-800 bg-zinc-900/60 px-2 py-0.5 font-mono text-[11px] text-zinc-300"
                                    :title="column.type ?? 'unknown'"
                                >
                                    <span
                                        class="h-1.5 w-1.5 rounded-full"
                                        :class="
                                            columnTypeDot[
                                                column.type ?? 'other'
                                            ] ?? 'bg-zinc-500'
                                        "
                                    />
                                    {{ column.name }}
                                </span>
                            </div>
                        </div>

                        <!-- Messages -->
                        <div
                            class="space-y-8"
                            role="log"
                            aria-live="polite"
                            aria-label="Conversation with Clara T."
                        >
                            <transition-group
                                enter-active-class="transition duration-300 ease-out"
                                enter-from-class="translate-y-2 opacity-0"
                                enter-to-class="translate-y-0 opacity-100"
                            >
                                <ChatMessageItem
                                    v-for="message in messages"
                                    :key="message.client_id ?? message.id"
                                    :message="message"
                                    :active-artifact-id="
                                        canvas.isOpen.value
                                            ? canvas.activeArtifactId.value
                                            : null
                                    "
                                    @open-artifact="canvas.open($event)"
                                    @retry="chat.retry($event)"
                                />
                            </transition-group>

                            <!-- Typing indicator -->
                            <div
                                v-if="showTypingIndicator"
                                class="flex items-center gap-3 md:gap-4"
                            >
                                <div
                                    class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl border border-cyan-400/40 bg-linear-to-br from-cyan-500/20 via-indigo-500/20 to-purple-500/20"
                                >
                                    <img
                                        src="/clara.jpeg"
                                        class="rounded-xl opacity-80"
                                        alt=""
                                    />
                                </div>
                                <div
                                    class="flex items-center gap-1.5 rounded-full border border-zinc-800 bg-zinc-900/60 px-3 py-2"
                                    aria-label="Clara T. is thinking"
                                >
                                    <span
                                        class="h-1.5 w-1.5 animate-bounce rounded-full bg-cyan-400 [animation-delay:-0.3s]"
                                    />
                                    <span
                                        class="h-1.5 w-1.5 animate-bounce rounded-full bg-indigo-400 [animation-delay:-0.15s]"
                                    />
                                    <span
                                        class="h-1.5 w-1.5 animate-bounce rounded-full bg-emerald-400"
                                    />
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Composer -->
                <div
                    class="shrink-0 border-t border-zinc-900/80 bg-zinc-950/40 backdrop-blur-md lg:border-t-0 lg:bg-transparent"
                >
                    <div
                        class="mx-auto w-full max-w-3xl px-4 pt-3 pb-4 md:px-6"
                    >
                        <ChatComposer
                            :disabled="isClaraThinking"
                            :suggestions="suggestions"
                            @send="onSend"
                        />
                    </div>
                </div>
            </section>

            <!-- Canvas -->
            <transition
                enter-active-class="transition duration-300 ease-out"
                enter-from-class="translate-x-6 opacity-0"
                enter-to-class="translate-x-0 opacity-100"
                leave-active-class="transition duration-200 ease-in"
                leave-from-class="translate-x-0 opacity-100"
                leave-to-class="translate-x-6 opacity-0"
            >
                <div
                    v-if="canvas.isOpen.value"
                    class="fixed inset-0 z-30 bg-zinc-950 lg:static lg:z-auto lg:min-w-0 lg:grow lg:bg-transparent"
                >
                    <ChatCanvas
                        :open-artifacts="canvas.openArtifacts.value"
                        :active-artifact="canvas.activeArtifact.value"
                        :all-artifacts="chat.artifacts.value"
                        :is-expanded="canvas.isExpanded.value"
                        @open="canvas.open($event)"
                        @focus="canvas.focus($event)"
                        @close-tab="canvas.closeTab($event)"
                        @close="canvas.close()"
                        @toggle-expanded="canvas.toggleExpanded()"
                    />
                </div>
            </transition>
        </div>
    </div>
</template>
