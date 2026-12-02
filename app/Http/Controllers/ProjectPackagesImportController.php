<?php

namespace App\Http\Controllers;

use App\Models\AiActivity;
use App\Models\Project;
use App\Services\AiProviderConfiguration;
use App\Services\OpenAiResponsesClient;
use App\Services\ProjectDocumentOcr;
use Illuminate\Http\Client\Response;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

class ProjectPackagesImportController extends Controller
{
    public function store(Request $request, Project $project): JsonResponse
    {
        $this->authorizeProjectUpdate($project);
        $validated = $request->validate([
            'packages' => ['required', 'array', 'min:1', 'max:500'],
            'packages.*.package_num' => ['required', 'integer', 'min:1', 'max:999999'],
            'packages.*.lot_id' => ['required', 'integer', 'exists:lot,lot_id'],
            'packages.*.keystage_id' => ['nullable', 'integer', 'exists:keystage,keystage_id'],
            'packages.*.description' => ['nullable', 'string', 'max:255'],
            'packages.*.package_code' => ['nullable', 'string', 'max:255'],
            'packages.*.package_type' => ['nullable', 'string', 'max:255'],
        ]);
        $lotIds = collect($validated['packages'])->pluck('lot_id')->unique();
        $projectLotIds = DB::table('lot')->where('project_id', $project->project_id)->whereIn('lot_id', $lotIds)->pluck('lot_id')->map(fn ($id): int => (int) $id);
        abort_unless($projectLotIds->count() === $lotIds->count(), 404);
        $stageIds = collect($validated['packages'])->pluck('keystage_id')->filter()->unique();
        $projectStageRows = DB::table('keystage as k')->join('lot as l', 'l.lot_id', '=', 'k.lot_id')
            ->where('l.project_id', $project->project_id)->whereIn('k.keystage_id', $stageIds)->get(['k.keystage_id', 'k.lot_id']);
        abort_unless($projectStageRows->count() === $stageIds->count(), 404);
        foreach ($validated['packages'] as $package) {
            if (! empty($package['keystage_id'])) {
                $stage = $projectStageRows->firstWhere('keystage_id', $package['keystage_id']);
                abort_unless($stage !== null && (int) $stage->lot_id === (int) $package['lot_id'], 422, 'Choose a keystage assigned to the selected lot.');
            }
        }

        $packageColumns = Schema::getColumnListing('package');
        $createdIds = DB::transaction(function () use ($validated, $packageColumns): array {
            $ids = [];
            foreach ($validated['packages'] as $package) {
                $values = [
                    'package_num' => $package['package_num'],
                    'lot_id' => $package['lot_id'],
                    'keystage_id' => $package['keystage_id'] ?? null,
                    'description' => $package['description'] ?? null,
                    'package_description' => $package['description'] ?? null,
                    'package_code' => $package['package_code'] ?? null,
                    'code' => $package['package_code'] ?? null,
                    'package_type' => $package['package_type'] ?? null,
                    'type' => $package['package_type'] ?? null,
                ];
                $ids[] = DB::table('package')->insertGetId(array_intersect_key($values, array_flip($packageColumns)), 'package_id');
            }

            return $ids;
        }, 3);

        return response()->json(['created' => count($createdIds), 'package_ids' => $createdIds], 201);
    }

