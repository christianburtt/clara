<script setup lang="ts">
import { computed } from 'vue';
import { renderMarkdown } from '@/lib/markdown';
import type { MarkdownArtifact } from '@/types';

const props = defineProps<{
    artifact: MarkdownArtifact;
}>();

const html = computed(() => renderMarkdown(props.artifact.data.body));
</script>

<template>
    <!-- eslint-disable-next-line vue/no-v-html -- renderMarkdown escapes input -->
    <article class="clara-prose max-w-none" v-html="html" />
</template>
