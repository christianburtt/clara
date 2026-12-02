<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import type { ChartArtifact } from '@/types';
import TableView from './TableArtifact.vue';

const props = withDefaults(
    defineProps<{
        artifact: ChartArtifact;
        height?: number;
    }>(),
    { height: 340 },
);

/**
 * Categorical series colors, stepped for a dark surface. Assigned in fixed
 * order by series index (never cycled); series past 8 should be folded into
 * "Other" by the agent before they reach the canvas.
 */
const SERIES_COLORS = [
    '#3987e5',
    '#d95926',
    '#199e70',
    '#c98500',
    '#d55181',
    '#0ca30c',
    '#9085e9',
    '#e66767',
];

const MARGIN = { top: 16, right: 16, bottom: 40, left: 52 };
const DIRECT_LABEL_WIDTH = 72;

const container = ref<HTMLDivElement | null>(null);
const width = ref(640);
const hoveredIndex = ref<number | null>(null);
const view = ref<'chart' | 'table'>('chart');

let resizeObserver: ResizeObserver | null = null;

onMounted(() => {
    if (!container.value) {
        return;
    }
    width.value = container.value.clientWidth || width.value;
    resizeObserver = new ResizeObserver(([entry]) => {
        width.value = Math.max(240, entry.contentRect.width);
    });
    resizeObserver.observe(container.value);
});

onBeforeUnmount(() => resizeObserver?.disconnect());

const chart = computed(() => props.artifact.data);
const labels = computed(() => chart.value.labels);
const series = computed(() =>
    chart.value.series.slice(0, SERIES_COLORS.length).map((s, index) => ({
        ...s,
        color: SERIES_COLORS[index],
    })),
);

const hasLegend = computed(() => series.value.length >= 2);
const hasDirectLabels = computed(
    () =>
        chart.value.kind === 'line' &&
        series.value.length >= 2 &&
        series.value.length <= 4,
);

const rightMargin = computed(() =>
    hasDirectLabels.value ? MARGIN.right + DIRECT_LABEL_WIDTH : MARGIN.right,
);
const innerWidth = computed(() =>
    Math.max(80, width.value - MARGIN.left - rightMargin.value),
);
const innerHeight = computed(() => props.height - MARGIN.top - MARGIN.bottom);

function niceStep(range: number, targetTicks: number): number {
    const rough = range / targetTicks;
    const magnitude = Math.pow(10, Math.floor(Math.log10(rough)));
    const residual = rough / magnitude;
    const nice = residual >= 5 ? 10 : residual >= 2 ? 5 : residual >= 1 ? 2 : 1;
    return nice * magnitude;
}

const yDomain = computed(() => {
    const values = series.value
        .flatMap((s) => s.values)
        .filter(
            (v): v is number => typeof v === 'number' && Number.isFinite(v),
        );
    const dataMax = values.length ? Math.max(...values) : 1;
    const dataMin = values.length ? Math.min(...values) : 0;
    const min = Math.min(0, dataMin);
    const max = dataMax <= min ? min + 1 : dataMax;
    const step = niceStep(max - min, 5);
    return {
        min: Math.floor(min / step) * step,
        max: Math.ceil(max / step) * step,
        step,
    };
});

const yTicks = computed(() => {
    const ticks: number[] = [];
    const { min, max, step } = yDomain.value;
    for (let v = min; v <= max + step / 2; v += step) {
        ticks.push(Number(v.toFixed(10)));
    }
    return ticks;
});

function yScale(value: number): number {
    const { min, max } = yDomain.value;
    return (
        innerHeight.value - ((value - min) / (max - min)) * innerHeight.value
    );
}

const bandWidth = computed(
    () => innerWidth.value / Math.max(1, labels.value.length),
);

/** Center x of a category (bar groups and line points share this). */
function xCenter(index: number): number {
    if (chart.value.kind === 'line') {
        const count = labels.value.length;
        return count <= 1
            ? innerWidth.value / 2
            : (index / (count - 1)) * innerWidth.value;
    }
    return bandWidth.value * index + bandWidth.value / 2;
}

