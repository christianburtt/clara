<script setup lang="ts">
import { computed } from 'vue';
import ArtifactIcon from '@/components/canvas/ArtifactIcon.vue';
import { artifactTypeLabels } from '@/lib/artifacts';
import type { Artifact } from '@/types';

const props = defineProps<{
    artifact: Artifact;
    isActive?: boolean;
}>();

const emit = defineEmits<{
    open: [artifact: Artifact];
}>();

const meta = computed<string>(() => {
    const artifact = props.artifact;
    switch (artifact.type) {
        case 'chart':
            return `${artifact.data.kind} · ${artifact.data.series.length} series · ${artifact.data.labels.length} points`;
        case 'table':
            return `${artifact.data.rows.length.toLocaleString()} rows · ${artifact.data.columns.length} cols`;
        default:
            return artifactTypeLabels[artifact.type] ?? artifact.type;
    }
});
</script>

<template>
    <button
        type="button"
        class="group flex w-full max-w-sm cursor-pointer items-center gap-3 rounded-xl border bg-zinc-950/50 p-3 text-left transition"
        :class="
            isActive
                ? 'border-cyan-500/60 shadow-lg shadow-cyan-950/40'
                : 'border-zinc-800 hover:border-cyan-700/60 hover:bg-cyan-950/20'
        "
        @click="emit('open', artifact)"
    >
        <span
            class="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg border border-cyan-500/30 bg-linear-to-br from-cyan-500/15 to-indigo-500/15 text-cyan-300"
        >
            <ArtifactIcon :type="artifact.type" class="h-5! w-5!" />
        </span>
        <span class="min-w-0 grow">
            <span
                class="block truncate font-mono text-xs font-semibold text-zinc-100"
                >{{ artifact.title }}</span
            >
            <span
                class="block truncate font-mono text-[10px] text-zinc-500 uppercase"
                >{{ meta }}</span
            >
        </span>
        <span
            class="shrink-0 font-mono text-[10px] tracking-wider text-zinc-500 uppercase transition group-hover:text-cyan-300"
        >
            {{ isActive ? 'Viewing' : 'Open →' }}
        </span>
    </button>
</template>
