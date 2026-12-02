<?php

namespace App\Http\Controllers;

use App\Models\AiActivity;
use App\Models\CatalogItem;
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

class ProjectItemsImportController extends Controller
{
    public function options(Request $request, Project $project): JsonResponse
    {
        $this->authorizeProjectUpdate($project);
        $validated = $request->validate(['q' => ['nullable', 'string', 'max:255']]);
        $search = trim($validated['q'] ?? '');
        $projectItems = collect();
        $itemColumns = Schema::hasTable('item') ? Schema::getColumnListing('item') : [];
        if (in_array('project_id', $itemColumns, true) && in_array('item_name', $itemColumns, true)) {
            $itemQuery = DB::table('item')->where('project_id', $project->project_id);
            if ($search !== '') {
                $itemQuery->where(function ($query) use ($search, $itemColumns): void {
                    $query->where('item_name', 'like', '%'.$search.'%');
                    if (in_array('item_id', $itemColumns, true)) {
                        $query->orWhere('item_id', 'like', '%'.$search.'%');
                    }
                });
            }
            $descriptionColumn = in_array('description', $itemColumns, true) ? 'description' : (in_array('item_description', $itemColumns, true) ? 'item_description' : null);
            $typeColumn = in_array('item_type', $itemColumns, true) ? 'item_type' : (in_array('type', $itemColumns, true) ? 'type' : null);
            $projectItems = $itemQuery->orderBy('item_name')->limit(10)->get()->map(fn (object $item): array => [
                'id' => 'project-'.$item->item_id,
                'item_id' => (string) $item->item_id,
                'item_name' => $item->item_name,
                'description' => $descriptionColumn !== null ? ($item->{$descriptionColumn} ?? '') : '',
                'item_type' => $typeColumn !== null ? ($item->{$typeColumn} ?? '') : '',
                'unit' => $item->unit ?? '',
                'price' => (string) ($item->price ?? ''),
                'supplier_price' => (string) ($item->supplier_price ?? ''),
            ]);
        }

        $catalogQuery = CatalogItem::query()->where('active', true);
        if ($search !== '') {
            $catalogQuery->where(function ($query) use ($search): void {
                $query->where('item_name', 'like', '%'.$search.'%')
                    ->orWhere('item_id', 'like', '%'.$search.'%');
            });
        }
        $catalogItems = $catalogQuery->orderBy('item_name')->limit(10)->get([
            'item_id', 'item_name', 'description', 'unit', 'price', 'supplier_price',
        ])->map(fn (CatalogItem $item): array => [
            'id' => 'catalog-'.$item->item_id,
            'item_id' => $item->item_id,
            'item_name' => $item->item_name,
            'description' => $item->description ?? '',
            'item_type' => '',
            'unit' => $item->unit ?? '',
            'price' => (string) $item->price,
            'supplier_price' => (string) $item->supplier_price,
        ]);
        $options = $projectItems->concat($catalogItems)->unique(fn (array $item): string => mb_strtolower($item['item_name']))->take(10)->values();

        return response()->json(['options' => $options])->header('Cache-Control', 'private, no-store');
    }

    public function store(Request $request, Project $project): JsonResponse
    {
        $this->authorizeProjectUpdate($project);
        $validated = $request->validate([
            'items' => ['required', 'array', 'min:1', 'max:500'],
            'items.*.item_name' => ['required', 'string', 'max:255'],
            'items.*.description' => ['nullable', 'string', 'max:10000'],
            'items.*.item_type' => ['nullable', 'string', 'max:255'],
            'items.*.unit' => ['nullable', 'string', 'max:255'],
            'items.*.price' => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:9999999999999.99'],
            'items.*.supplier_price' => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:9999999999999.99'],
        ]);

        $itemColumns = Schema::getColumnListing('item');
        $createdItemIds = DB::transaction(function () use ($validated, $project, $itemColumns): array {
            $itemIds = [];
            foreach ($validated['items'] as $item) {
                $values = [
                    'project_id' => $project->project_id,
                    'item_name' => trim($item['item_name']),
                    'description' => $item['description'] ?? null,
                    'item_description' => $item['description'] ?? null,
                    'item_type' => $item['item_type'] ?? null,
                    'type' => $item['item_type'] ?? null,
                    'unit' => $item['unit'] ?? null,
                    'price' => $item['price'] ?? null,
                    'supplier_price' => $item['supplier_price'] ?? null,
                    'active' => 1,
                ];
                $values = array_intersect_key($values, array_flip($itemColumns));
                $itemIds[] = DB::table('item')->insertGetId($values, 'item_id');
            }

            return $itemIds;
        }, 3);

        return response()->json(['created' => count($createdItemIds), 'item_ids' => $createdItemIds], 201);
    }

