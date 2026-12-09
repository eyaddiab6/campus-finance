<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\FinancialRecord;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class FinancialRecordController extends Controller
{
    // Display all financial records
    public function index()
    {
        return response()->json(
            FinancialRecord::latest('transaction_date')->get()
        );
    }

    // Create an income or expense record
    public function store(Request $request)
    {
        $validated = $request->validate([
            'department' => 'required|string|max:255',
            'type' => ['required', Rule::in(['income', 'expense'])],
            'category' => 'required|string|max:255',
            'description' => 'required|string|max:1000',
            'amount' => 'required|numeric|gt:0',
            'transaction_date' => 'required|date',
        ]);

        $record = FinancialRecord::create($validated);

        return response()->json([
            'message' => 'Financial record created successfully.',
            'record' => $record,
        ], 201);
    }

    // Display one financial record
    public function show(FinancialRecord $financial_record)
    {
        return response()->json($financial_record);
    }

    // Update a financial record
    public function update(Request $request, FinancialRecord $financial_record)
    {
        $validated = $request->validate([
            'department' => 'sometimes|required|string|max:255',
            'type' => ['sometimes', 'required', Rule::in(['income', 'expense'])],
            'category' => 'sometimes|required|string|max:255',
            'description' => 'sometimes|required|string|max:1000',
            'amount' => 'sometimes|required|numeric|gt:0',
            'transaction_date' => 'sometimes|required|date',
        ]);

        $financial_record->update($validated);

        return response()->json([
            'message' => 'Financial record updated successfully.',
            'record' => $financial_record->fresh(),
        ]);
    }

    // Delete a financial record
    public function destroy(FinancialRecord $financial_record)
    {
        $financial_record->delete();

        return response()->json([
            'message' => 'Financial record deleted successfully.',
        ]);
    }

    // Generate a departmental budget summary for a month
    public function summary($year, $month)
    {
        if (
            !ctype_digit((string) $year) ||
            !ctype_digit((string) $month) ||
            (int) $year < 2020 ||
            (int) $year > 2100 ||
            (int) $month < 1 ||
            (int) $month > 12
        ) {
            return response()->json([
                'message' => 'Invalid month or year.',
            ], 422);
        }

        $records = FinancialRecord::whereYear('transaction_date', $year)
            ->whereMonth('transaction_date', $month)
            ->get();

        $totalIncome = (float) $records
            ->where('type', 'income')->sum('amount');

        $totalExpenses = (float) $records
            ->where('type', 'expense')->sum('amount');

        $departmentSummary = $records
            ->groupBy('department')
            ->map(function ($departmentRecords, $department) {
                $income = (float) $departmentRecords
                    ->where('type', 'income')->sum('amount');

                $expenses = (float) $departmentRecords
                    ->where('type', 'expense')->sum('amount');

                return [
                    'department' => $department,
                    'total_income' => $income,
                    'total_expenses' => $expenses,
                    'balance' => $income - $expenses,
                ];
            })
            ->values();

        return response()->json([
            'year' => (int) $year,
            'month' => (int) $month,
            'total_income' => $totalIncome,
            'total_expenses' => $totalExpenses,
            'net_balance' => $totalIncome - $totalExpenses,
            'department_summary' => $departmentSummary,
        ]);
    }
}
