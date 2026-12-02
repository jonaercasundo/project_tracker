<?php

namespace App\Http\Controllers;

use App\Models\AiActivity;
use App\Models\Keystage;
use App\Models\Project;
use App\Services\AiProviderConfiguration;
use App\Services\OpenAiResponsesClient;
use App\Services\ProjectDocumentOcr;
use Illuminate\Http\Client\Response;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

class ProjectKeystageController extends Controller
{
    public function scan(Request $request, Project $project, ProjectDocumentOcr $ocr, AiProviderConfiguration $configuration, OpenAiResponsesClient $client): JsonResponse
    {
        $this->authorizeProjectUpdate($project);
        $validated = $request->validate([
            'file' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png,webp', 'extensions:pdf,jpg,jpeg,png,webp', 'max:20480'],
        ]);
        $file = $validated['file'];
        $fields = $this->parseKeystageText($ocr->extract($file));

        if ($fields['keystage_num'] !== '' && $fields['description'] !== '') {
            return response()->json(['reader' => 'ocr', 'fields' => $fields]);
        }

        abort_unless($configuration->isEnabled(), 503, 'OCR could not read enough keystage details and AI document reading is disabled. Ask an administrator to enable AI Provider Settings.');
        $apiKey = $configuration->apiKey();
        abort_if($apiKey === null, 503, 'OCR could not read enough keystage details. Add an OpenAI key in AI Provider Settings to use the AI reader.');
        abort_if($configuration->monthlyLimitReached(), 429, 'The system monthly AI token limit has been reached.');

        $mimeType = $file->getMimeType() ?: 'application/pdf';
        $fileData = 'data:'.$mimeType.';base64,'.base64_encode(file_get_contents($file->getRealPath()));
        try {
            $response = $client->readKeystageDocument($apiKey, $configuration->model(), basename($file->getClientOriginalName()), $mimeType, $fileData);
        } catch (\Throwable $exception) {
            Log::warning('AI keystage document reading failed.', ['exception' => $exception::class]);
            $this->recordAiActivity($request, $configuration, 'failed');

            return response()->json(['message' => 'The AI service could not read this document. Check AI Provider Settings or try a clearer file.'], 502);
        }
        if (! $response->successful()) {
            Log::warning('AI keystage document request was rejected.', ['status' => $response->status(), 'request_id' => $response->header('x-request-id')]);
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

            return response()->json(['message' => 'The AI could not identify keystage details in this document. Try a clearer file.'], 422);
        }
        $fields = $this->normalizeKeystageFields($draft);
        $this->recordAiActivity($request, $configuration, 'completed', $response->json('usage.input_tokens'), $response->json('usage.output_tokens'), $configuration->model(), $response->header('x-request-id'));
        if ($fields['keystage_num'] === '') {
            return response()->json(['message' => 'The AI could not identify a keystage number. Enter the details manually.'], 422);
        }

        return response()->json(['reader' => 'ai', 'fields' => $fields]);
    }

    public function store(Request $request, Project $project): JsonResponse|RedirectResponse
    {
        $this->authorizeProjectUpdate($project);
        $validated = $request->validate([
            'lot_id' => ['required', 'integer', 'exists:lot,lot_id'],
            'keystage_num' => ['required', 'integer', 'min:1', 'max:999'],
            'description' => ['nullable', 'string', 'max:255'],
        ]);
        abort_unless(DB::table('lot')->where('lot_id', $validated['lot_id'])->where('project_id', $project->project_id)->exists(), 404);

        $keystage = DB::transaction(fn (): Keystage => Keystage::query()->create([
            'lot_id' => $validated['lot_id'],
            'keystage_num' => $validated['keystage_num'],
            'description' => $validated['description'] ?? null,
        ]), 3);

        if ($request->expectsJson()) {
            return response()->json(['keystage_id' => $keystage->keystage_id], 201);
        }

        return to_route('projects.show', ['project' => $project->project_id, 'tab' => 'keystage'])
            ->with('success', 'Keystage created successfully.');
    }

    private function authorizeProjectUpdate(Project $project): void
    {
        if (Schema::hasTable('project_information') && ($bidding = $project->bidding()->first()) !== null) {
            Gate::authorize('update', $bidding);
        }
    }

    /** @return array{lot_name: string, keystage_num: string, description: string} */
    private function parseKeystageText(string $text): array
    {
        $fields = ['lot_name' => '', 'keystage_num' => '', 'description' => ''];
        if (preg_match('/\b(?:lot|package)\s*(?:no\.?|number|name)?\s*[:#-]?\s*([A-Z0-9]+(?:[-\/.][A-Z0-9]+)*)/i', $text, $match) === 1) {
            $fields['lot_name'] = trim($match[1]);
        }
        if (preg_match('/\bkey\s*stage\s*(?:no\.?|number|#)?\s*[:#-]?\s*(\d{1,3})\s*(?:[-:–]\s*([^\r\n|]{1,255}))?/iu', $text, $match) === 1) {
            $fields['keystage_num'] = $match[1];
            $fields['description'] = trim($match[2] ?? '', " \t\n\r\0\x0B-:–");
        }

        return $fields;
    }

    /** @param array<string, mixed> $draft
     * @return array{lot_name: string, keystage_num: string, description: string}
     */
    private function normalizeKeystageFields(array $draft): array
    {
        $lotName = $draft['lot_name'] ?? '';
        $number = $draft['keystage_num'] ?? '';
        $description = $draft['description'] ?? '';
        $number = is_scalar($number) ? trim((string) $number) : '';
        if (preg_match('/\d{1,3}/', $number, $match) === 1) {
            $number = $match[0];
        } else {
            $number = '';
        }

        return [
            'lot_name' => is_scalar($lotName) ? mb_substr(trim((string) $lotName), 0, 255) : '',
            'keystage_num' => $number,
            'description' => is_scalar($description) ? mb_substr(trim((string) $description), 0, 255) : '',
        ];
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
