<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FinancialRecord extends Model
{
    use HasUuids;

    protected $fillable = ['department_id', 'kind', 'category', 'amount', 'date', 'description', 'idempotency_key', 'created_by', 'voided_at', 'voided_by'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'date' => 'date', 'voided_at' => 'datetime'];
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function voider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'voided_by');
    }
}
