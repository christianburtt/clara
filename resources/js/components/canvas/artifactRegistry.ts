import type { Component } from 'vue';
import type { ArtifactType } from '@/types';
import ChartArtifact from './artifacts/ChartArtifact.vue';
import MarkdownArtifact from './artifacts/MarkdownArtifact.vue';
import TableArtifact from './artifacts/TableArtifact.vue';
import UnsupportedArtifact from './artifacts/UnsupportedArtifact.vue';

/**
 * Maps an artifact `type` to the component that renders it on the canvas.
 * To support a new artifact kind (map, pivot, code, SQL, image…):
 *   1. add its shape to the Artifact union in resources/js/types/chat.ts
 *   2. build a component that accepts an `artifact` prop
 *   3. register it here
 */
const registry: Record<ArtifactType, Component> = {
    chart: ChartArtifact,
    table: TableArtifact,
    markdown: MarkdownArtifact,
};

export function resolveArtifactComponent(type: string): Component {
    return registry[type as ArtifactType] ?? UnsupportedArtifact;
}
