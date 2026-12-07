<?php

namespace App\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Process;
use Throwable;

class ConvertPdfToDocxJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 180;
    public int $tries = 2;

    public function __construct(
        public readonly string $jobId,
        public readonly string $inputPdfPath,
        public readonly string $outputDocxPath,
        public readonly string $downloadName,
        public readonly ?int $startPage = null,
        public readonly ?int $endPage = null,
    ) {}

    public function handle(): void
    {
        $statusKey = "pdf-docx-status:{$this->jobId}";

        Cache::put($statusKey, [
            'job_id' => $this->jobId,
            'status' => 'processing',
            'download_name' => $this->downloadName,
            'error' => null,
        ], now()->addHours(2));

        // Konversi input halaman 1-based ke parameter pdf2docx
        $startIndex = ($this->startPage !== null && $this->startPage >= 1)
            ? $this->startPage - 1
            : 0;

        $endIndex = ($this->endPage !== null && $this->endPage >= 1)
            ? max($startIndex + 1, $this->endPage)
            : null;

        $startArg = (string) $startIndex;
        $endArg = $endIndex !== null ? (string) $endIndex : '';

        Cache::lock('pdf-to-docx-exec-lock', 240)->block(120, function () use ($startArg, $endArg) {
            $result = Process::timeout(150)->run([
                '/opt/pdf2docx-env/bin/python',
                base_path('scripts/pdf-to-docx.py'),
                $this->inputPdfPath,
                $this->outputDocxPath,
                $startArg,
                $endArg,
            ]);

            if ($result->failed() || !file_exists($this->outputDocxPath)) {
                throw new \RuntimeException('pdf2docx gagal: ' . ($result->errorOutput() ?: 'Output DOCX tidak terbentuk.'));
            }
        });

        @unlink($this->inputPdfPath);

        Cache::put($statusKey, [
            'job_id' => $this->jobId,
            'status' => 'completed',
            'download_name' => $this->downloadName,
            'file_path' => $this->outputDocxPath,
            'error' => null,
        ], now()->addHours(2));
    }

    public function failed(?Throwable $exception): void
    {
        @unlink($this->inputPdfPath);
        @unlink($this->outputDocxPath);

        Cache::put("pdf-docx-status:{$this->jobId}", [
            'job_id' => $this->jobId,
            'status' => 'failed',
            'download_name' => $this->downloadName,
            'error' => $exception?->getMessage() ?: 'Konversi PDF ke DOCX gagal.',
        ], now()->addHours(2));
    }
}