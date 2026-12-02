<script setup lang="ts">
import { computed, ref } from 'vue';
import type { TableArtifact } from '@/types';

const props = defineProps<{
    artifact: TableArtifact;
}>();

const MAX_RENDERED_ROWS = 500;

type Cell = string | number | null;

const sortColumn = ref<number | null>(null);
const sortDirection = ref<'asc' | 'desc'>('asc');

const columns = computed(() => props.artifact.data.columns);

const numericColumns = computed<boolean[]>(() =>
    columns.value.map((_, columnIndex) =>
        props.artifact.data.rows.every((row) => {
            const cell = row[columnIndex];
            return cell === null || cell === '' || typeof cell === 'number';
        }),
    ),
);

const sortedRows = computed<Cell[][]>(() => {
    const rows = [...props.artifact.data.rows];
    const columnIndex = sortColumn.value;
    if (columnIndex === null) {
        return rows;
    }
    const direction = sortDirection.value === 'asc' ? 1 : -1;
    return rows.sort((a, b) => {
        const left = a[columnIndex];
        const right = b[columnIndex];
        if (left === right) {
            return 0;
        }
        if (left === null) {
            return 1;
        }
        if (right === null) {
            return -1;
        }
        if (typeof left === 'number' && typeof right === 'number') {
            return (left - right) * direction;
        }
        return (
            String(left).localeCompare(String(right), undefined, {
                numeric: true,
            }) * direction
        );
    });
});

const visibleRows = computed(() =>
    sortedRows.value.slice(0, MAX_RENDERED_ROWS),
);

function toggleSort(columnIndex: number): void {
    if (sortColumn.value === columnIndex) {
        sortDirection.value = sortDirection.value === 'asc' ? 'desc' : 'asc';
        return;
    }
    sortColumn.value = columnIndex;
    sortDirection.value = 'asc';
}

function formatCell(cell: Cell): string {
    if (cell === null || cell === '') {
        return '—';
    }
    if (typeof cell === 'number') {
        return new Intl.NumberFormat(undefined, {
            maximumFractionDigits: 4,
        }).format(cell);
    }
    return cell;
}
</script>

<template>
    <div class="space-y-2">
        <div
            class="max-h-[60vh] overflow-auto rounded-xl border border-zinc-800/80 bg-zinc-950/40"
        >
            <table class="w-full border-collapse font-mono text-xs">
                <thead class="sticky top-0 z-10 bg-zinc-900/95 backdrop-blur">
                    <tr>
                        <th
                            v-for="(column, columnIndex) in columns"
                            :key="column + columnIndex"
                            scope="col"
                            class="border-b border-zinc-800 px-3 py-2 font-semibold whitespace-nowrap text-zinc-300"
                            :class="
                                numericColumns[columnIndex]
                                    ? 'text-right'
                                    : 'text-left'
                            "
                            :aria-sort="
                                sortColumn === columnIndex
                                    ? sortDirection === 'asc'
                                        ? 'ascending'
                                        : 'descending'
                                    : 'none'
                            "
                        >
                            <button
                                type="button"
                                class="inline-flex cursor-pointer items-center gap-1 hover:text-cyan-300"
                                @click="toggleSort(columnIndex)"
                            >
                                {{ column }}
                                <span
                                    class="text-[9px]"
                                    :class="
                                        sortColumn === columnIndex
                                            ? 'text-cyan-400'
                                            : 'text-zinc-600'
                                    "
                                    >{{
                                        sortColumn === columnIndex &&
                                        sortDirection === 'desc'
                                            ? '▼'
                                            : '▲'
                                    }}</span
                                >
                            </button>
                        </th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="(row, rowIndex) in visibleRows"
                        :key="rowIndex"
                        class="border-b border-zinc-900 transition-colors last:border-b-0 hover:bg-zinc-800/40"
                    >
                        <td
                            v-for="(cell, cellIndex) in row"
                            :key="cellIndex"
                            class="px-3 py-1.5 whitespace-nowrap"
                            :class="[
                                numericColumns[cellIndex]
                                    ? 'text-right tabular-nums'
                                    : 'text-left',
                                cell === null || cell === ''
                                    ? 'text-zinc-600'
                                    : 'text-zinc-200',
                            ]"
                        >
                            {{ formatCell(cell) }}
                        </td>
                    </tr>
                    <tr v-if="visibleRows.length === 0">
                        <td
                            :colspan="Math.max(1, columns.length)"
                            class="px-3 py-6 text-center text-zinc-500"
                        >
                            No rows to show.
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
        <p class="font-mono text-[11px] text-zinc-500">
            {{ artifact.data.rows.length.toLocaleString() }} rows ·
            {{ columns.length }} columns
            <span v-if="artifact.data.rows.length > MAX_RENDERED_ROWS">
                · showing first {{ MAX_RENDERED_ROWS }}
            </span>
        </p>
    </div>
</template>
