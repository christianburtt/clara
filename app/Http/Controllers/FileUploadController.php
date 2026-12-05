<?php

namespace App\Http\Controllers;

use App\Http\Requests\UploadFileRequest;
use App\Models\SavedFile;
use App\Services\Parser\CsvParserService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class FileUploadController extends Controller
{
    /**
     * Display the Clara T. data analysis agent home view.
     */
    public function index(): Response
    {
        return Inertia::render('Welcome');
    }

    /*
 *
     * Store the uploaded dataset file (CSV or XLSX) into local storage.
     */
    public function store(UploadFileRequest $request): RedirectResponse|JsonResponse
    {
        /** @var UploadedFile $file */
        $file = $request->file('file');

        $originalName = $file->getClientOriginalName();
        $extension = strtolower($file->getClientOriginalExtension());
        $size = $file->getSize();
        $mimeType = $file->getClientMimeType() ?: $file->getMimeType();

        $storedName = Str::uuid().'.'.$extension;
        $path = $file->storeAs('uploads', $storedName, 'local');

        /** @var array{id: string, original_name: string, stored_name: string, path: string, size: int, extension: string, mime_type: string, uploaded_at: string} $fileData */
        $fileData = [
            'original_name' => $originalName,
            'stored_name' => $storedName,
            'path' => $path,
            'size' => $size,
            'extension' => $extension,
            'mime_type' => $mimeType,
        ];

        $storedFile = SavedFile::create($fileData);
        $csvParserService = app(CsvParserService::class);
        $csvParserService->parseFile($storedFile);

        $fileData['id'] = $storedFile->id;
        $fileData['uploaded_at'] = $storedFile->created_at->toIso8601String();

        if ($request->wantsJson()) {
            return response()->json([
                'message' => 'File uploaded and stored successfully.',
                'file' => $fileData,
            ], 201);
        }

        return back()->with('uploaded_file', $fileData)->with('success', 'File uploaded successfully.');
    }
}
