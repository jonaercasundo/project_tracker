<?php

namespace App\Http\Controllers;

use App\Models\AiActivity;
use App\Models\Project;
use App\Models\School;
use App\Services\AiProviderConfiguration;
use App\Services\OpenAiResponsesClient;
use App\Services\SchoolPdfExtractor;
use Illuminate\Http\Client\Response;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

class ProjectSchoolImportController extends Controller
{
    public function preview(Request $request, Project $project, AiProviderConfiguration $configuration, OpenAiResponsesClient $client, SchoolPdfExtractor $extractor): JsonResponse
    {
        $validated = $request->validate([
            'school_ids' => ['required_without:file', 'nullable', 'string', 'max:20000'],
            'file' => ['required_without:school_ids', 'nullable', 'file', 'mimes:pdf', 'max:20480'],
        ]);

        $reader = 'school_id';
        if ($request->hasFile('file')) {
            $file = $request->file('file');
            $sourceRows = $this->usableRows($extractor->extract($file));
            $reader = 'ocr';
            if ($sourceRows === []) {
                $sourceRows = $this->readWithAi($file, $request, $configuration, $client);
                $reader = 'ai';
            }
        } else {
            $ids = array_values(array_unique(preg_split('/[,;\s]+/u', trim($validated['school_ids'] ?? ''), -1, PREG_SPLIT_NO_EMPTY) ?: []));
            if (count($ids) > 500) {
                return response()->json(['message' => 'Enter no more than 500 School IDs at a time.'], 422);
            }
            $sourceRows = array_map(fn (string $schoolId): array => ['School ID' => $schoolId], $ids);
        }

        if ($sourceRows === []) {
            return response()->json(['message' => 'No school rows with a School ID or school name were found.'], 422);
        }
        if (count($sourceRows) > 500) {
            return response()->json(['message' => 'The document contains more than 500 school rows. Upload a smaller list.'], 422);
        }

        $results = $this->resolveSchools($sourceRows, $project);
        if ($reader === 'ocr' && collect($results)->every(fn (array $row): bool => $row['status'] === 'not_found')) {
            $sourceRows = $this->readWithAi($file, $request, $configuration, $client);
            $reader = 'ai';
            if ($sourceRows === []) {
                return response()->json(['message' => 'The AI could not identify any school rows in this PDF. Try a clearer document.'], 422);
            }
            if (count($sourceRows) > 500) {
                return response()->json(['message' => 'The document contains more than 500 school rows. Upload a smaller list.'], 422);
            }
            $results = $this->resolveSchools($sourceRows, $project);
        }

        return response()->json(['schools' => $results, 'reader' => $reader]);
    }

    /** @param list<array<string, string>> $sourceRows
     * @return list<array<string, mixed>>
     */
    private function resolveSchools(array $sourceRows, Project $project): array
    {
        $results = [];
        $seenSchoolIds = [];
        foreach ($sourceRows as $sourceRow) {
            $school = null;
            $matchedBy = null;
            $schoolId = trim((string) ($sourceRow['School ID'] ?? ''));
            if ($schoolId !== '') {
                $school = School::query()->whereKey($schoolId)->first();
                if ($school !== null) {
                    $matchedBy = 'school_id';
                }
            }
            if ($school === null && trim((string) ($sourceRow['School Name'] ?? '')) !== '') {
                $matches = School::query()->where('school_name', trim((string) $sourceRow['School Name']))
                    ->when(! empty($sourceRow['Municipality']), fn ($query) => $query->where('municipality', trim((string) $sourceRow['Municipality'])))
                    ->when(! empty($sourceRow['Division']), fn ($query) => $query->where('division', trim((string) $sourceRow['Division'])))
                    ->when(! empty($sourceRow['Region']), fn ($query) => $query->where('region', trim((string) $sourceRow['Region'])))
                    ->limit(2)->get();
                if ($matches->count() === 1) {
                    $school = $matches->first();
                    $matchedBy = 'location';
                }
            }

            $status = match (true) {
                $school === null => 'not_found',
                isset($seenSchoolIds[$school->school_id]) => 'duplicate',
                (string) $school->project_id === (string) $project->project_id => 'already_added',
                $school->project_id !== null => 'assigned_elsewhere',
                default => 'matched',
            };
            if ($school !== null) {
                $seenSchoolIds[$school->school_id] = true;
            }
            $results[] = [
                'school_id' => $school?->school_id ?? $schoolId,
                'school_name' => $school?->school_name ?? ($sourceRow['School Name'] ?? ''),
                'municipality' => $school?->municipality ?? ($sourceRow['Municipality'] ?? ''),
                'division' => $school?->division ?? ($sourceRow['Division'] ?? ''),
                'region' => $school?->region ?? ($sourceRow['Region'] ?? ''),
                'status' => $status,
                'matched_by' => $matchedBy,
                'selectable' => $status === 'matched',
            ];
        }

        return $results;
    }

