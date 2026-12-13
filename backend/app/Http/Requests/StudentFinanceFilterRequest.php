<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StudentFinanceFilterRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        if (! $user || ! in_array($user->role, ['student', 'accounting', 'admin'], true)) {
            return false;
        }
        if ($user->role === 'student' && $this->filled('studentId')) {
            return is_scalar($this->input('studentId')) && (string) $this->input('studentId') === (string) $user->id;
        }

        return true;
    }

    public function rules(): array
    {
        return ['studentId' => ['sometimes', 'nullable', 'integer', 'min:1', Rule::exists('users', 'id')->where('role', 'student')],
            'page' => ['sometimes', 'integer', 'min:1'], 'search' => ['sometimes', 'nullable', 'string', 'max:100'],
            'status' => ['sometimes', 'nullable', Rule::in(['unpaid', 'paid', 'cancelled'])],
            'type' => ['sometimes', 'nullable', Rule::in(['tuition', 'meal-plan'])],
            'source' => ['sometimes', 'nullable', Rule::in(['invoice-payment', 'meal-plan-wallet'])],
            'from' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'to' => ['sometimes', 'nullable', 'date_format:Y-m-d', ...($this->filled('from') ? ['after_or_equal:from'] : [])]];
    }
}
