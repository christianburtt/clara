export * from './auth';

export interface UploadedFileData {
    id: string;
    original_name: string;
    stored_name: string;
    path: string;
    size: number;
    extension: string;
    mime_type: string;
    uploaded_at: string;
}
