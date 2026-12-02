<script setup lang="ts">
defineProps<{
    artifact: { type: string; title: string; data: unknown };
}>();
</script>

<template>
    <div
        class="rounded-xl border border-dashed border-zinc-700 bg-zinc-950/40 p-6 font-mono text-xs text-zinc-400"
    >
        <p class="mb-3 text-zinc-300">
            No renderer registered for
            <span class="text-cyan-300">"{{ artifact.type }}"</span> yet.
        </p>
        <pre class="max-h-80 overflow-auto text-[11px] text-zinc-500">{{
            JSON.stringify(artifact.data, null, 2)
        }}</pre>
    </div>
</template>
