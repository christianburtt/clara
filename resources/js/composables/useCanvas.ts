import { computed, ref } from 'vue';
import type { Artifact } from '@/types';

/**
 * State for the side canvas: which artifacts are open as tabs and which
 * one is focused. Artifacts are referenced by id so updates pushed from
 * the server (artifact.updated) flow straight through.
 */
export function useCanvas(allArtifacts: () => Artifact[]) {
    const openArtifactIds = ref<string[]>([]);
    const activeArtifactId = ref<string | null>(null);
    const isOpen = ref(false);
    const isExpanded = ref(false);

    const openArtifacts = computed<Artifact[]>(() => {
        const byId = new Map(allArtifacts().map((a) => [a.id, a]));
        return openArtifactIds.value
            .map((id) => byId.get(id))
            .filter((artifact): artifact is Artifact => Boolean(artifact));
    });

    const activeArtifact = computed<Artifact | null>(
        () =>
            openArtifacts.value.find(
                (artifact) => artifact.id === activeArtifactId.value,
            ) ?? null,
    );

    function open(artifact: Artifact): void {
        if (!openArtifactIds.value.includes(artifact.id)) {
            openArtifactIds.value.push(artifact.id);
        }
        activeArtifactId.value = artifact.id;
        isOpen.value = true;
    }

    function focus(artifactId: string): void {
        activeArtifactId.value = artifactId;
    }

    function closeTab(artifactId: string): void {
        const index = openArtifactIds.value.indexOf(artifactId);
        if (index === -1) {
            return;
        }

        openArtifactIds.value.splice(index, 1);

        if (activeArtifactId.value === artifactId) {
            activeArtifactId.value =
                openArtifactIds.value[Math.max(0, index - 1)] ?? null;
        }

        if (openArtifactIds.value.length === 0) {
            close();
        }
    }

    function close(): void {
        isOpen.value = false;
        isExpanded.value = false;
    }

    function toggle(): void {
        if (isOpen.value) {
            close();
            return;
        }
        isOpen.value = true;
    }

    function toggleExpanded(): void {
        isExpanded.value = !isExpanded.value;
    }

    return {
        isOpen,
        isExpanded,
        openArtifacts,
        activeArtifact,
        activeArtifactId,
        open,
        focus,
        closeTab,
        close,
        toggle,
        toggleExpanded,
    };
}
