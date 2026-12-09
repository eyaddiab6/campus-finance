<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Models\PayrollRecord;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class PayrollRecordController extends Controller
{
    // Display all payroll records
    public function index()
    {
        return response()->json(
            PayrollRecord::with('employee')->latest()->get()
        );
    }

    // Create a payroll record
    public function store(Request $request)
    {
        $validated = $request->validate([
            'employee_id' => 'required|exists:employees,id',
            'payroll_month' => 'required|integer|between:1,12',
            'payroll_year' => 'required|integer|min:2020|max:2100',
            'allowances' => 'sometimes|numeric|min:0',
            'deductions' => 'sometimes|numeric|min:0',
            'payment_status' => [
                'sometimes',
                Rule::in(['pending', 'paid']),
            ],
        ]);

        $employee = Employee::findOrFail($validated['employee_id']);

        $baseSalary = (float) $employee->base_salary;
        $allowances = (float) ($validated['allowances'] ?? 0);
        $deductions = (float) ($validated['deductions'] ?? 0);

        if ($deductions > $baseSalary + $allowances) {
            return response()->json([
                'message' => 'Deductions cannot exceed the total salary.'
            ], 422);
        }

        $netSalary = $baseSalary + $allowances - $deductions;

        $payroll = PayrollRecord::create([
            ...$validated,
            'base_salary' => $baseSalary,
            'allowances' => $allowances,
            'deductions' => $deductions,
            'net_salary' => $netSalary,
            'payment_status' => $validated['payment_status'] ?? 'pending',
        ]);

        return response()->json([
            'message' => 'Payroll record created successfully.',
            'payroll' => $payroll->load('employee'),
        ], 201);
    }

    // Display one payroll record
    public function show(PayrollRecord $payroll_record)
    {
        return response()->json(
            $payroll_record->load('employee')
        );
    }

    // Update a payroll record
    public function update(Request $request, PayrollRecord $payroll_record)
    {
        $validated = $request->validate([
            'employee_id' => 'sometimes|required|exists:employees,id',
            'payroll_month' => 'sometimes|required|integer|between:1,12',
            'payroll_year' => 'sometimes|required|integer|min:2020|max:2100',
            'allowances' => 'sometimes|required|numeric|min:0',
            'deductions' => 'sometimes|required|numeric|min:0',
            'payment_status' => [
                'sometimes',
                'required',
                Rule::in(['pending', 'paid']),
            ],
        ]);

        $employeeId = $validated['employee_id'] ?? $payroll_record->employee_id;
        $employee = Employee::findOrFail($employeeId);

        $baseSalary = (float) $employee->base_salary;
        $allowances = (float) ($validated['allowances'] ?? $payroll_record->allowances);
        $deductions = (float) ($validated['deductions'] ?? $payroll_record->deductions);

        if ($deductions > $baseSalary + $allowances) {
            return response()->json([
                'message' => 'Deductions cannot exceed the total salary.'
            ], 422);
        }

        $payroll_record->update([
            ...$validated,
            'base_salary' => $baseSalary,
            'allowances' => $allowances,
            'deductions' => $deductions,
            'net_salary' => $baseSalary + $allowances - $deductions,
        ]);

        return response()->json([
            'message' => 'Payroll record updated successfully.',
            'payroll' => $payroll_record->fresh()->load('employee'),
        ]);
    }

    // Delete a payroll record
    public function destroy(PayrollRecord $payroll_record)
    {
        $payroll_record->delete();

        return response()->json([
            'message' => 'Payroll record deleted successfully.'
        ]);
    }

    // Generate a monthly JSON salary report
    public function report($year, $month)
    {
        if (
            !is_numeric($year) ||
            !is_numeric($month) ||
            (int) $year < 2020 ||
            (int) $year > 2100 ||
            (int) $month < 1 ||
            (int) $month > 12
        ) {
            return response()->json([
                'message' => 'Invalid month or year.'
            ], 422);
        }

        $records = PayrollRecord::with('employee')
            ->where('payroll_year', $year)
            ->where('payroll_month', $month)
            ->get();

        return response()->json([
            'report' => [
                'month' => (int) $month,
                'year' => (int) $year,
                'number_of_employees' => $records->count(),
                'total_base_salary' => $records->sum('base_salary'),
                'total_allowances' => $records->sum('allowances'),
                'total_deductions' => $records->sum('deductions'),
                'total_net_salary' => $records->sum('net_salary'),
            ],
            'payroll_records' => $records,
        ]);
    }
}
