<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Symfony\Component\Process\Process;

class ProjectDocumentOcr
{
    public function extract(UploadedFile $file): string
    {
        $python = PHP_OS_FAMILY === 'Windows' ? base_path('venv\\Scripts\\python.exe') : base_path('venv/bin/python');
        $script = base_path(PHP_OS_FAMILY === 'Windows' ? 'python\\extract_document_text.py' : 'python/extract_document_text.py');
        $process = new Process([$python, $script, $file->getRealPath(), $file->getMimeType() ?: 'application/pdf']);
        $process->setTimeout(180);
        $process->setIdleTimeout(180);

        try {
            $process->run();
        } catch (\Throwable $exception) {
            Log::info('Project document OCR could not run.', ['exception' => $exception::class]);

            return '';
        }

        if (! $process->isSuccessful()) {
            Log::info('Project document OCR did not return text.', ['exit_code' => $process->getExitCode()]);

            return '';
        }

        $output = json_decode($process->getOutput(), true);

        return is_array($output) && is_string($output['text'] ?? null) ? trim($output['text']) : '';
    }
}
