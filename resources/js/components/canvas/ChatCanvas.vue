<script setup lang="ts">
import { computed } from 'vue';
import {
    artifactTypeLabels,
    downloadArtifact,
    isDownloadable,
} from '@/lib/artifacts';
import type { Artifact } from '@/types';
import ArtifactIcon from './ArtifactIcon.vue';
import { resolveArtifactComponent } from './artifactRegistry';

const props = defineProps<{
    openArtifacts: Artifact[];
    activeArtifact: Artifact | null;
    allArtifacts: Artifact[];
    isExpanded: boolean;
}>();

const emit = defineEmits<{
    open: [artifact: Artifact];
    focus: [artifactId: string];
    closeTab: [artifactId: string];
    close: [];
    toggleExpanded: [];
}>();

const activeComponent = computed(() =>
    props.activeArtifact
        ? resolveArtifactComponent(props.activeArtifact.type)
        : null,
);

function typeLabel(type: string): string {
    return artifactTypeLabels[type as keyof typeof artifactTypeLabels] ?? type;
}
</script>

<template>
    <aside
        class="flex h-full min-h-0 flex-col overflow-hidden border-zinc-800/80 bg-zinc-900/70 backdrop-blur-xl lg:rounded-2xl lg:border"
        aria-label="Canvas"
    >
        <!-- Glowing top edge -->
        <div
            class="h-px shrink-0 bg-linear-to-r from-transparent via-indigo-400/40 to-transparent"
        />

        <!-- Toolbar -->
        <div
            class="flex shrink-0 items-center gap-2 border-b border-zinc-800/80 px-3 py-2"
        >
            <span
                class="mr-1 hidden items-center gap-1.5 rounded border border-indigo-800/60 bg-indigo-950/70 px-1.5 py-0.5 font-mono text-[10px] tracking-wider text-indigo-300 uppercase sm:flex"
            >
                Canvas
            </span>

            <!-- Tabs -->
            <div
                class="flex min-w-0 grow items-center gap-1 overflow-x-auto"
                role="tablist"
            >
                <div
                    v-for="artifact in openArtifacts"
                    :key="artifact.id"
                    class="group flex shrink-0 items-center rounded-lg border font-mono text-xs transition"
                    :class="
                        artifact.id === activeArtifact?.id
                            ? 'border-zinc-700 bg-zinc-800/80 text-zinc-100'
                            : 'border-transparent text-zinc-400 hover:bg-zinc-800/40 hover:text-zinc-200'
                    "
                >
                    <button
                        type="button"
                        role="tab"
                        :aria-selected="artifact.id === activeArtifact?.id"
                        class="flex max-w-44 cursor-pointer items-center gap-1.5 py-1.5 pl-2.5"
                        @click="emit('focus', artifact.id)"
                    >
                        <ArtifactIcon
                            :type="artifact.type"
                            class="shrink-0 text-cyan-400"
                        />
                        <span class="truncate">{{ artifact.title }}</span>
                    </button>
                    <button
                        type="button"
                        class="ml-0.5 cursor-pointer rounded px-1.5 py-1.5 text-zinc-500 hover:text-zinc-100"
                        :aria-label="`Close ${artifact.title}`"
                        @click="emit('closeTab', artifact.id)"
                    >
                        ×
                    </button>
                </div>
            </div>

            <!-- Actions -->
            <div class="flex shrink-0 items-center gap-1">
                <button
                    v-if="activeArtifact && isDownloadable(activeArtifact)"
                    type="button"
                    class="cursor-pointer rounded-lg p-2 text-zinc-400 transition hover:bg-zinc-800 hover:text-zinc-100"
                    title="Download"
                    aria-label="Download artifact"
                    @click="downloadArtifact(activeArtifact)"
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
                        <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4" />
                        <polyline points="7 10 12 15 17 10" />
                        <line x1="12" y1="15" x2="12" y2="3" />
                    </svg>
                </button>
                <button
                    type="button"
                    class="hidden cursor-pointer rounded-lg p-2 text-zinc-400 transition hover:bg-zinc-800 hover:text-zinc-100 lg:block"
                    :title="isExpanded ? 'Collapse' : 'Expand'"
                    :aria-label="
                        isExpanded ? 'Collapse canvas' : 'Expand canvas'
                    "
                    @click="emit('toggleExpanded')"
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
                        <template v-if="isExpanded">
                            <polyline points="4 14 10 14 10 20" />
                            <polyline points="20 10 14 10 14 4" />
                            <line x1="14" y1="10" x2="21" y2="3" />
                            <line x1="3" y1="21" x2="10" y2="14" />
                        </template>
                        <template v-else>
                            <polyline points="15 3 21 3 21 9" />
                            <polyline points="9 21 3 21 3 15" />
                            <line x1="21" y1="3" x2="14" y2="10" />
                            <line x1="3" y1="21" x2="10" y2="14" />
                        </template>
                    </svg>
                </button>
                <button
                    type="button"
                    class="cursor-pointer rounded-lg p-2 text-zinc-400 transition hover:bg-zinc-800 hover:text-zinc-100"
                    title="Close canvas"
                    aria-label="Close canvas"
                    @click="emit('close')"
                >
                    <svg
                        class="h-4 w-4"
                        viewBox="0 0 24 24"
                        fill="none"
                        stroke="currentColor"
                        stroke-width="2"
                        stroke-linecap="round"
                    >
                        <line x1="18" y1="6" x2="6" y2="18" />
                        <line x1="6" y1="6" x2="18" y2="18" />
                    </svg>
                </button>
            </div>
        </div>

        <!-- Body -->
        <div class="min-h-0 grow overflow-y-auto p-5 md:p-6">
            <div
                v-if="activeArtifact && activeComponent"
                :key="activeArtifact.id"
                class="space-y-5"
            >
                <header class="space-y-1">
                    <span
                        class="font-mono text-[10px] tracking-wider text-cyan-400 uppercase"
                        >{{ typeLabel(activeArtifact.type) }}</span
                    >
                    <h2 class="font-serif text-2xl text-zinc-100">
                        {{ activeArtifact.title }}
                    </h2>
                    <p
                        v-if="activeArtifact.description"
                        class="font-mono text-xs text-zinc-400"
                    >
                        {{ activeArtifact.description }}
                    </p>
                </header>
                <component :is="activeComponent" :artifact="activeArtifact" />
            </div>

            <!-- Gallery / empty state -->
            <div v-else class="flex h-full flex-col">
                <template v-if="allArtifacts.length">
                    <p
                        class="mb-3 font-mono text-[10px] tracking-wider text-zinc-500 uppercase"
                    >
                        Artifacts in this conversation
                    </p>
                    <div class="grid grid-cols-1 gap-2 sm:grid-cols-2">
                        <button
                            v-for="artifact in allArtifacts"
                            :key="artifact.id"
                            type="button"
                            class="flex cursor-pointer items-start gap-3 rounded-xl border border-zinc-800 bg-zinc-950/40 p-3 text-left transition hover:border-cyan-700/60 hover:bg-cyan-950/20"
                            @click="emit('open', artifact)"
                        >
                            <span
                                class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg border border-zinc-700/60 bg-zinc-800/60 text-cyan-400"
                            >
                                <ArtifactIcon :type="artifact.type" />
                            </span>
                            <span class="min-w-0">
                                <span
                                    class="block truncate font-mono text-xs font-semibold text-zinc-200"
                                    >{{ artifact.title }}</span
                                >
                                <span
                                    class="font-mono text-[10px] text-zinc-500 uppercase"
                                    >{{ typeLabel(artifact.type) }}</span
                                >
                            </span>
                        </button>
                    </div>
                </template>
                <div v-else class="m-auto max-w-xs space-y-3 text-center">
                    <div
                        class="mx-auto flex h-12 w-12 items-center justify-center rounded-2xl border border-zinc-700/50 bg-zinc-800/50 text-indigo-400"
                    >
                        <ArtifactIcon type="chart" class="h-6! w-6!" />
                    </div>
                    <p class="font-serif text-lg text-zinc-200">
                        Nothing on the canvas yet
                    </p>
                    <p class="font-mono text-xs text-zinc-500">
                        Charts, tables and reports Clara T. creates will show up
                        here.
                    </p>
                </div>
            </div>
        </div>
    </aside>
</template>