const xLabelStride = computed(() => {
    const maxLabels = Math.max(2, Math.floor(innerWidth.value / 64));
    return Math.max(1, Math.ceil(labels.value.length / maxLabels));
});

function formatNumber(value: number | null | undefined): string {
    if (value === null || value === undefined) {
        return '—';
    }
    return new Intl.NumberFormat(undefined, {
        notation: Math.abs(value) >= 10_000 ? 'compact' : 'standard',
        maximumFractionDigits: 2,
    }).format(value);
}

/** Bars: grouped, 2px surface gap between neighbours, 4px rounded data-end. */
const bars = computed(() => {
    if (chart.value.kind !== 'bar') {
        return [];
    }
    const count = series.value.length;
    const gap = 2;
    const groupWidth = bandWidth.value * 0.72;
    const barWidth = Math.max(2, (groupWidth - gap * (count - 1)) / count);
    const zeroY = yScale(Math.max(0, yDomain.value.min));

    return labels.value.flatMap((_, labelIndex) =>
        series.value.map((s, seriesIndex) => {
            const value = s.values[labelIndex] ?? null;
            const x =
                xCenter(labelIndex) -
                groupWidth / 2 +
                seriesIndex * (barWidth + gap);
            const y = value === null ? zeroY : yScale(value);
            const top = Math.min(y, zeroY);
            const barHeight = Math.abs(zeroY - y);
            const radius = Math.min(4, barWidth / 2, barHeight);
            const isNegative = value !== null && value < 0;

            const path = isNegative
                ? `M${x},${top} h${barWidth} v${barHeight - radius} q0,${radius} ${-radius},${radius} h${-(barWidth - 2 * radius)} q${-radius},0 ${-radius},${-radius} Z`
                : `M${x},${top + barHeight} v${-(barHeight - radius)} q0,${-radius} ${radius},${-radius} h${barWidth - 2 * radius} q${radius},0 ${radius},${radius} v${barHeight - radius} Z`;

            return {
                key: `${labelIndex}-${seriesIndex}`,
                labelIndex,
                path,
                color: s.color,
                isEmpty: value === null || barHeight === 0,
            };
        }),
    );
});

const lines = computed(() => {
    if (chart.value.kind !== 'line') {
        return [];
    }
    return series.value.map((s) => {
        let d = '';
        let penDown = false;
        const points: Array<{ x: number; y: number; index: number }> = [];

        s.values.forEach((value, index) => {
            if (value === null || value === undefined) {
                penDown = false;
                return;
            }
            const x = xCenter(index);
            const y = yScale(value);
            points.push({ x, y, index });
            d += `${penDown ? 'L' : 'M'}${x},${y} `;
            penDown = true;
        });

        return { name: s.name, color: s.color, d: d.trim(), points };
    });
});

/** End-of-line labels, nudged apart so they don't collide. */
const directLabels = computed(() => {
    if (!hasDirectLabels.value) {
        return [];
    }
    const placed = lines.value
        .map((line) => {
            const last = line.points[line.points.length - 1];
            return last
                ? { name: line.name, color: line.color, x: last.x, y: last.y }
                : null;
        })
        .filter(
            (l): l is { name: string; color: string; x: number; y: number } =>
                l !== null,
        )
        .sort((a, b) => a.y - b.y);

    const minGap = 14;
    for (let i = 1; i < placed.length; i++) {
        if (placed[i].y - placed[i - 1].y < minGap) {
            placed[i].y = placed[i - 1].y + minGap;
        }
    }
    return placed;
});

function onPointerMove(event: PointerEvent): void {
    const svg = event.currentTarget as SVGElement;
    const rect = svg.getBoundingClientRect();
    const x = event.clientX - rect.left - MARGIN.left;
    const count = labels.value.length;
    if (count === 0) {
        return;
    }

    let index: number;
    if (chart.value.kind === 'line') {
        index =
            count <= 1 ? 0 : Math.round((x / innerWidth.value) * (count - 1));
    } else {
        index = Math.floor(x / bandWidth.value);
    }
    hoveredIndex.value = index >= 0 && index < count ? index : null;
}

