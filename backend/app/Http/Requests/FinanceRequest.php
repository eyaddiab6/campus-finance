<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Validator;

abstract class FinanceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return in_array($this->user()?->role, ['accounting', 'admin'], true);
    }

    public static function amountRules(bool $positive = true): array
    {
        // Decimal strings avoid accepting an already imprecise float or scientific notation.
        return ['required', 'string', 'regex:/\A(?:0|[1-9][0-9]{0,7})(?:\.[0-9]{1,2})?\z/', 'numeric', $positive ? 'gt:0' : 'min:0'];
    }

    public function requestKey(): string
    {
        $value = ['Idempotency-Key' => $this->header('Idempotency-Key')];
        Validator::make($value, ['Idempotency-Key' => ['required', 'uuid']])->validate();

        return strtolower($value['Idempotency-Key']);
    }
}
