<?php

namespace App\Http\Requests\Admin;

use App\Domains\Agent\Enums\AgentStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ReviewAgentRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user()?->can('review_agents') || $this->user()?->hasRole('super_admin');
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'agent_status' => [
                'required',
                'string',
                Rule::in([
                    AgentStatus::APPROVED->value,
                    AgentStatus::REJECTED->value,
                    AgentStatus::CORRECTION_REQUIRED->value,
                ]),
            ],
            'feedback' => [
                'nullable',
                'string',
                'max:2000',
                Rule::requiredIf(fn () => in_array($this->input('agent_status'), [
                    AgentStatus::REJECTED->value,
                    AgentStatus::CORRECTION_REQUIRED->value,
                ], true)),
            ],
        ];
    }
}
