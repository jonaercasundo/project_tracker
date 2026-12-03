<?php

namespace App\Http\Requests;

class UpdateUnfiledFolderNameRequest extends BiddingDocumentRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120', 'not_regex:/[\x00-\x1f\x7f]/u'],
        ];
    }
}
