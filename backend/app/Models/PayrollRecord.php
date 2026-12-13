<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PayrollRecord extends Model
{
    use HasUuids;

    protected $fillable = ['employee_id', 'department_id', 'employee_name', 'employee_code', 'month', 'base_salary', 'shift_allowance', 'deductions', 'net_salary', 'status', 'idempotency_key', 'created_by', 'paid_at', 'paid_by'];

    protected function casts(): array
    {
        return ['base_salary' => 'decimal:2', 'shift_allowance' => 'decimal:2', 'deductions' => 'decimal:2', 'net_salary' => 'decimal:2', 'paid_at' => 'datetime'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class)->withTrashed();
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function payer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'paid_by');
    }
}