    public function scan(Request $request, Project $project, ProjectDocumentOcr $ocr, AiProviderConfiguration $configuration, OpenAiResponsesClient $client): JsonResponse
    {
        $this->authorizeProjectUpdate($project);
        $validated = $request->validate([
            'file' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png,webp', 'extensions:pdf,jpg,jpeg,png,webp', 'max:20480'],
        ]);
        $file = $validated['file'];
        $packages = $this->parsePackageRows($ocr->extract($file));
        if ($packages !== []) {
            return response()->json(['reader' => 'ocr', 'packages' => $packages]);
        }

        abort_unless($configuration->isEnabled(), 503, 'OCR could not read package numbers and lots. AI document reading is disabled. Ask an administrator to enable AI Provider Settings.');
        $apiKey = $configuration->apiKey();
        abort_if($apiKey === null, 503, 'OCR could not read package numbers and lots. Add an OpenAI key in AI Provider Settings to use the AI reader.');
        abort_if($configuration->monthlyLimitReached(), 429, 'The system monthly AI token limit has been reached.');

        $mimeType = $file->getMimeType() ?: 'application/pdf';
        $fileData = 'data:'.$mimeType.';base64,'.base64_encode(file_get_contents($file->getRealPath()));
        try {
            $response = $client->readPackageDocument($apiKey, $configuration->model(), basename($file->getClientOriginalName()), $mimeType, $fileData);
        } catch (\Throwable $exception) {
            Log::warning('AI package document reading failed.', ['exception' => $exception::class]);
            $this->recordAiActivity($request, $configuration, 'failed');

            return response()->json(['message' => 'The AI service could not read this document. Check AI Provider Settings or try a clearer file.'], 502);
        }
        if (! $response->successful()) {
            Log::warning('AI package document request was rejected.', ['status' => $response->status(), 'request_id' => $response->header('x-request-id')]);
            $this->recordAiActivity($request, $configuration, 'failed');
            if ($this->hasInsufficientCreditError($response)) {
                return response()->json(['message' => 'OpenAI API credits are insufficient to read this document. Ask an administrator to add API credits or use a funded OpenAI project.'], 429);
            }
            if ($response->status() === 429) {
                return response()->json(['message' => 'OpenAI is temporarily rate limiting document reading. Wait briefly and try again.'], 429);
            }

            return response()->json(['message' => 'The AI service could not read this document. Check AI Provider Settings or try again later.'], 502);
        }

        $text = collect($response->json('output', []))
            ->where('type', 'message')->flatMap(fn (array $message): array => $message['content'] ?? [])
            ->first(fn (array $content): bool => ($content['type'] ?? null) === 'output_text')['text'] ?? null;
        $draft = is_string($text) ? json_decode($text, true) : null;
        if (! is_array($draft)) {
            $this->recordAiActivity($request, $configuration, 'failed');

            return response()->json(['message' => 'The AI could not identify packages in this document. Try a clearer file.'], 422);
        }
        $aiRows = $draft['packages'] ?? null;
        $packages = $this->normalizePackageRows(is_array($aiRows) ? $aiRows : []);
        $this->recordAiActivity($request, $configuration, 'completed', $response->json('usage.input_tokens'), $response->json('usage.output_tokens'), $configuration->model(), $response->header('x-request-id'));
        if ($packages === []) {
            return response()->json(['message' => 'The AI could not identify package numbers and lots. Add the packages manually or try a clearer file.'], 422);
        }

        return response()->json(['reader' => 'ai', 'packages' => $packages]);
    }

    private function authorizeProjectUpdate(Project $project): void
    {
        if (Schema::hasTable('project_information') && ($bidding = $project->bidding()->first()) !== null) {
            Gate::authorize('update', $bidding);
        }
    }

    /** @return array<int, array{package_num: string, lot_name: string, keystage_num: string, description: string, package_code: string, package_type: string}> */
    private function parsePackageRows(string $text): array
    {
        $lines = preg_split('/\R/u', trim($text)) ?: [];
        $tableRows = $this->parsePackageTable($lines);
        if ($tableRows !== []) {
            return $tableRows;
        }

        $blocks = preg_split('/(?=^\s*package\s*(?:number|no\.?|#)?\s*[:=-])/im', trim($text)) ?: [];
        $packages = [];
        foreach ($blocks as $block) {
            $number = $this->labelValue($block, ['package number', 'package no', 'package #', 'package']);
            $lot = $this->labelValue($block, ['lot number', 'lot no', 'lot']);
            if (preg_match('/\d+/', $number, $match) !== 1 || $lot === '') {
                continue;
            }
            $packages[] = [
                'package_num' => $match[0],
                'lot_name' => $lot,
                'keystage_num' => $this->numberValue($this->labelValue($block, ['keystage number', 'keystage no', 'keystage', 'key stage'])),
                'description' => $this->labelValue($block, ['description', 'package description']),
                'package_code' => $this->labelValue($block, ['package code', 'code']),
                'package_type' => $this->labelValue($block, ['package type', 'type']),
            ];
        }

        return array_slice($packages, 0, 500);
    }

