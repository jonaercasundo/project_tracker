<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Symfony\Component\Process\Process;

class SchoolPdfExtractor
{
    /** @return list<array<string, mixed>> */
    public function extract(UploadedFile $file): array
    {
        $python = PHP_OS_FAMILY === 'Windows' ? base_path('venv\\Scripts\\python.exe') : base_path('venv/bin/python');
        $script = base_path(PHP_OS_FAMILY === 'Windows' ? 'python\\extract_pdf.py' : 'python/extract_pdf.py');
        $process = new Process([$python, $script, $file->getRealPath()]);
        $process->setTimeout(180);
        $process->setIdleTimeout(180);
        try {
            $process->run();
        } catch (\Throwable $exception) {
            Log::info('School PDF OCR could not run; AI fallback will be considered.', ['exception' => $exception::class]);

            return [];
        }

        if (! $process->isSuccessful()) {
            Log::info('School PDF OCR did not produce a usable extraction.', ['exit_code' => $process->getExitCode()]);

            return [];
        }

        $output = json_decode($process->getOutput(), true);
        if (! is_array($output) || ($output['status'] ?? null) !== 'success' || ! is_array($output['schools'] ?? null)) {
            return [];
        }

        return array_values(array_filter($output['schools'], fn (mixed $row): bool => is_array($row)));
    }
}
