export * from './auth';

export interface UploadedFileData {
    id: number;
    original_name: string;
    stored_name: string;
    path: string;
    size: number;
    extension: string;
    mime_type: string;
    uploaded_at: string;
}

export * from './chat';
