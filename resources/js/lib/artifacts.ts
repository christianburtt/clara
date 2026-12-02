import type { Artifact, ArtifactType } from '@/types';

export const artifactTypeLabels: Record<ArtifactType, string> = {
    chart: 'Chart',
    table: 'Table',
    markdown: 'Report',
};

/** Flatten any tabular-ish artifact into rows for CSV export. */
export function artifactToRows(
    artifact: Artifact,
): Array<Array<string | number | null>> | null {
    switch (artifact.type) {
        case 'table':
            return [artifact.data.columns, ...artifact.data.rows];
        case 'chart':
            return [
                [
                    artifact.data.x_label || 'Label',
                    ...artifact.data.series.map((s) => s.name),
                ],
                ...artifact.data.labels.map((label, index) => [
                    label,
                    ...artifact.data.series.map((s) => s.values[index] ?? null),
                ]),
            ];
        default:
            return null;
    }
}

function toCsv(rows: Array<Array<string | number | null>>): string {
    return rows
        .map((row) =>
            row
                .map((cell) => {
                    const value = cell === null ? '' : String(cell);
                    return /[",\n]/.test(value)
                        ? `"${value.replace(/"/g, '""')}"`
                        : value;
                })
                .join(','),
        )
        .join('\n');
}

function slugify(value: string): string {
    return (
        value
            .toLowerCase()
            .replace(/[^a-z0-9]+/g, '-')
            .replace(/^-|-$/g, '') || 'artifact'
    );
}

function downloadBlob(blob: Blob, filename: string): void {
    const url = URL.createObjectURL(blob);
    const link = document.createElement('a');
    link.href = url;
    link.download = filename;
    link.click();
    URL.revokeObjectURL(url);
}

/** Whether the canvas can offer a download for this artifact. */
export function isDownloadable(artifact: Artifact): boolean {
    return artifact.type === 'markdown' || artifactToRows(artifact) !== null;
}

export function downloadArtifact(artifact: Artifact): void {
    const name = slugify(artifact.title);

    if (artifact.type === 'markdown') {
        downloadBlob(
            new Blob([artifact.data.body], { type: 'text/markdown' }),
            `${name}.md`,
        );
        return;
    }

    const rows = artifactToRows(artifact);
    if (rows) {
        downloadBlob(
            new Blob([toCsv(rows)], { type: 'text/csv' }),
            `${name}.csv`,
        );
    }
}
