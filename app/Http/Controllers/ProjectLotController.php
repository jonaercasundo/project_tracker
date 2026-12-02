<?php

namespace App\Http\Controllers;

use App\Models\AiActivity;
use App\Models\Keystage;
use App\Models\Lot;
use App\Models\Project;
use App\Services\AiProviderConfiguration;
use App\Services\OpenAiResponsesClient;
use App\Services\ProjectDocumentOcr;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\QueryException;
use Illuminate\Http\Client\Response;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class ProjectLotController extends Controller
{
    public function scan(Request $request, Project $project, ProjectDocumentOcr $ocr, AiProviderConfiguration $configuration, OpenAiResponsesClient $client): JsonResponse
    {
        $this->authorizeProjectAccess($project, 'update');
        $validated = $request->validate([
            'file' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png,webp', 'extensions:pdf,jpg,jpeg,png,webp', 'max:20480'],
        ]);
        $file = $validated['file'];
        $mimeType = $file->getMimeType() ?: 'application/pdf';
        $fields = $this->parseLotText($ocr->extract($file));

        if ($fields['lot_name'] !== '' && ($fields['contract_no'] !== '' || $fields['contract_price'] !== '')) {
            return response()->json(['reader' => 'ocr', 'fields' => $fields]);
        }

        abort_unless($configuration->isEnabled(), 503, 'OCR could not read enough lot details and AI document reading is disabled. Ask an administrator to enable AI Provider Settings.');
        $apiKey = $configuration->apiKey();
        abort_if($apiKey === null, 503, 'OCR could not read enough lot details. Add an OpenAI key in AI Provider Settings to use the AI reader.');
        abort_if($configuration->monthlyLimitReached(), 429, 'The system monthly AI token limit has been reached.');

        $fileData = 'data:'.$mimeType.';base64,'.base64_encode(file_get_contents($file->getRealPath()));
        try {
            $response = $client->readLotDocument($apiKey, $configuration->model(), basename($file->getClientOriginalName()), $mimeType, $fileData);
        } catch (\Throwable $exception) {
            Log::warning('AI lot document reading failed.', ['exception' => $exception::class]);
            $this->recordAiActivity($request, $configuration, 'failed');

            return response()->json(['message' => 'The AI service could not read this document. Check AI Provider Settings or try a clearer image.'], 502);
        }
        if (! $response->successful()) {
            Log::warning('AI lot document request was rejected.', ['status' => $response->status(), 'request_id' => $response->header('x-request-id')]);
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

            return response()->json(['message' => 'The AI could not identify lot details in this document. Try a clearer file.'], 422);
        }
        $fields = $this->normalizeLotFields($draft);
        $this->recordAiActivity($request, $configuration, 'completed', $response->json('usage.input_tokens'), $response->json('usage.output_tokens'), $configuration->model(), $response->header('x-request-id'));
        if ($fields['lot_name'] === '') {
            return response()->json(['message' => 'The AI could not identify a lot number or name. Enter the lot details manually.'], 422);
        }

        return response()->json(['reader' => 'ai', 'fields' => $fields]);
    }

    public function store(Request $request, Project $project): JsonResponse|RedirectResponse
    {
        $this->authorizeProjectAccess($project, 'update');
        $validated = $request->validate([
            'lot_name' => ['required', 'string', 'max:255'],
            'contract_no' => ['nullable', 'string', 'max:255'],
            'contract_price' => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:9999999999999.99'],
        ]);

        $lot = DB::transaction(fn (): Lot => Lot::query()->create([
            'project_id' => $project->project_id,
            'lot_name' => trim($validated['lot_name']),
            'contract_no' => isset($validated['contract_no']) ? trim($validated['contract_no']) : null,
            'contract_price' => $validated['contract_price'],
        ]), 3);

        if ($request->expectsJson()) {
            return response()->json(['lot_id' => $lot->lot_id, 'lot_name' => $lot->lot_name], 201);
        }

        return to_route('projects.show', ['project' => $project->project_id, 'tab' => 'lots'])
            ->with('success', 'Lot created successfully.');
    }

    public function show(Project $project, int $lotId): View
    {
        $this->authorizeProjectAccess($project, 'view');
        $lot = $this->findProjectLot($project, $lotId);
        $keystages = Keystage::query()
            ->where('lot_id', $lot->lot_id)
            ->orderBy('keystage_num')
            ->orderBy('keystage_id')
            ->get();

        return view('projects.lots.show', compact('project', 'lot', 'keystages'));
    }

    public function edit(Project $project, int $lotId): View
    {
        $this->authorizeProjectAccess($project, 'update');
        $lot = $this->findProjectLot($project, $lotId);
        $keystages = Keystage::query()
            ->with('lot:lot_id,lot_name')
            ->whereHas('lot', fn (EloquentBuilder $query): EloquentBuilder => $query->where('project_id', $project->project_id))
            ->orderBy('keystage_num')
            ->orderBy('keystage_id')
            ->get();
        $assignedKeystageIds = Keystage::query()->where('lot_id', $lot->lot_id)->pluck('keystage_id')->map(fn ($id): int => (int) $id)->all();

        return view('projects.lots.edit', compact('project', 'lot', 'keystages', 'assignedKeystageIds'));
    }

    public function update(Request $request, Project $project, int $lotId): RedirectResponse
    {
        $this->authorizeProjectAccess($project, 'update');
        $this->findProjectLot($project, $lotId);

        $validated = $request->validate([
            'lot_name' => ['required', 'string', 'max:255'],
            'contract_no' => ['nullable', 'string', 'max:255'],
            'contract_price' => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:9999999999999.99'],
            'keystage_ids' => ['nullable', 'array'],
            'keystage_ids.*' => ['integer', 'distinct'],
        ]);
        $selectedKeystageIds = array_map('intval', $validated['keystage_ids'] ?? []);

        try {
            DB::transaction(function () use ($project, $lotId, $validated, $selectedKeystageIds): void {
                $lot = Lot::query()
                    ->where('project_id', $project->project_id)
                    ->whereKey($lotId)
                    ->lockForUpdate()
                    ->firstOrFail();

                $availableKeystageIds = Keystage::query()
                    ->whereIn('keystage_id', $selectedKeystageIds)
                    ->whereHas('lot', fn (EloquentBuilder $query): EloquentBuilder => $query->where('project_id', $project->project_id))
                    ->pluck('keystage_id')
                    ->map(fn ($id): int => (int) $id);

                if ($availableKeystageIds->count() !== count($selectedKeystageIds)) {
                    throw ValidationException::withMessages([
                        'keystage_ids' => 'Choose keystages assigned to this project.',
                    ]);
                }

                $lot->fill([
                    'lot_name' => $validated['lot_name'],
                    'contract_no' => $validated['contract_no'] ?? null,
                    'contract_price' => $validated['contract_price'],
                ])->save();

                $keystagesToUnassign = Keystage::query()->where('lot_id', $lotId);
                if ($selectedKeystageIds !== []) {
                    $keystagesToUnassign->whereNotIn('keystage_id', $selectedKeystageIds);
                }
                $keystagesToUnassign->update(['lot_id' => null]);

                if ($selectedKeystageIds !== []) {
                    Keystage::query()->whereIn('keystage_id', $selectedKeystageIds)->update(['lot_id' => $lotId]);
                }
            }, 3);
        } catch (QueryException $exception) {
            report($exception);

            return to_route('projects.lots.edit', [$project, $lotId])
                ->withInput()
                ->with('error', 'The lot could not be saved. Please try again.');
        }

        return to_route('projects.show', ['project' => $project->project_id, 'tab' => 'lots'])
            ->with('success', 'Lot updated successfully.');
    }

    private function findProjectLot(Project $project, int $lotId): Lot
    {
        return Lot::query()
            ->where('project_id', $project->project_id)
            ->whereKey($lotId)
            ->firstOrFail();
    }

    private function authorizeProjectAccess(Project $project, string $ability): void
    {
        if (! Schema::hasTable('project_information')) {
            return;
        }

        $bidding = $project->bidding()->first();
        if ($bidding !== null) {
            Gate::authorize($ability, $bidding);
        }
    }

    /** @return array{lot_name: string, contract_no: string, contract_price: string} */
    private function parseLotText(string $text): array
    {
        $fields = ['lot_name' => '', 'contract_no' => '', 'contract_price' => ''];
        if (preg_match('/\b(?:lot|package)\s*(?:no\.?|number|name)?\s*[:#-]?\s*([A-Z0-9]+(?:[-\/.][A-Z0-9]+)*)/i', $text, $match) === 1) {
            $fields['lot_name'] = trim($match[1]);
        }
        if (preg_match('/\bcontract\s*(?:no\.?|number|#)\s*[:#-]?\s*([A-Z0-9][A-Z0-9\/_.()-]{2,})/i', $text, $match) === 1) {
            $fields['contract_no'] = trim($match[1], " \t\n\r\0\x0B.,;:");
        }
        if (preg_match('/\b(?:total\s+contract\s+price|contract\s+price|contract\s+amount)\s*[:#-]?\s*(?:PHP|₱|P)?\s*([0-9][0-9,]*(?:\.\d{1,2})?)/iu', $text, $match) === 1) {
            $fields['contract_price'] = str_replace(',', '', $match[1]);
        }

        return $fields;
    }

    /** @param array<string, mixed> $draft
     * @return array{lot_name: string, contract_no: string, contract_price: string}
     */
    private function normalizeLotFields(array $draft): array
    {
        $fields = [];
        foreach (['lot_name', 'contract_no', 'contract_price'] as $field) {
            $value = $draft[$field] ?? '';
            $fields[$field] = is_scalar($value) ? mb_substr(trim((string) $value), 0, 255) : '';
        }
        if ($fields['contract_price'] !== '') {
            $fields['contract_price'] = preg_replace('/[^0-9.]/', '', str_replace(',', '', $fields['contract_price'])) ?? '';
        }

        return $fields;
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
