<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class OpenAiResponsesClient
{
    public function readPackageDocument(string $apiKey, string $model, string $filename, string $mimeType, string $fileData): Response
    {
        $prompt = 'Read this project package list or package document and return a JSON object with a packages array. Each package may contain only package_num, lot_name, keystage_num, description, package_code, package_type, all as strings. Extract each distinct package. Copy package number, lot name, keystage number, description, code, and type as printed. Never infer missing values; use an empty string for unreadable or absent fields. Ignore headings, totals, and notes.';
        $document = $mimeType === 'application/pdf'
            ? ['type' => 'input_file', 'filename' => $filename, 'file_data' => $fileData, 'detail' => 'high']
            : ['type' => 'input_image', 'image_url' => $fileData, 'detail' => 'high'];
        $payload = [
            'model' => $model,
            'store' => false,
            'max_output_tokens' => 8000,
            'text' => ['format' => ['type' => 'json_object']],
            'input' => [[
                'role' => 'user',
                'content' => [
                    ['type' => 'input_text', 'text' => $prompt],
                    $document,
                ],
            ]],
        ];

        try {
            return $this->request($apiKey)->acceptJson()->post('https://api.openai.com/v1/responses', $payload);
        } catch (ConnectionException) {
            throw new RuntimeException('The OpenAI package-document connection failed.');
        }
    }

    public function readItemDocument(string $apiKey, string $model, string $filename, string $mimeType, string $fileData): Response
    {
        $prompt = 'Read this project item list or product document and return a JSON object with an items array. Each item may contain only item_name, description, item_type, unit, price, supplier_price, all as strings. Extract every distinct item row you can read. Copy values as printed; remove currency symbols and thousands separators from prices. Never invent missing values; return an empty string for unreadable or absent fields. Ignore titles, column headings, totals, and notes.';
        $document = $mimeType === 'application/pdf'
            ? ['type' => 'input_file', 'filename' => $filename, 'file_data' => $fileData, 'detail' => 'high']
            : ['type' => 'input_image', 'image_url' => $fileData, 'detail' => 'high'];
        $payload = [
            'model' => $model,
            'store' => false,
            'max_output_tokens' => 8000,
            'text' => ['format' => ['type' => 'json_object']],
            'input' => [[
                'role' => 'user',
                'content' => [
                    ['type' => 'input_text', 'text' => $prompt],
                    $document,
                ],
            ]],
        ];

        try {
            return $this->request($apiKey)->acceptJson()->post('https://api.openai.com/v1/responses', $payload);
        } catch (ConnectionException) {
            throw new RuntimeException('The OpenAI item-document connection failed.');
        }
    }

    public function readKeystageDocument(string $apiKey, string $model, string $filename, string $mimeType, string $fileData): Response
    {
        $prompt = 'Read this project document and return a JSON object with only these keys: lot_name, keystage_num, description. Return each value as a string. Copy the lot number/name, keystage number, and stage description exactly as printed. Do not infer missing details; use an empty string when a field is absent or unreadable. Ignore unrelated stages or totals.';
        $document = $mimeType === 'application/pdf'
            ? ['type' => 'input_file', 'filename' => $filename, 'file_data' => $fileData, 'detail' => 'high']
            : ['type' => 'input_image', 'image_url' => $fileData, 'detail' => 'high'];
        $payload = [
            'model' => $model,
            'store' => false,
            'max_output_tokens' => 1000,
            'text' => ['format' => ['type' => 'json_object']],
            'input' => [[
                'role' => 'user',
                'content' => [
                    ['type' => 'input_text', 'text' => $prompt],
                    $document,
                ],
            ]],
        ];

        try {
            return $this->request($apiKey)->acceptJson()->post('https://api.openai.com/v1/responses', $payload);
        } catch (ConnectionException) {
            throw new RuntimeException('The OpenAI keystage-document connection failed.');
        }
    }

    public function readLotDocument(string $apiKey, string $model, string $filename, string $mimeType, string $fileData): Response
    {
        $prompt = 'Read this lot or contract document and return a JSON object with only these keys: lot_name, contract_no, contract_price. Return each value as a string. Copy lot number/name, contract number, and contract price exactly as shown. Remove currency symbols and thousands separators from contract_price but preserve decimal places. Do not infer missing values; use an empty string when a field is absent or unreadable. Ignore totals that are not explicitly the contract price.';
        $document = $mimeType === 'application/pdf'
            ? ['type' => 'input_file', 'filename' => $filename, 'file_data' => $fileData, 'detail' => 'high']
            : ['type' => 'input_image', 'image_url' => $fileData, 'detail' => 'high'];
        $payload = [
            'model' => $model,
            'store' => false,
            'max_output_tokens' => 1000,
            'text' => ['format' => ['type' => 'json_object']],
            'input' => [[
                'role' => 'user',
                'content' => [
                    ['type' => 'input_text', 'text' => $prompt],
                    $document,
                ],
            ]],
        ];

        try {
            return $this->request($apiKey)->acceptJson()->post('https://api.openai.com/v1/responses', $payload);
        } catch (ConnectionException) {
            throw new RuntimeException('The OpenAI lot-document connection failed.');
        }
    }

    public function readSchoolDocument(string $apiKey, string $model, string $filename, string $fileData): Response
    {
        $prompt = 'Read this school-list PDF and return a JSON object with one key, schools, containing an array of rows. Each row may contain only School ID, School Name, Municipality, Division, and Region as string values. Copy text as printed. Preserve leading zeroes in IDs. Never infer a missing ID, school name, or location; use an empty string when unreadable. Include rows only when at least a School ID or School Name is visible. Exclude titles, headers, totals, and notes. Do not merge different schools.';
        $payload = [
            'model' => $model,
            'store' => false,
            'max_output_tokens' => 8000,
            'text' => ['format' => ['type' => 'json_object']],
            'input' => [[
                'role' => 'user',
                'content' => [
                    ['type' => 'input_text', 'text' => $prompt],
                    ['type' => 'input_file', 'filename' => $filename, 'file_data' => $fileData, 'detail' => 'high'],
                ],
            ]],
        ];

        try {
            return $this->request($apiKey)->acceptJson()->post('https://api.openai.com/v1/responses', $payload);
        } catch (ConnectionException) {
            throw new RuntimeException('The OpenAI school-document connection failed.');
        }
    }

    public function stream(string $apiKey, array $payload): Response
    {
        try {
            return $this->request($apiKey, true)->accept('text/event-stream')->withOptions(['stream' => true])
                ->post('https://api.openai.com/v1/responses', $payload);
        } catch (ConnectionException) {
            throw new RuntimeException('The OpenAI connection failed.');
        }
    }

    public function searchProductOffers(string $apiKey, string $model, string $productName, ?string $refinement, ?string $referenceUrl, int $maxResults, ?string $description = null): Response
    {
        $payload = [
            'model' => $model,
            'tools' => [['type' => 'web_search', 'search_context_size' => 'medium', 'external_web_access' => true]],
            'include' => ['web_search_call.action.sources'],
            'tool_choice' => 'required',
            'max_output_tokens' => max(2500, $maxResults * 400),
            'store' => false,
            'input' => [
                [
                    'role' => 'system',
                    'content' => ProductResearchPrompt::system(),
                ],
                [
                    'role' => 'user',
                    'content' => ProductResearchPrompt::user($productName, $description, $refinement, $referenceUrl, $maxResults),
                ],
            ],
        ];

        try {
            return $this->request($apiKey)->acceptJson()->post('https://api.openai.com/v1/responses', $payload);
        } catch (ConnectionException) {
            throw new RuntimeException('The OpenAI search connection failed.');
        }
    }

    /** @return array{status: string, message: string} */
    public function testConnection(string $apiKey, string $model, bool $webSearch = false): array
    {
        $payload = [
            'model' => $model,
            'input' => $webSearch ? 'Use web search to find the official OpenAI API documentation. Reply with its URL only.' : 'Reply with OK.',
            'max_output_tokens' => $webSearch ? 1000 : 16,
            'store' => false,
        ];
        if ($webSearch) {
            $payload['tools'] = [['type' => 'web_search']];
            $payload['tool_choice'] = 'required';
        }
        try {
            $response = $this->request($apiKey)->acceptJson()->post('https://api.openai.com/v1/responses', $payload);
        } catch (ConnectionException) {
            return ['status' => 'network_error', 'message' => 'Could not reach OpenAI. Check outbound network access and try again.'];
        }

        if ($response->successful()) {
            if ($webSearch) {
                $searchCompleted = collect($response->json('output', []))->contains(fn (mixed $item): bool => is_array($item) && ($item['type'] ?? null) === 'web_search_call' && ($item['status'] ?? null) === 'completed');
                if (! $searchCompleted || in_array($response->json('status'), ['incomplete', 'failed'], true)) {
                    return ['status' => 'web_search_unverified', 'message' => 'The API accepted the request but did not complete web search. Check the model and web-search access, then retry.'];
                }

                return ['status' => 'success', 'message' => 'OpenAI completed a web search with this model and credential. Product research can use this capability.'];
            }

            return ['status' => 'success', 'message' => 'OpenAI accepted a minimal Responses API request for this model. This does not verify every model feature.'];
        }

        $providerCode = $response->json('error.code');
        $providerType = $response->json('error.type');
        $code = is_string($providerCode) ? $providerCode : (is_string($providerType) ? $providerType : null);

        if ($response->status() === 401) {
            return ['status' => 'invalid_credentials', 'message' => 'OpenAI rejected this API key. Check the key and replace it if needed.'];
        }

        if ($response->status() === 403) {
            return ['status' => 'insufficient_permissions', 'message' => 'The key is recognized, but this project or organization cannot use the requested API capability.'];
        }

        if ($response->status() === 429) {
            $quotaCodes = ['credit_balance_exhausted', 'insufficient_quota', 'billing_hard_limit_reached', 'billing_not_active'];
            if (in_array($code, $quotaCodes, true)) {
                return ['status' => 'quota_or_billing', 'message' => 'OpenAI API credits are exhausted or billing is inactive. Add credits to the API project or use a funded project key.'];
            }

            return ['status' => 'rate_limited', 'message' => 'OpenAI rate-limited the connection test. Wait briefly and try again.'];
        }

        if (in_array($code, ['model_not_found', 'unsupported_model'], true)) {
            return ['status' => 'model_unavailable', 'message' => 'The credential was accepted, but the selected model is unavailable to this project.'];
        }
        if ($webSearch && $response->status() === 400) {
            return ['status' => 'web_search_unavailable', 'message' => 'OpenAI rejected the web-search request. Select a model with Responses API web-search support and verify project access.'];
        }

        if ($response->serverError()) {
            return ['status' => 'provider_outage', 'message' => 'OpenAI returned a temporary server error. Try again later.'];
        }

        return ['status' => 'request_rejected', 'message' => 'OpenAI rejected the test request. Check model access and request limits.'];
    }

    private function request(string $apiKey, bool $stream = false): PendingRequest
    {
        $request = Http::withToken($apiKey)->timeout((int) config('services.openai.assistant_timeout', 90));

        return $stream ? $request : $request->connectTimeout(10);
    }
}
