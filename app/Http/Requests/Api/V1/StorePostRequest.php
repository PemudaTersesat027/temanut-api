<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StorePostRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'body' => ['required', 'string', 'max:500', 'regex:/\S/u'],
            'kind' => ['required', Rule::in(['general', 'question', 'achievement', 'resource', 'poll'])],
            'category' => ['required', Rule::in(['general', 'discussion', 'achievement', 'material', 'information', 'community_news'])],
            'visibility' => ['required', Rule::in(['public', 'followers', 'group'])],
            'group_id' => ['required_if:visibility,group', 'prohibited_unless:visibility,group', 'nullable', 'string', 'max:30'],
            'attachment_ids' => ['nullable', 'array', 'list', 'max:5'],
            'attachment_ids.*' => ['required', 'string', 'max:30', 'distinct'],
            'poll' => ['required_if:kind,poll', 'prohibited_unless:kind,poll', 'nullable', 'array:question,options,closes_at'],
            'poll.question' => ['required_if:kind,poll', 'string', 'max:250', 'regex:/\S/u'],
            'poll.options' => ['required_if:kind,poll', 'array', 'list', 'min:2', 'max:6'],
            'poll.options.*' => ['required', 'string', 'max:100', 'distinct', 'regex:/\S/u'],
            'poll.closes_at' => ['nullable', 'date', 'after:now'],
        ];
    }
}
