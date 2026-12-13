<?php

namespace Database\Seeders;

use App\Models\Department;
use App\Models\Employee;
use Illuminate\Database\Seeder;

class DepartmentFinanceSeeder extends Seeder
{
    public function run(): void
    {
        $cafeteria = Department::query()->firstOrCreate(['code' => Department::CAFETERIA_CODE], ['name' => 'Campus Cafeteria', 'active' => true]);
        Department::query()->firstOrCreate(['code' => 'CAMPUS'], ['name' => 'Campus Administration', 'active' => true]);
        foreach ([['EMP001', 'Mohamed Ahmed', '6000.00'], ['EMP002', 'Hassan Ali', '5500.00']] as [$code, $name, $salary]) {
            Employee::withTrashed()->firstOrCreate(['code' => $code], ['department_id' => $cafeteria->id, 'full_name' => $name, 'base_salary' => $salary, 'active' => true]);
        }
        // Financial allocations and salary payments are explicit user actions, never sample money.
    }
}
