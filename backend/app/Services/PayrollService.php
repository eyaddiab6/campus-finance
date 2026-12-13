<?php

namespace App\Services;

use App\Models\Department;
use App\Models\Employee;
use App\Models\PayrollRecord;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PayrollService
{
    public function generate(User $actor, array $data, string $key): array
    {
        // This hint is read outside the financial transaction, then revalidated under locks.
        $hint = Employee::withTrashed()->findOrFail($data['employeeId']);

        return DB::transaction(function () use ($actor, $hint, $data, $key): array {
            User::query()->whereKey($actor->id)->lockForUpdate()->firstOrFail();
            $existing = PayrollRecord::query()->where('created_by', $actor->id)->where('idempotency_key', $key)->lockForUpdate()->first();
            if ($existing) {
                if ($existing->employee_id !== $hint->id || $existing->month !== $data['month'] || Money::cents($existing->shift_allowance) !== Money::cents($data['shiftAllowance']) || Money::cents($existing->deductions) !== Money::cents($data['deductions'])) {
                    throw new \DomainException('This request key was already used for different payroll details.');
                }

                return ['record' => $existing->load('department'), 'replayed' => true];
            }
            $department = Department::query()->whereKey($hint->department_id)->lockForUpdate()->firstOrFail();
            $employee = Employee::withTrashed()->whereKey($hint->id)->lockForUpdate()->firstOrFail();
            if ($employee->trashed() || ! $employee->active) {
                throw ValidationException::withMessages(['employeeId' => 'Select an active employee.']);
            }
            if ($employee->department_id !== $department->id) {
                throw new \DomainException('The employee changed departments. Reload and retry.');
            }
            if (! $department->active) {
                throw new \DomainException('This department is inactive.');
            }
            if ($employee->payrollRecords()->where('month', $data['month'])->lockForUpdate()->exists()) {
                throw new \DomainException('Payroll for this employee and month already exists.');
            }
            $net = Money::cents($employee->base_salary) + Money::cents($data['shiftAllowance']) - Money::cents($data['deductions']);
            if ($net < 0) {
                throw ValidationException::withMessages(['deductions' => 'Deductions cannot exceed the employee total salary.']);
            }
            $record = PayrollRecord::query()->create([
                'employee_id' => $employee->id, 'department_id' => $department->id,
                'employee_name' => $employee->full_name, 'employee_code' => $employee->code,
                'month' => $data['month'], 'base_salary' => $employee->base_salary,
                'shift_allowance' => Money::decimal(Money::cents($data['shiftAllowance'])),
                'deductions' => Money::decimal(Money::cents($data['deductions'])), 'net_salary' => Money::decimal($net),
                'status' => 'pending', 'created_by' => $actor->id, 'idempotency_key' => $key,
            ]);

            return ['record' => $record->load('department'), 'replayed' => false];
        }, attempts: 3);
    }

    public function pay(User $actor, PayrollRecord $record): PayrollRecord
    {
        return DB::transaction(function () use ($actor, $record): PayrollRecord {
            $department = Department::query()->whereKey($record->department_id)->lockForUpdate()->firstOrFail();
            $locked = PayrollRecord::query()->whereKey($record->id)->lockForUpdate()->firstOrFail();
            if ($locked->status === 'paid') {
                return $locked->load('department');
            }
            if (! $department->active) {
                throw new \DomainException('This department is inactive.');
            }
            if (app(DepartmentFinanceService::class)->balanceCents($department) < Money::cents($locked->net_salary)) {
                throw new \DomainException('Insufficient department funds to pay this salary.');
            }
            $locked->update(['status' => 'paid', 'paid_at' => now(), 'paid_by' => $actor->id]);

            return $locked->load('department');
        }, attempts: 3);
    }

    public function query(array $filters)
    {
        return PayrollRecord::query()->with('department')
            ->when($filters['month'] ?? null, fn ($q, $v) => $q->where('month', $v))
            ->when($filters['departmentId'] ?? null, fn ($q, $v) => $q->where('department_id', $v))
            ->when($filters['employeeId'] ?? null, fn ($q, $v) => $q->where('employee_id', $v))
            ->when($filters['search'] ?? null, fn ($q, $v) => $q->where(fn ($q) => $q->where('employee_name', 'like', '%'.$v.'%')->orWhere('employee_code', 'like', '%'.$v.'%')));
    }

    public function summary(array $filters): array
    {
        $total = $pending = $paid = $count = 0;
        foreach ($this->query($filters)->without('department')->cursor() as $record) {
            $cents = Money::cents($record->net_salary);
            $total += $cents;
            if ($record->status === 'paid') {
                $paid += $cents;
            } else {
                $pending += $cents;
            }
            $count++;
        }

        return ['totalPayroll' => DepartmentFinanceService::number($total), 'pendingPayroll' => DepartmentFinanceService::number($pending), 'paidPayroll' => DepartmentFinanceService::number($paid), 'recordCount' => $count];
    }
}
