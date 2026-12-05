<script setup lang="ts">
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { show as chatShowAction } from '@/actions/App/Http/Controllers/ChatController';
import { store as uploadStoreAction } from '@/actions/App/Http/Controllers/FileUploadController';
import type { UploadedFileData } from '@/types';

interface PageProps {
    uploaded_file?: UploadedFileData | null;
    flash?: {
        success?: string | null;
        error?: string | null;
        uploaded_file?: UploadedFileData | null;
    };
    [key: string]: unknown;
}

const page = usePage<PageProps>();

// Reactive state
const fileInput = ref<HTMLInputElement | null>(null);
const isDragging = ref(false);
const clientError = ref<string | null>(null);
const selectedFile = ref<File | null>(null);

// Inertia form
const form = useForm<{ file: File | null }>({
    file: null,
});

// Stored file from server props or flash
const storedFile = computed<UploadedFileData | null>(() => {
    return page.props.uploaded_file ?? page.props.flash?.uploaded_file ?? null;
});

// Allowed file extensions and MIME types
const allowedExtensions = ['csv', 'xlsx', 'xls'];
const allowedMimeTypes = [
    'text/csv',
    'application/vnd.ms-excel',
    'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
];

function triggerFileInput(): void {
    clientError.value = null;
    fileInput.value?.click();
}

function validateFile(file: File): boolean {
    clientError.value = null;
    const extension = file.name.split('.').pop()?.toLowerCase() ?? '';

    const isExtensionValid = allowedExtensions.includes(extension);
    const isMimeValid = !file.type || allowedMimeTypes.includes(file.type);

    if (!isExtensionValid && !isMimeValid) {
        clientError.value =
            'Invalid file type. Please upload a .csv or .xlsx file.';
        return false;
    }

    // 50MB limit
    if (file.size > 50 * 1024 * 1024) {
        clientError.value = 'File size exceeds the 50MB limit.';
        return false;
    }

    return true;
}

function handleFileSelection(file: File): void {
    if (!validateFile(file)) {
        selectedFile.value = null;
        form.file = null;
        return;
    }

    selectedFile.value = file;
    form.file = file;
    form.clearErrors();
}

function onFileChange(event: Event): void {
    const input = event.target as HTMLInputElement;
    if (input.files && input.files[0]) {
        handleFileSelection(input.files[0]);
    }
}

function onDragOver(event: DragEvent): void {
    event.preventDefault();
    isDragging.value = true;
}

function onDragLeave(event: DragEvent): void {
    event.preventDefault();
    isDragging.value = false;
}

function onDrop(event: DragEvent): void {
    event.preventDefault();
    isDragging.value = false;

    if (event.dataTransfer?.files && event.dataTransfer.files[0]) {
        handleFileSelection(event.dataTransfer.files[0]);
    }
}

function submitUpload(): void {
    if (!form.file) {
        clientError.value = 'Please select a file first.';
        return;
    }

    clientError.value = null;

    form.post(uploadStoreAction.url(), {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => {
            selectedFile.value = null;
            form.reset();
            if (fileInput.value) {
                fileInput.value.value = '';
            }
        },
        onError: (errors) => {
            if (errors.file) {
                clientError.value = errors.file;
            }
        },
    });
}

function resetSelection(): void {
    selectedFile.value = null;
    form.reset();
    form.clearErrors();
    clientError.value = null;
    if (fileInput.value) {
        fileInput.value.value = '';
    }
}

function formatBytes(bytes: number): string {
    if (bytes === 0) return '0 B';
    const k = 1024;
    const sizes = ['B', 'KB', 'MB', 'GB'];
    const i = Math.floor(Math.log(bytes) / Math.log(k));
    return `${parseFloat((bytes / Math.pow(k, i)).toFixed(1))} ${sizes[i]}`;
}

function formatDate(isoString: string): string {
    try {
        const date = new Date(isoString);
        return date.toLocaleTimeString([], {
            hour: '2-digit',
            minute: '2-digit',
            second: '2-digit',
        });
    } catch {
        return isoString;
    }
}
</script>

