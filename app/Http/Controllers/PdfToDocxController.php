<?php

namespace App\Http\Controllers;

use App\Jobs\ConvertPdfToDocxJob;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class PdfToDocxController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'file' => ['required', 'file', 'mimes:pdf', 'max:20480'],
            'start_page' => ['nullable', 'integer', 'min:1'],
            'end_page' => ['nullable', 'integer', 'min:1', 'gte:start_page'],
        ]);

        $tempInputDir = storage_path('app/temp-pdf-input');
        $outputDir = storage_path('app/converted-docx');

        foreach ([$tempInputDir, $outputDir] as $dir) {
            if (!is_dir($dir)) {
                @mkdir($dir, 0775, true);
            }
        }

        $jobId = (string) Str::uuid();
        $uploadedFile = $request->file('file');
        $baseName = Str::slug(pathinfo($uploadedFile->getClientOriginalName(), PATHINFO_FILENAME)) ?: 'document';
        $downloadName = "{$baseName}.docx";

        $inputPdfPath = "{$tempInputDir}/{$jobId}.pdf";
        $outputDocxPath = "{$outputDir}/{$jobId}.docx";

        $uploadedFile->move($tempInputDir, "{$jobId}.pdf");

        Cache::put("pdf-docx-status:{$jobId}", [
            'job_id' => $jobId,
            'status' => 'queued',
            'download_name' => $downloadName,
            'error' => null,
        ], now()->addHours(2));

        ConvertPdfToDocxJob::dispatch(
            jobId: $jobId,
            inputPdfPath: $inputPdfPath,
            outputDocxPath: $outputDocxPath,
            downloadName: $downloadName,
            startPage: $validated['start_page'] ?? null,
            endPage: $validated['end_page'] ?? null,
        );

        return response()->json([
            'success' => true,
            'job_id' => $jobId,
            'status' => 'queued',
            'status_url' => url("/api/convert/pdf-to-docx/{$jobId}/status"),
            'download_url' => url("/api/convert/pdf-to-docx/{$jobId}/download"),
        ], 202);
    }

    public function status(string $jobId): JsonResponse
    {
        $state = Cache::get("pdf-docx-status:{$jobId}");

        if (!$state) {
            return response()->json([
                'success' => false,
                'message' => 'Job tidak ditemukan atau sudah kedaluwarsa.',
            ], 404);
        }

        unset($state['file_path']);

        return response()->json([
            'success' => true,
            'data' => $state,
        ]);
    }

    public function download(string $jobId): BinaryFileResponse|JsonResponse
    {
        $state = Cache::get("pdf-docx-status:{$jobId}");

        if (!$state) {
            return response()->json([
                'success' => false,
                'message' => 'Job tidak ditemukan atau sudah kedaluwarsa.',
            ], 404);
        }

        if (($state['status'] ?? null) !== 'completed' || empty($state['file_path']) || !file_exists($state['file_path'])) {
            return response()->json([
                'success' => false,
                'message' => 'File DOCX belum siap.',
                'status' => $state['status'] ?? 'unknown',
            ], 409);
        }

        $filePath = $state['file_path'];
        $downloadName = $state['download_name'] ?? 'converted.docx';

        Cache::forget("pdf-docx-status:{$jobId}");

        return response()
            ->download($filePath, $downloadName, [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            ])
            ->deleteFileAfterSend(true);
    }
}