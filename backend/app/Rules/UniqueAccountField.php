<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Facades\DB;

class UniqueAccountField implements ValidationRule
{
    public function __construct(private readonly string $field, private readonly ?int $ignoreId = null)
    {
        if (! in_array($field, ['email', 'username'], true)) {
            throw new \InvalidArgumentException('Unsupported identity field.');
        }
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (DB::table('users')->whereRaw('LOWER('.$this->field.') = ?', [strtolower($value)])
            ->when($this->ignoreId !== null, fn ($q) => $q->where('id', '<>', $this->ignoreId))->exists()) {
            $fail('This '.$attribute.' is already registered.');
        }
    }
}