<template>
    <Head title="Clara T. — Data Analysis Agent">
        <meta
            name="description"
            content="Meet Clara T., an autonomous data analysis agent for CSV and Excel files."
        />
    </Head>

    <div
        class="relative flex min-h-screen flex-col justify-between overflow-x-hidden bg-[#07080a] font-sans text-zinc-100 selection:bg-cyan-500/20 selection:text-cyan-200"
    >
        <!-- Ambient Glowing Background Accents -->
        <div
            class="pointer-events-none absolute -top-40 left-1/2 h-130 w-225 -translate-x-1/2 rounded-full bg-linear-to-b from-cyan-600/15 via-indigo-600/10 to-transparent opacity-75 blur-3xl"
        />
        <div
            class="pointer-events-none absolute top-1/3 -left-32 h-95 w-95 rounded-full bg-emerald-500/10 blur-3xl"
        />
        <div
            class="pointer-events-none absolute top-1/2 -right-32 h-105 w-105 rounded-full bg-indigo-500/10 blur-3xl"
        />

        <!-- Top Navigation / Header -->
        <header
            class="relative z-10 w-full border-b border-zinc-900/80 bg-zinc-950/60 backdrop-blur-md"
        >
            <div
                class="mx-auto flex max-w-5xl items-center justify-between px-6 py-4"
            >
                <div class="flex items-center gap-3">
                    <!-- Clara T. Bot Icon -->
                    <div
                        class="relative flex h-10 w-10 items-center justify-center rounded-xl border border-cyan-500/40 bg-linear-to-br from-cyan-500/20 to-indigo-500/20 shadow-inner shadow-cyan-500/20"
                    >
                        <img
                            src="clara.jpeg"
                            class="rounded-xl"
                            alt="clara-headshot"
                        />
                        <span
                            class="absolute -right-0.5 -bottom-0.5 flex h-3 w-3"
                        >
                            <span
                                class="absolute inline-flex h-full w-full animate-ping rounded-full bg-emerald-400 opacity-75"
                            />
                            <span
                                class="relative inline-flex h-3 w-3 rounded-full border-2 border-zinc-950 bg-emerald-500"
                            />
                        </span>
                    </div>

                    <div>
                        <div class="flex items-center gap-2">
                            <span
                                class="font-mono text-sm font-semibold tracking-wider text-zinc-100 uppercase"
                                >Clara T.</span
                            >
                            <span
                                class="rounded border border-cyan-800/60 bg-cyan-950/80 px-1.5 py-0.5 font-mono text-[10px] text-cyan-300"
                                >AI AGENT</span
                            >
                        </div>
                        <p class="font-mono text-xs text-zinc-400">
                            Data Analysis &amp; Conversations
                        </p>
                    </div>
                </div>

                <div class="flex items-center gap-3 font-mono text-xs">
                    <div
                        class="hidden items-center gap-2 rounded-full border border-zinc-800/80 bg-zinc-900/60 px-3 py-1 text-zinc-400 sm:flex"
                    >
                        <span class="h-1.5 w-1.5 rounded-full bg-emerald-400" />
                        <span>Ready for datasets</span>
                    </div>
                </div>
            </div>
        </header>

        <!-- Main Content Area -->
        <main
            class="relative z-10 mx-auto flex w-full max-w-4xl grow flex-col justify-center px-6 py-12 md:py-16"
        >
            <!-- Clara T.'s Speech / Welcome Card -->
            <div
                class="relative mb-8 rounded-2xl border border-zinc-800/80 bg-zinc-900/50 p-6 shadow-2xl backdrop-blur-xl md:p-8"
            >
                <!-- Glowing corner highlight -->
                <div
                    class="absolute -top-px right-8 left-8 h-px bg-linear-to-r from-transparent via-cyan-400/50 to-transparent"
                />

                <div
                    class="flex flex-col items-start gap-5 md:flex-row md:items-center"
                >
                    <!-- Clara T. Avatar -->
                    <div class="relative shrink-0">
                        <div
                            class="flex h-14 w-14 items-center justify-center rounded-2xl border border-cyan-400/40 bg-linear-to-br from-cyan-500/20 via-indigo-500/20 to-purple-500/20 shadow-lg shadow-cyan-950/50"
                        >
                            <img
                                src="clara.jpeg"
                                class="rounded-xl"
                                alt="clara-headshot"
                            />
                        </div>
                        <span
                            class="absolute -top-1 -right-1 flex h-4 w-4 items-center justify-center rounded-full bg-cyan-400 text-[9px] font-bold text-zinc-950"
                        >
                            ✨
                        </span>
                    </div>

                    <!-- Bot Message Content -->
                    <div class="grow space-y-2">
                        <div class="flex items-center gap-2">
                            <span
                                class="font-mono text-xs font-semibold tracking-wider text-cyan-400 uppercase"
                                >Clara T.</span
                            >
                            <span class="font-mono text-xs text-zinc-400"
                                >• Just now</span
                            >
                        </div>

                        <!-- Clara T.'s exact greeting in Google Font Noto/Novo Serif -->
                        <h1
                            class="font-serif text-2xl leading-snug font-normal tracking-normal text-zinc-100 sm:text-3xl"
                        >
                            Thanks for coming. Upload a csv or xlsx file to get
                            started
                        </h1>

                        <p
                            class="pt-1 font-mono text-xs leading-relaxed text-zinc-400 sm:text-sm"
                        >
                            Once your file is uploaded, I'll store it securely
                            so we can parse, normalize, and start having deep
                            data conversations.
                        </p>
                    </div>
                </div>
            </div>

            <!-- Stored File Banner (When file has been stored on server) -->
            <transition
                enter-active-class="transition duration-300 ease-out"
                enter-from-class="transform -translate-y-2 opacity-0"
                enter-to-class="transform translate-y-0 opacity-100"
                leave-active-class="transition duration-200 ease-in"
                leave-from-class="transform translate-y-0 opacity-100"
                leave-to-class="transform -translate-y-2 opacity-0"
            >
                <div
                    v-if="storedFile"
                    class="mb-8 overflow-hidden rounded-2xl border border-emerald-500/40 bg-emerald-950/20 p-6 backdrop-blur-xl"
                >
                    <div class="flex items-start justify-between gap-4">
                        <div class="flex items-start gap-4">
                            <div
                                class="flex h-12 w-12 shrink-0 items-center justify-center rounded-xl border border-emerald-500/40 bg-emerald-500/20 text-emerald-400"
                            >
                                <svg
                                    class="h-6 w-6"
                                    viewBox="0 0 24 24"
                                    fill="none"
                                    stroke="currentColor"
                                    stroke-width="2"
                                    stroke-linecap="round"
                                    stroke-linejoin="round"
                                >
                                    <path d="M20 6 9 17l-5-5" />
                                </svg>
                            </div>

                            <div class="space-y-1">
                                <div class="flex items-center gap-2">
                                    <span
                                        class="rounded border border-emerald-700/60 bg-emerald-900/60 px-2 py-0.5 font-mono text-[11px] font-semibold tracking-wide text-emerald-300 uppercase"
                                    >
                                        File Stored on Server
                                    </span>
                                    <span
                                        class="font-mono text-xs text-zinc-400"
                                        >{{
                                            formatDate(storedFile.uploaded_at)
                                        }}</span
                                    >
                                </div>

                                <p class="font-serif text-lg text-emerald-100">
                                    Clara T. received
                                    <span
                                        class="font-mono font-semibold underline decoration-emerald-500/40 underline-offset-4"
                                        >{{ storedFile.original_name }}</span
                                    >
                                </p>

                                <div
                                    class="grid grid-cols-1 gap-2 pt-2 font-mono text-xs text-zinc-300 sm:grid-cols-3"
                                >
                                    <div
                                        class="rounded-lg border border-zinc-800/80 bg-zinc-900/70 px-3 py-1.5"
                                    >
                                        <span
                                            class="block text-[10px] text-zinc-400 uppercase"
                                            >Size:</span
                                        >
                                        <span class="font-semibold">{{
                                            formatBytes(storedFile.size)
                                        }}</span>
                                    </div>
                                    <div
                                        class="rounded-lg border border-zinc-800/80 bg-zinc-900/70 px-3 py-1.5"
                                    >
                                        <span
                                            class="block text-[10px] text-zinc-400 uppercase"
                                            >Format:</span
                                        >
                                        <span class="font-semibold uppercase">{{
                                            storedFile.extension
                                        }}</span>
                                    </div>
                                    <div
                                        class="truncate rounded-lg border border-zinc-800/80 bg-zinc-900/70 px-3 py-1.5"
                                    >
                                        <span
                                            class="block text-[10px] text-zinc-400 uppercase"
                                            >Stored Path:</span
                                        >
                                        <span
                                            class="block truncate text-zinc-300"
                                            :title="storedFile.path"
                                            >{{ storedFile.path }}</span
                                        >
                                    </div>
                                </div>

                                <p
                                    class="flex items-center gap-1.5 pt-2 font-mono text-xs text-emerald-400/90"
                                >
                                    <svg
                                        class="h-4 w-4 shrink-0"
                                        viewBox="0 0 24 24"
                                        fill="none"
                                        stroke="currentColor"
                                        stroke-width="2"
                                    >
                                        <circle cx="12" cy="12" r="10" />
                                        <line x1="12" y1="16" x2="12" y2="12" />
                                        <line
                                            x1="12"
                                            y1="8"
                                            x2="12.01"
                                            y2="8"
                                        />
                                    </svg>
                                    <span
                                        >Dataset ready for backend parsing and
                                        conversation pipelines.</span
                                    >
                                </p>
                            </div>
                        </div>

                        <div class="flex shrink-0 flex-col items-stretch gap-2">
                            <Link
                                v-if="storedFile.id"
                                :href="chatShowAction(storedFile.id)"
                                class="inline-flex items-center justify-center gap-2 rounded-lg bg-cyan-500 px-4 py-2 font-mono text-xs font-semibold text-zinc-950 shadow-lg shadow-cyan-500/25 transition hover:bg-cyan-400 active:scale-95"
                            >
                                <svg
                                    class="h-3.5 w-3.5"
                                    viewBox="0 0 24 24"
                                    fill="none"
                                    stroke="currentColor"
                                    stroke-width="2.2"
                                    stroke-linecap="round"
                                    stroke-linejoin="round"
                                >
                                    <path
                                        d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"
                                    />
                                </svg>
                                <span>Start Chat with Clara T.</span>
                            </Link>
                            <button
                                type="button"
                                @click="triggerFileInput"
                                class="rounded-lg border border-zinc-700/80 bg-zinc-800/60 px-3 py-1.5 font-mono text-xs text-zinc-200 transition hover:bg-zinc-700/60 hover:text-white"
                            >
                                Upload Another
                            </button>
                        </div>
                    </div>
                </div>
            </transition>

            <!-- Upload Area (Drag & Drop + Button) -->
            <div
                class="relative rounded-2xl border-2 border-dashed p-8 text-center transition-all duration-300 md:p-12"
                :class="[
                    isDragging
                        ? 'scale-[1.01] border-cyan-400 bg-cyan-950/20 shadow-2xl shadow-cyan-950/50'
                        : 'border-zinc-800/90 bg-zinc-900/30 shadow-xl hover:border-zinc-700 hover:bg-zinc-900/45',
                ]"
                @dragover="onDragOver"
                @dragleave="onDragLeave"
                @drop="onDrop"
            >
                <!-- Hidden native file input -->
                <input
                    ref="fileInput"
                    type="file"
                    accept=".csv,text/csv,.xlsx,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,.xls,application/vnd.ms-excel"
                    class="hidden"
                    @change="onFileChange"
                />

                <!-- When NO file is selected yet -->
                <div v-if="!selectedFile" class="space-y-6">
                    <div
                        class="mx-auto flex h-16 w-16 items-center justify-center rounded-2xl border border-zinc-700/50 bg-zinc-800/50 text-cyan-400 transition-transform duration-300 hover:scale-105"
                    >
                        <svg
                            class="h-8 w-8"
                            viewBox="0 0 24 24"
                            fill="none"
                            stroke="currentColor"
                            stroke-width="1.8"
                            stroke-linecap="round"
                            stroke-linejoin="round"
                        >
                            <path
                                d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"
                            />
                            <polyline points="17 8 12 3 7 8" />
                            <line x1="12" y1="3" x2="12" y2="15" />
                        </svg>
                    </div>

                    <div class="space-y-2">
                        <p
                            class="font-serif text-xl font-normal text-zinc-100 sm:text-2xl"
                        >
                            Drag &amp; drop your data file here
                        </p>
                        <p class="font-mono text-xs text-zinc-400 sm:text-sm">
                            or click below to browse your computer
                        </p>
                    </div>

                    <!-- Action Button to open file chooser dialog -->
                    <div
                        class="flex flex-col items-center justify-center gap-3 pt-2 sm:flex-row"
                    >
                        <button
                            type="button"
                            @click="triggerFileInput"
                            class="inline-flex cursor-pointer items-center gap-2 rounded-xl bg-cyan-500 px-6 py-3 font-mono text-sm font-semibold text-zinc-950 shadow-lg shadow-cyan-500/25 transition hover:bg-cyan-400 active:scale-95"
                        >
                            <svg
                                class="h-4 w-4"
                                viewBox="0 0 24 24"
                                fill="none"
                                stroke="currentColor"
                                stroke-width="2.2"
                                stroke-linecap="round"
                                stroke-linejoin="round"
                            >
                                <path
                                    d="M14.5 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V7.5L14.5 2z"
                                />
                                <polyline points="14 2 14 8 20 8" />
                            </svg>
                            <span>Choose CSV or XLSX File</span>
                        </button>
                    </div>

                    <!-- Supported file badges -->
                    <div
                        class="flex flex-wrap items-center justify-center gap-2 pt-4 font-mono text-xs text-zinc-400"
                    >
                        <span
                            class="flex items-center gap-1.5 rounded-md border border-zinc-800 bg-zinc-900/60 px-2.5 py-1 text-zinc-300"
                        >
                            <span class="h-2 w-2 rounded-full bg-cyan-400" />
                            <span>CSV (.csv)</span>
                        </span>
                        <span
                            class="flex items-center gap-1.5 rounded-md border border-zinc-800 bg-zinc-900/60 px-2.5 py-1 text-zinc-300"
                        >
                            <span class="h-2 w-2 rounded-full bg-emerald-400" />
                            <span>Excel (.xlsx, .xls)</span>
                        </span>
                        <span class="text-zinc-500"> • Max 50 MB </span>
                    </div>
                </div>

                <!-- When a file IS selected and ready to upload -->
                <div v-else class="space-y-6">
                    <div
                        class="mx-auto flex h-16 w-16 items-center justify-center rounded-2xl border border-cyan-500/40 bg-cyan-950/40 text-cyan-300"
                    >
                        <svg
                            class="h-8 w-8"
                            viewBox="0 0 24 24"
                            fill="none"
                            stroke="currentColor"
                            stroke-width="2"
                            stroke-linecap="round"
                            stroke-linejoin="round"
                        >
                            <path
                                d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"
                            />
                            <polyline points="14 2 14 8 20 8" />
                            <line x1="12" y1="18" x2="12" y2="12" />
                            <line x1="9" y1="15" x2="15" y2="15" />
                        </svg>
                    </div>

                    <div class="space-y-2">
                        <span
                            class="rounded border border-cyan-800/60 bg-cyan-950 px-2.5 py-1 font-mono text-xs font-semibold tracking-wider text-cyan-300 uppercase"
                        >
                            Ready to Store
                        </span>
                        <h3
                            class="mx-auto max-w-md truncate font-mono text-lg font-semibold text-zinc-100"
                            :title="selectedFile.name"
                        >
                            {{ selectedFile.name }}
                        </h3>
                        <p class="font-mono text-xs text-zinc-400">
                            Size: {{ formatBytes(selectedFile.size) }}
                        </p>
                    </div>

                    <!-- Progress bar when form is processing -->
                    <div
                        v-if="form.processing"
                        class="mx-auto max-w-md space-y-2"
                    >
                        <div
                            class="flex items-center justify-between font-mono text-xs text-cyan-400"
                        >
                            <span class="flex items-center gap-2">
                                <svg
                                    class="h-3.5 w-3.5 animate-spin"
                                    viewBox="0 0 24 24"
                                    fill="none"
                                    stroke="currentColor"
                                    stroke-width="2"
                                >
                                    <path d="M21 12a9 9 0 1 1-6.219-8.56" />
                                </svg>
                                <span>Uploading &amp; storing file...</span>
                            </span>
                            <span>{{
                                form.progress
                                    ? `${form.progress.percentage}%`
                                    : 'Storing...'
                            }}</span>
                        </div>
                        <div
                            class="h-2 w-full overflow-hidden rounded-full bg-zinc-800"
                        >
                            <div
                                class="h-full bg-linear-to-r from-cyan-500 to-emerald-400 transition-all duration-200"
                                :style="{
                                    width: `${form.progress ? form.progress.percentage : 100}%`,
                                }"
                            />
                        </div>
                    </div>

                    <!-- Submit & Cancel buttons -->
                    <div
                        class="flex flex-wrap items-center justify-center gap-3 pt-2"
                    >
                        <button
                            type="button"
                            :disabled="form.processing"
                            @click="submitUpload"
                            class="inline-flex cursor-pointer items-center gap-2 rounded-xl bg-cyan-500 px-6 py-3 font-mono text-sm font-semibold text-zinc-950 shadow-lg shadow-cyan-500/25 transition hover:bg-cyan-400 disabled:cursor-not-allowed disabled:opacity-50"
                        >
                            <svg
                                v-if="!form.processing"
                                class="h-4 w-4"
                                viewBox="0 0 24 24"
                                fill="none"
                                stroke="currentColor"
                                stroke-width="2.2"
                            >
                                <path
                                    d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"
                                />
                                <polyline points="17 8 12 3 7 8" />
                                <line x1="12" y1="3" x2="12" y2="15" />
                            </svg>
                            <span>{{
                                form.processing
                                    ? 'Storing File...'
                                    : 'Upload &amp; Store'
                            }}</span>
                        </button>

                        <button
                            type="button"
                            :disabled="form.processing"
                            @click="resetSelection"
                            class="cursor-pointer rounded-xl border border-zinc-700 bg-zinc-800/80 px-5 py-3 font-mono text-sm text-zinc-300 transition hover:border-zinc-600 hover:text-white disabled:opacity-50"
                        >
                            Choose Different File
                        </button>
                    </div>
                </div>

                <!-- Error Messages Display -->
                <div
                    v-if="clientError || form.errors.file"
                    class="mx-auto mt-6 flex max-w-lg items-start gap-3 rounded-xl border border-red-500/40 bg-red-950/30 p-4 text-left font-mono text-xs text-red-200"
                >
                    <svg
                        class="h-5 w-5 shrink-0 text-red-400"
                        viewBox="0 0 24 24"
                        fill="none"
                        stroke="currentColor"
                        stroke-width="2"
                    >
                        <circle cx="12" cy="12" r="10" />
                        <line x1="12" y1="8" x2="12" y2="12" />
                        <line x1="12" y1="16" x2="12.01" y2="16" />
                    </svg>
                    <div class="space-y-1">
                        <p class="font-semibold text-red-300">File Error</p>
                        <p>{{ clientError || form.errors.file }}</p>
                    </div>
                </div>
            </div>

            <!-- Features / Pipeline Preview -->
            <div class="mt-12 grid grid-cols-1 gap-4 sm:grid-cols-3">
                <div
                    class="rounded-xl border border-zinc-900 bg-zinc-900/30 p-4 backdrop-blur-sm"
                >
                    <div
                        class="mb-1 flex items-center gap-2 font-mono text-xs text-cyan-400"
                    >
                        <span class="h-1.5 w-1.5 rounded-full bg-cyan-400" />
                        <span>Step 1: Ingestion</span>
                    </div>
                    <h4 class="font-serif text-sm font-semibold text-zinc-200">
                        Parse Raw Data
                    </h4>
                    <p class="mt-1 font-mono text-xs text-zinc-400">
                        Automatic parsing of CSV delimiters and multi-sheet
                        Excel workbooks.
                    </p>
                </div>

                <div
                    class="rounded-xl border border-zinc-900 bg-zinc-900/30 p-4 backdrop-blur-sm"
                >
                    <div
                        class="mb-1 flex items-center gap-2 font-mono text-xs text-indigo-400"
                    >
                        <span class="h-1.5 w-1.5 rounded-full bg-indigo-400" />
                        <span>Step 2: Normalization</span>
                    </div>
                    <h4 class="font-serif text-sm font-semibold text-zinc-200">
                        Schema &amp; Types
                    </h4>
                    <p class="mt-1 font-mono text-xs text-zinc-400">
                        Type inference, header normalization, and data cleansing
                        routines.
                    </p>
                </div>

                <div
                    class="rounded-xl border border-zinc-900 bg-zinc-900/30 p-4 backdrop-blur-sm"
                >
                    <div
                        class="mb-1 flex items-center gap-2 font-mono text-xs text-emerald-400"
                    >
                        <span class="h-1.5 w-1.5 rounded-full bg-emerald-400" />
                        <span>Step 3: Intelligence</span>
                    </div>
                    <h4 class="font-serif text-sm font-semibold text-zinc-200">
                        Conversations
                    </h4>
                    <p class="mt-1 font-mono text-xs text-zinc-400">
                        Ask questions, spot anomalies, and generate charts with
                        Clara T.
                    </p>
                </div>
            </div>
        </main>

        <!-- Footer -->
        <footer
            class="relative z-10 w-full border-t border-zinc-900/80 bg-zinc-950/60 py-6 text-center font-mono text-xs text-zinc-400"
        >
            <div
                class="mx-auto flex max-w-5xl flex-col items-center justify-between gap-2 px-6 sm:flex-row"
            >
                <span>Clara T. Data Analysis Agent</span>
                <span>Ready for backend parsing &amp; conversations</span>
            </div>
        </footer>
    </div>
</template>
