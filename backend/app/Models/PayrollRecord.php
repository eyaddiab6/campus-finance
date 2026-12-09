<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PayrollRecord extends Model
{
    protected $fillable = [
        'employee_id',
        'payroll_month',
        'payroll_year',
        'base_salary',
        'allowances',
        'deductions',
        'net_salary',
        'payment_status',
    ];

    protected function casts(): array
    {
        return [
            'payroll_month' => 'integer',
            'payroll_year' => 'integer',
            'base_salary' => 'decimal:2',
            'allowances' => 'decimal:2',
            'deductions' => 'decimal:2',
            'net_salary' => 'decimal:2',
        ];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }
}
