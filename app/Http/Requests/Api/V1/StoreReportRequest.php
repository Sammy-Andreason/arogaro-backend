<?php

namespace App\Http\Requests\Api\V1;

use App\Enums\ReportReason;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreReportRequest extends FormRequest
{
    /**
     * Whether the member exists, and that it isn't the requester, is enforced by {@see User::report()} so every caller
     * gets the same rules and messages.
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'member_id' => ['required', 'integer'],
            'reason' => ['required', Rule::enum(ReportReason::class)],
            'details' => ['nullable', 'string', 'max:'.config('safety.report_details_max_length'), 'required_if:reason,'.ReportReason::Other->value],
            'block' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'details.required_if' => 'Tell us what happened.',
        ];
    }
}