    public function scan(Request $request, Project $project, ProjectDocumentOcr $ocr, AiProviderConfiguration $configuration, OpenAiResponsesClient $client): JsonResponse
    {
        $this->authorizeProjectUpdate($project);
        $validated = $request->validate([
            'file' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png,webp', 'extensions:pdf,jpg,jpeg,png,webp', 'max:20480'],
        ]);
        $file = $validated['file'];
        $items = $this->parseItemRows($ocr->extract($file));
        if ($items !== []) {
            return response()->json(['reader' => 'ocr', 'items' => $items]);
        }

        abort_unless($configuration->isEnabled(), 503, 'OCR could not read item names and AI document reading is disabled. Ask an administrator to enable AI Provider Settings.');
        $apiKey = $configuration->apiKey();
        abort_if($apiKey === null, 503, 'OCR could not read any item names. Add an OpenAI key in AI Provider Settings to use the AI reader.');
        abort_if($configuration->monthlyLimitReached(), 429, 'The system monthly AI token limit has been reached.');

        $mimeType = $file->getMimeType() ?: 'application/pdf';
        $fileData = 'data:'.$mimeType.';base64,'.base64_encode(file_get_contents($file->getRealPath()));
        try {
            $response = $client->readItemDocument($apiKey, $configuration->model(), basename($file->getClientOriginalName()), $mimeType, $fileData);
        } catch (\Throwable $exception) {
            Log::warning('AI item document reading failed.', ['exception' => $exception::class]);
            $this->recordAiActivity($request, $configuration, 'failed');

            return response()->json(['message' => 'The AI service could not read this document. Check AI Provider Settings or try a clearer file.'], 502);
        }
        if (! $response->successful()) {
            Log::warning('AI item document request was rejected.', ['status' => $response->status(), 'request_id' => $response->header('x-request-id')]);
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

            return response()->json(['message' => 'The AI could not identify items in this document. Try a clearer file.'], 422);
        }

        $aiItemRows = $draft['items'] ?? null;
        $items = $this->normalizeItemRows(is_array($aiItemRows) ? $aiItemRows : []);
        $this->recordAiActivity($request, $configuration, 'completed', $response->json('usage.input_tokens'), $response->json('usage.output_tokens'), $configuration->model(), $response->header('x-request-id'));
        if ($items === []) {
            return response()->json(['message' => 'The AI could not identify item names in this document. Add the items manually or try a clearer file.'], 422);
        }

        return response()->json(['reader' => 'ai', 'items' => $items]);
    }

    private function authorizeProjectUpdate(Project $project): void
    {
        if (Schema::hasTable('project_information') && ($bidding = $project->bidding()->first()) !== null) {
            Gate::authorize('update', $bidding);
        }
    }

    /** @return array<int, array{item_name: string, description: string, item_type: string, unit: string, price: string, supplier_price: string}> */
    private function parseItemRows(string $text): array
    {
        $lines = preg_split('/\R/u', trim($text)) ?: [];
        $tableItems = $this->parseItemTable($lines);
        if ($tableItems !== []) {
            return $tableItems;
        }

        $blocks = preg_split('/(?=^\s*(?:item\s*name|name)\s*[:=-])/im', trim($text)) ?: [];
        $items = [];
        foreach ($blocks as $block) {
            if (preg_match('/^\s*(?:item\s*name|name)\s*[:=-]\s*(.+)$/im', $block, $match) !== 1) {
                continue;
            }
            $items[] = [
                'item_name' => trim($match[1]),
                'description' => $this->labelValue($block, ['description', 'item description']),
                'item_type' => $this->labelValue($block, ['type', 'category', 'item type']),
                'unit' => $this->labelValue($block, ['unit', 'unit of measurement']),
                'price' => $this->priceValue($block, ['selling price', 'unit price', 'price']),
                'supplier_price' => $this->priceValue($block, ['supplier price', 'supplier cost']),
            ];
        }

        return array_slice($items, 0, 500);
    }