    public function attach(Request $request, Project $project): JsonResponse
    {
        $validated = $request->validate([
            'school_ids' => ['required', 'array', 'min:1', 'max:500'],
            'school_ids.*' => ['required', 'string', 'max:255', 'distinct'],
        ]);

        $alreadyAdded = DB::table('school')->whereIn('school_id', $validated['school_ids'])
            ->where('project_id', $project->project_id)->count();
        $updated = DB::table('school')->whereIn('school_id', $validated['school_ids'])
            ->whereNull('project_id')->update(['project_id' => $project->project_id]);

        return response()->json(['added' => $updated, 'already_added' => $alreadyAdded]);
    }

    private function recordActivity(Request $request, AiProviderConfiguration $configuration, string $status, ?int $inputTokens = null, ?int $outputTokens = null, ?string $model = null, ?string $requestId = null): void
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

    /** @return list<array<string, string>> */
    private function readWithAi(UploadedFile $file, Request $request, AiProviderConfiguration $configuration, OpenAiResponsesClient $client): array
    {
        abort_unless($configuration->isEnabled(), 503, 'OCR did not find usable school rows and AI document reading is disabled. Ask an administrator to enable AI Provider Settings.');
        $apiKey = $configuration->apiKey();
        abort_if($apiKey === null, 503, 'OCR did not find usable school rows. Add an OpenAI key in AI Provider Settings to use the AI reader.');
        abort_if($configuration->monthlyLimitReached(), 429, 'The system monthly AI token limit has been reached.');

        $fileData = 'data:application/pdf;base64,'.base64_encode(file_get_contents($file->getRealPath()));
        try {
            $response = $client->readSchoolDocument($apiKey, $configuration->model(), $file->getClientOriginalName(), $fileData);
        } catch (\Throwable $exception) {
            Log::warning('AI school document reading failed.', ['exception' => $exception::class]);
            $this->recordActivity($request, $configuration, 'failed');

            abort(502, 'The AI service could not read this PDF. Check AI Provider Settings or try a clearer document.');
        }
        if (! $response->successful()) {
            Log::warning('AI school document request was rejected.', ['status' => $response->status(), 'request_id' => $response->header('x-request-id')]);
            $this->recordActivity($request, $configuration, 'failed');
            if ($this->hasInsufficientCreditError($response)) {
                abort(429, 'OpenAI API credits are insufficient to read this PDF. Ask an administrator to add API credits or use a funded OpenAI project.');
            }
            if ($response->status() === 429) {
                abort(429, 'OpenAI is temporarily rate limiting document reading. Wait briefly and try again.');
            }

            abort(502, 'The AI service could not read this PDF. Check AI Provider Settings or try again later.');
        }

        $text = collect($response->json('output', []))
            ->where('type', 'message')->flatMap(fn (array $message): array => $message['content'] ?? [])
            ->first(fn (array $content): bool => ($content['type'] ?? null) === 'output_text')['text'] ?? null;
        $extracted = is_string($text) ? json_decode($text, true) : null;
        if (! is_array($extracted) || ! is_array($extracted['schools'] ?? null)) {
            $this->recordActivity($request, $configuration, 'failed');

            abort(422, 'The AI could not identify a school list in this PDF. Try a clearer document.');
        }

        $this->recordActivity($request, $configuration, 'completed', $response->json('usage.input_tokens'), $response->json('usage.output_tokens'), $configuration->model(), $response->header('x-request-id'));

        return $this->usableRows($extracted['schools']);
    }

    /** @param array<mixed> $rows
     * @return list<array<string, string>>
     */
    private function usableRows(array $rows): array
    {
        return collect($rows)->filter(fn (mixed $row): bool => is_array($row))
            ->map(function (array $row): array {
                $normalized = [];
                foreach (['School ID', 'School Name', 'Municipality', 'Division', 'Region'] as $field) {
                    $value = $row[$field] ?? '';
                    $normalized[$field] = is_scalar($value) ? mb_substr(trim((string) $value), 0, 255) : '';
                }

                return $normalized;
            })
            ->filter(fn (array $row): bool => $row['School ID'] !== '' || $row['School Name'] !== '')
            ->take(501)->values()->all();
    }

    private function hasInsufficientCreditError(Response $response): bool
    {
        $code = $response->json('error.code') ?? $response->json('error.type');

        return $response->status() === 402 || in_array($code, ['credit_balance_exhausted', 'insufficient_quota', 'billing_hard_limit_reached', 'billing_not_active'], true);
    }
}
