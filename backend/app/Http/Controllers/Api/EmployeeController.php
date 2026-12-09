<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Employee;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class EmployeeController extends Controller
{
    // Get all employees
    public function index()
    {
        return response()->json(Employee::all());
    }

    // Add a new employee
    public function store(Request $request)
    {
        $validated = $request->validate([
            'employee_code' => 'required|string|max:255|unique:employees,employee_code',
            'full_name' => 'required|string|max:255',
            'email' => 'nullable|email|max:255|unique:employees,email',
            'position' => 'required|string|max:255',
            'department' => 'required|string|max:255',
            'base_salary' => 'required|numeric|min:0',
            'employment_status' => 'sometimes|string|max:50',
        ]);

        $employee = Employee::create($validated);

        return response()->json([
            'message' => 'Employee created successfully.',
            'employee' => $employee
        ], 201);
    }

    // Get one employee
    public function show(Employee $employee)
    {
        return response()->json($employee);
    }

    // Update an employee
    public function update(Request $request, Employee $employee)
    {
        $validated = $request->validate([
            'employee_code' => [
                'sometimes', 'required', 'string', 'max:255',
                Rule::unique('employees', 'employee_code')->ignore($employee->id),
            ],
            'full_name' => 'sometimes|required|string|max:255',
            'email' => [
                'nullable', 'email', 'max:255',
                Rule::unique('employees', 'email')->ignore($employee->id),
            ],
            'position' => 'sometimes|required|string|max:255',
            'department' => 'sometimes|required|string|max:255',
            'base_salary' => 'sometimes|required|numeric|min:0',
            'employment_status' => 'sometimes|string|max:50',
        ]);

        $employee->update($validated);

        return response()->json([
            'message' => 'Employee updated successfully.',
            'employee' => $employee
        ]);
    }

    // Delete an employee
    public function destroy(Employee $employee)
    {
        $employee->delete();

        return response()->json([
            'message' => 'Employee deleted successfully.'
        ]);
    }
}