    /** @param array<int, string> $lines
     * @return array<int, array{item_name: string, description: string, item_type: string, unit: string, price: string, supplier_price: string}>
     */
    private function parseItemTable(array $lines): array
    {
        foreach ($lines as $headerIndex => $line) {
            $headers = preg_split('/\t+|\s{2,}|\s*\|\s*/u', trim($line)) ?: [];
            if (count($headers) < 2) {
                continue;
            }
            $normalizedHeaders = array_map(fn (string $header): string => mb_strtolower(trim($header)), $headers);
            $nameIndex = collect($normalizedHeaders)->search(fn (string $header): bool => preg_match('/^(?:item(?:\s+name)?|name)$/i', $header) === 1);
            if ($nameIndex === false) {
                continue;
            }

            $descriptionIndex = collect($normalizedHeaders)->search(fn (string $header): bool => str_contains($header, 'description'));
            $typeIndex = collect($normalizedHeaders)->search(fn (string $header): bool => str_contains($header, 'type') || str_contains($header, 'category'));
            $unitIndex = collect($normalizedHeaders)->search(fn (string $header): bool => str_contains($header, 'unit'));
            $supplierPriceIndex = collect($normalizedHeaders)->search(fn (string $header): bool => str_contains($header, 'supplier') && str_contains($header, 'price'));
            $priceIndex = collect($normalizedHeaders)->search(fn (string $header): bool => str_contains($header, 'price') && ! str_contains($header, 'supplier'));
            $items = [];

            foreach (array_slice($lines, $headerIndex + 1) as $rowLine) {
                if (trim($rowLine) === '' || preg_match('/^\s*[-|+\s]+$/', $rowLine) === 1) {
                    continue;
                }
                $cells = preg_split('/\t+|\s{2,}|\s*\|\s*/u', trim($rowLine)) ?: [];
                if (! isset($cells[$nameIndex]) || trim($cells[$nameIndex]) === '') {
                    continue;
                }
                $items[] = [
                    'item_name' => trim($cells[$nameIndex]),
                    'description' => is_int($descriptionIndex) ? trim($cells[$descriptionIndex] ?? '') : '',
                    'item_type' => is_int($typeIndex) ? trim($cells[$typeIndex] ?? '') : '',
                    'unit' => is_int($unitIndex) ? trim($cells[$unitIndex] ?? '') : '',
                    'price' => is_int($priceIndex) ? $this->normalizePrice($cells[$priceIndex] ?? '') : '',
                    'supplier_price' => is_int($supplierPriceIndex) ? $this->normalizePrice($cells[$supplierPriceIndex] ?? '') : '',
                ];
                if (count($items) >= 500) {
                    break;
                }
            }

            if ($items !== []) {
                return $items;
            }
        }

        return [];
    }

    /** @param array<int, string> $labels */
    private function labelValue(string $text, array $labels): string
    {
        foreach ($labels as $label) {
            if (preg_match('/^\s*'.preg_quote($label, '/').'\s*[:=-]\s*(.+)$/im', $text, $match) === 1) {
                return mb_substr(trim($match[1]), 0, 10000);
            }
        }

        return '';
    }

    /** @param array<int, string> $labels */
    private function priceValue(string $text, array $labels): string
    {
        $value = $this->labelValue($text, $labels);
        $value = preg_replace('/[^0-9.]/', '', $value) ?? '';

        return preg_match('/^\d+(?:\.\d{1,2})?$/', $value) === 1 ? $value : '';
    }

    /** @param array<mixed> $draft
     * @return array<int, array{item_name: string, description: string, item_type: string, unit: string, price: string, supplier_price: string}>
     */
    private function normalizeItemRows(array $draft): array
    {
        return collect($draft)->filter(fn (mixed $row): bool => is_array($row))
            ->map(fn (array $row): array => [
                'item_name' => $this->scalarValue($row['item_name'] ?? $row['name'] ?? '', 255),
                'description' => $this->scalarValue($row['description'] ?? $row['item_description'] ?? '', 10000),
                'item_type' => $this->scalarValue($row['item_type'] ?? $row['type'] ?? $row['category'] ?? '', 255),
                'unit' => $this->scalarValue($row['unit'] ?? '', 255),
                'price' => $this->normalizePrice($row['price'] ?? $row['selling_price'] ?? ''),
                'supplier_price' => $this->normalizePrice($row['supplier_price'] ?? ''),
            ])
            ->filter(fn (array $row): bool => $row['item_name'] !== '')
            ->take(500)->values()->all();
    }

    private function scalarValue(mixed $value, int $limit): string
    {
        return is_scalar($value) ? mb_substr(trim((string) $value), 0, $limit) : '';
    }

    private function normalizePrice(mixed $value): string
    {
        $price = is_scalar($value) ? preg_replace('/[^0-9.]/', '', (string) $value) : '';

        return is_string($price) && preg_match('/^\d+(?:\.\d{1,2})?$/', $price) === 1 ? $price : '';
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