const tooltip = computed(() => {
    if (hoveredIndex.value === null) {
        return null;
    }
    const index = hoveredIndex.value;
    const left = MARGIN.left + xCenter(index);
    return {
        label: labels.value[index],
        left,
        alignRight: left > width.value / 2,
        rows: series.value.map((s) => ({
            name: s.name,
            color: s.color,
            value: formatNumber(s.values[index]),
        })),
    };
});

const tableData = computed(() => ({
    columns: [
        chart.value.x_label || 'Label',
        ...series.value.map((s) => s.name),
    ],
    rows: labels.value.map((label, index) => [
        label,
        ...series.value.map((s) => s.values[index] ?? null),
    ]),
}));

const summary = computed(
    () =>
        `${chart.value.kind === 'bar' ? 'Bar' : 'Line'} chart of ${series.value
            .map((s) => s.name)
            .join(
                ', ',
            )} across ${labels.value.length} ${chart.value.x_label?.toLowerCase() || 'points'}.`,
);
</script>

<template>
    <div class="space-y-4">
        <!-- Legend + view switch -->
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div
                v-if="hasLegend"
                class="flex flex-wrap items-center gap-x-4 gap-y-1.5 font-mono text-xs text-zinc-300"
            >
                <span
                    v-for="s in series"
                    :key="s.name"
                    class="flex items-center gap-1.5"
                >
                    <span
                        class="h-2.5 w-2.5 rounded-sm"
                        :style="{ backgroundColor: s.color }"
                    />
                    {{ s.name }}
                </span>
            </div>
            <span v-else />

            <div
                class="flex rounded-lg border border-zinc-800 bg-zinc-950/60 p-0.5 font-mono text-[11px]"
                role="tablist"
            >
                <button
                    v-for="option in ['chart', 'table'] as const"
                    :key="option"
                    type="button"
                    role="tab"
                    :aria-selected="view === option"
                    class="cursor-pointer rounded-md px-2.5 py-1 capitalize transition"
                    :class="
                        view === option
                            ? 'bg-zinc-800 text-zinc-100'
                            : 'text-zinc-500 hover:text-zinc-300'
                    "
                    @click="view = option"
                >
                    {{ option === 'table' ? 'Data' : 'Chart' }}
                </button>
            </div>
        </div>

        <div v-show="view === 'chart'" ref="container" class="relative w-full">
            <svg
                :width="width"
                :height="height"
                role="img"
                :aria-label="summary"
                class="block touch-none overflow-visible select-none"
                @pointermove="onPointerMove"
                @pointerleave="hoveredIndex = null"
            >
                <g :transform="`translate(${MARGIN.left},${MARGIN.top})`">
                    <!-- Gridlines + y axis labels -->
                    <g>
                        <g v-for="tick in yTicks" :key="tick">
                            <line
                                :x1="0"
                                :x2="innerWidth"
                                :y1="yScale(tick)"
                                :y2="yScale(tick)"
                                :stroke="tick === 0 ? '#3f3f46' : '#27272a'"
                                stroke-width="1"
                            />
                            <text
                                :x="-10"
                                :y="yScale(tick)"
                                text-anchor="end"
                                dominant-baseline="middle"
                                class="fill-zinc-500 font-mono text-[10px]"
                            >
                                {{ formatNumber(tick) }}
                            </text>
                        </g>
                    </g>

                    <!-- X labels -->
                    <g>
                        <text
                            v-for="(label, index) in labels"
                            v-show="index % xLabelStride === 0"
                            :key="label + index"
                            :x="xCenter(index)"
                            :y="innerHeight + 18"
                            text-anchor="middle"
                            class="fill-zinc-500 font-mono text-[10px]"
                        >
                            {{ label }}
                        </text>
                    </g>

                    <!-- Hover band / crosshair -->
                    <rect
                        v-if="hoveredIndex !== null && chart.kind === 'bar'"
                        :x="bandWidth * hoveredIndex"
                        :y="0"
                        :width="bandWidth"
                        :height="innerHeight"
                        class="fill-zinc-100/4"
                    />
                    <line
                        v-if="hoveredIndex !== null && chart.kind === 'line'"
                        :x1="xCenter(hoveredIndex)"
                        :x2="xCenter(hoveredIndex)"
                        :y1="0"
                        :y2="innerHeight"
                        stroke="#52525b"
                        stroke-width="1"
                        stroke-dasharray="3 3"
                    />

                    <!-- Bars -->
                    <g v-if="chart.kind === 'bar'">
                        <path
                            v-for="bar in bars"
                            v-show="!bar.isEmpty"
                            :key="bar.key"
                            :d="bar.path"
                            :fill="bar.color"
                            :opacity="
                                hoveredIndex === null ||
                                hoveredIndex === bar.labelIndex
                                    ? 1
                                    : 0.45
                            "
                            class="transition-opacity duration-150"
                        />
                    </g>

                    <!-- Lines -->
                    <g v-else>
                        <g v-for="line in lines" :key="line.name">
                            <path
                                :d="line.d"
                                fill="none"
                                :stroke="line.color"
                                stroke-width="2"
                                stroke-linejoin="round"
                                stroke-linecap="round"
                            />
                            <circle
                                v-for="point in line.points"
                                v-show="hoveredIndex === point.index"
                                :key="point.index"
                                :cx="point.x"
                                :cy="point.y"
                                r="4.5"
                                :fill="line.color"
                                stroke="#18181b"
                                stroke-width="2"
                            />
                        </g>
                        <text
                            v-for="label in directLabels"
                            :key="label.name"
                            :x="label.x + 8"
                            :y="label.y"
                            dominant-baseline="middle"
                            class="fill-zinc-300 font-mono text-[10px]"
                        >
                            {{ label.name }}
                        </text>
                    </g>

                    <!-- Axis titles -->
                    <text
                        v-if="chart.x_label"
                        :x="innerWidth / 2"
                        :y="innerHeight + 36"
                        text-anchor="middle"
                        class="fill-zinc-500 font-mono text-[10px] tracking-wider uppercase"
                    >
                        {{ chart.x_label }}
                    </text>
                </g>
            </svg>

            <span
                v-if="chart.y_label"
                class="pointer-events-none absolute top-0 left-0 font-mono text-[10px] tracking-wider text-zinc-500 uppercase"
            >
                {{ chart.y_label }}
            </span>

            <!-- Tooltip -->
            <div
                v-if="tooltip"
                class="pointer-events-none absolute top-2 z-10 min-w-36 rounded-lg border border-zinc-700/80 bg-zinc-950/95 px-3 py-2 font-mono text-xs shadow-xl backdrop-blur"
                :style="
                    tooltip.alignRight
                        ? { right: `${width - tooltip.left + 12}px` }
                        : { left: `${tooltip.left + 12}px` }
                "
            >
                <p
                    class="mb-1 text-[10px] tracking-wider text-zinc-400 uppercase"
                >
                    {{ tooltip.label }}
                </p>
                <div
                    v-for="row in tooltip.rows"
                    :key="row.name"
                    class="flex items-center justify-between gap-4"
                >
                    <span class="flex items-center gap-1.5 text-zinc-300">
                        <span
                            class="h-2 w-2 rounded-sm"
                            :style="{ backgroundColor: row.color }"
                        />
                        {{ row.name }}
                    </span>
                    <span class="font-semibold text-zinc-100 tabular-nums">{{
                        row.value
                    }}</span>
                </div>
            </div>
        </div>

        <TableView
            v-if="view === 'table'"
            :artifact="{
                id: `${artifact.id}-data`,
                type: 'table',
                title: artifact.title,
                data: tableData,
            }"
        />
    </div>
</template>