    /** @param array<int, string> $lines
     * @return array<int, array{package_num: string, lot_name: string, keystage_num: string, description: string, package_code: string, package_type: string}>
     */
    private function parsePackageTable(array $lines): array
    {
        foreach ($lines as $headerIndex => $line) {
            $headers = preg_split('/\t+|\s{2,}|\s*\|\s*/u', trim($line)) ?: [];
            if (count($headers) < 2) {
                continue;
            }
            $headers = array_map(fn (string $header): string => mb_strtolower(trim($header)), $headers);
            $packageIndex = collect($headers)->search(fn (string $header): bool => str_contains($header, 'package'));
            $lotIndex = collect($headers)->search(fn (string $header): bool => $header === 'lot' || str_contains($header, 'lot name'));
            if (! is_int($packageIndex) || ! is_int($lotIndex)) {
                continue;
            }
            $stageIndex = collect($headers)->search(fn (string $header): bool => str_contains($header, 'keystage') || str_contains($header, 'key stage'));
            $descriptionIndex = collect($headers)->search(fn (string $header): bool => str_contains($header, 'description'));
            $codeIndex = collect($headers)->search(fn (string $header): bool => $header === 'code' || str_contains($header, 'package code'));
            $typeIndex = collect($headers)->search(fn (string $header): bool => str_contains($header, 'type'));
            $packages = [];
            foreach (array_slice($lines, $headerIndex + 1) as $rowLine) {
                $cells = preg_split('/\t+|\s{2,}|\s*\|\s*/u', trim($rowLine)) ?: [];
                if (! isset($cells[$packageIndex], $cells[$lotIndex])) {
                    continue;
                }
                $number = $this->numberValue($cells[$packageIndex]);
                if ($number === '' || trim($cells[$lotIndex]) === '') {
                    continue;
                }
                $packages[] = [
                    'package_num' => $number,
                    'lot_name' => trim($cells[$lotIndex]),
                    'keystage_num' => is_int($stageIndex) ? $this->numberValue($cells[$stageIndex] ?? '') : '',
                    'description' => is_int($descriptionIndex) ? trim($cells[$descriptionIndex] ?? '') : '',
                    'package_code' => is_int($codeIndex) ? trim($cells[$codeIndex] ?? '') : '',
                    'package_type' => is_int($typeIndex) ? trim($cells[$typeIndex] ?? '') : '',
                ];
                if (count($packages) >= 500) {
                    break;
                }
            }
            if ($packages !== []) {
                return $packages;
            }
        }

        return [];
    }

    /** @param array<int, mixed> $rows
     * @return array<int, array{package_num: string, lot_name: string, keystage_num: string, description: string, package_code: string, package_type: string}>
     */
    private function normalizePackageRows(array $rows): array
    {
        return collect($rows)->filter(fn (mixed $row): bool => is_array($row))
            ->map(fn (array $row): array => [
                'package_num' => $this->numberValue($row['package_num'] ?? $row['package_number'] ?? $row['package_name'] ?? ''),
                'lot_name' => $this->scalarValue($row['lot_name'] ?? $row['lot'] ?? '', 255),
                'keystage_num' => $this->numberValue($row['keystage_num'] ?? $row['keystage'] ?? ''),
                'description' => $this->scalarValue($row['description'] ?? '', 255),
                'package_code' => $this->scalarValue($row['package_code'] ?? $row['code'] ?? '', 255),
                'package_type' => $this->scalarValue($row['package_type'] ?? $row['type'] ?? '', 255),
            ])
            ->filter(fn (array $row): bool => $row['package_num'] !== '' && $row['lot_name'] !== '')
            ->take(500)->values()->all();
    }

    private function labelValue(string $text, array $labels): string
    {
        foreach ($labels as $label) {
            if (preg_match('/^\s*'.preg_quote($label, '/').'\s*[:=-]\s*(.+)$/im', $text, $match) === 1) {
                return mb_substr(trim($match[1]), 0, 255);
            }
        }

        return '';
    }

    private function scalarValue(mixed $value, int $limit): string
    {
        return is_scalar($value) ? mb_substr(trim((string) $value), 0, $limit) : '';
    }

    private function numberValue(mixed $value): string
    {
        return is_scalar($value) && preg_match('/\d+/', (string) $value, $match) === 1 ? $match[0] : '';
    }

    private function hasInsufficientCreditError(Response $response): bool
    {
        $code = $response->json('error.code') ?? $response->json('error.type');

        return $response->status() === 402 || in_array($code, ['credit_balance_exhausted', 'insufficient_quota', 'billing_hard_limit_reached', 'billing_not_active'], true);
    }

    private function recordAiActivity(Request $request, AiProviderConfiguration $configuration, string $status, ?int $inputTokens = null, ?int $outputTokens = null, ?string $model = null, ?string $requestId = null): void
    {
        if (! Schema::hasTable('ai_activity_logs')) {
            return;
        }

        $company = $request->user()?->currentCompany();
        AiActivity::query()->create([
            'user_id' => $request->user()?->getAuthIdentifier(),
            'company_id' => $company?->getKey(),
            'model' => $model ?? $configuration->model(),
            'request_id' => $requestId,
            'input_tokens' => $inputTokens,
            'output_tokens' => $outputTokens,
            'status' => $status,
        ]);
    }
}
