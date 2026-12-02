<?php

namespace App\Http\Controllers;

use App\Models\AiActivity;
use App\Models\Project;
use App\Models\School;
use App\Services\AiProviderConfiguration;
use App\Services\OpenAiResponsesClient;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

class ProjectSchoolImportController extends Controller
{
    public function preview(Request $request, Project $project, AiProviderConfiguration $configuration, OpenAiResponsesClient $client): JsonResponse
    {
        $validated = $request->validate([
            'school_ids' => ['required_without:file', 'nullable', 'string', 'max:20000'],
            'file' => ['required_without:school_ids', 'nullable', 'file', 'mimes:pdf', 'max:20480'],
        ]);

        if ($request->hasFile('file')) {
            abort_unless($configuration->isEnabled(), 503, 'AI document reading is disabled. Ask an administrator to enable AI Provider Settings.');
            $apiKey = $configuration->apiKey();
            abort_if($apiKey === null, 503, 'OpenAI is not configured. Add an OpenAI key in AI Provider Settings to read school documents.');
            abort_if($configuration->monthlyLimitReached(), 429, 'The system monthly AI token limit has been reached.');

            $file = $request->file('file');
            $fileData = 'data:application/pdf;base64,'.base64_encode(file_get_contents($file->getRealPath()));
            try {
                $response = $client->readSchoolDocument($apiKey, $configuration->model(), $file->getClientOriginalName(), $fileData);
            } catch (\Throwable $exception) {
                Log::warning('AI school document reading failed.', ['exception' => $exception::class]);
                $this->recordActivity($request, $configuration, 'failed');

                return response()->json(['message' => 'The AI service could not read this PDF. Check AI Provider Settings or try a clearer document.'], 502);
            }
            if (! $response->successful()) {
                Log::warning('AI school document request was rejected.', ['status' => $response->status(), 'request_id' => $response->header('x-request-id')]);
                $this->recordActivity($request, $configuration, 'failed');

                return response()->json(['message' => 'The AI service could not read this PDF. Check AI Provider Settings or try again later.'], 502);
            }

            $text = collect($response->json('output', []))
                ->where('type', 'message')->flatMap(fn (array $message): array => $message['content'] ?? [])
                ->first(fn (array $content): bool => ($content['type'] ?? null) === 'output_text')['text'] ?? null;
            $extracted = is_string($text) ? json_decode($text, true) : null;
            if (! is_array($extracted) || ! is_array($extracted['schools'] ?? null)) {
                $this->recordActivity($request, $configuration, 'failed');

                return response()->json(['message' => 'The AI could not identify a school list in this PDF. Try a clearer document.'], 422);
            }
            $sourceRows = collect($extracted['schools'])->filter(fn (mixed $row): bool => is_array($row))->take(501)->map(function (array $row): array {
                $normalized = [];
                foreach (['School ID', 'School Name', 'Municipality', 'Division', 'Region'] as $field) {
                    $value = $row[$field] ?? '';
                    $normalized[$field] = is_scalar($value) ? mb_substr(trim((string) $value), 0, 255) : '';
                }

                return $normalized;
            })->all();
            $this->recordActivity($request, $configuration, 'completed', $response->json('usage.input_tokens'), $response->json('usage.output_tokens'), $configuration->model(), $response->header('x-request-id'));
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

        return response()->json(['schools' => $results]);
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
}
