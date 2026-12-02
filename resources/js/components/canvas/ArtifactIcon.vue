<script setup lang="ts">
import type { ArtifactType } from '@/types';

defineProps<{
    type: ArtifactType | string;
}>();
</script>

<template>
    <svg
        class="h-4 w-4"
        viewBox="0 0 24 24"
        fill="none"
        stroke="currentColor"
        stroke-width="2"
        stroke-linecap="round"
        stroke-linejoin="round"
        aria-hidden="true"
    >
        <template v-if="type === 'chart'">
            <path d="M3 3v18h18" />
            <path d="m7 15 4-4 3 3 5-6" />
        </template>
        <template v-else-if="type === 'table'">
            <rect x="3" y="4" width="18" height="16" rx="2" />
            <path d="M3 10h18M9 4v16" />
        </template>
        <template v-else>
            <path
                d="M14.5 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V7.5L14.5 2z"
            />
            <path d="M14 2v6h6M8 13h8M8 17h5" />
        </template>
    </svg>
</template>
