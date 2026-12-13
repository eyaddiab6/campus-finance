<?php

namespace App\Http\Controllers\Api;

use App\Http\Requests\EmployeeRequest;
use App\Http\Resources\EmployeeResource;
use App\Models\Department;
use App\Models\Employee;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class EmployeeController extends FinanceController
{
    public function index(Request $request)
    {
        $filters = $this->filters($request);

        return EmployeeResource::collection(Employee::query()->with('department')
            ->when($filters['includeArchived'] ?? false, fn ($q) => $q->withTrashed())
            ->when($filters['departmentId'] ?? null, fn ($q, $v) => $q->where('department_id', $v))
            ->when($filters['search'] ?? null, fn ($q, $v) => $q->where(fn ($q) => $q->where('full_name', 'like', '%'.$v.'%')->orWhere('code', 'like', '%'.$v.'%')))
            ->orderBy('code')->orderBy('id')->paginate(25)->withQueryString());
    }

    public function show(Employee $employee)
    {
        return new EmployeeResource($employee->load('department'));
    }

    private function attributes(EmployeeRequest $request): array
    {
        $data = $request->validated();
        $attributes = [];
        foreach (['code' => 'code', 'fullName' => 'full_name', 'departmentId' => 'department_id', 'baseSalary' => 'base_salary', 'active' => 'active'] as $from => $to) {
            if (array_key_exists($from, $data)) {
                $attributes[$to] = $data[$from];
            }
        }

        return $attributes;
    }

    public function store(EmployeeRequest $request)
    {
        return $this->operation(fn () => DB::transaction(function () use ($request) {
            $data = $this->attributes($request);
            $department = Department::query()->whereKey($data['department_id'])->lockForUpdate()->firstOrFail();
            if (! $department->active) {
                throw new \DomainException('This department is inactive.');
            }

            return (new EmployeeResource(Employee::query()->create($data)->load('department')))->response()->setStatusCode(201);
        }, attempts: 3));
    }

    public function update(EmployeeRequest $request, Employee $employee)
    {
        return $this->operation(fn () => DB::transaction(function () use ($request, $employee) {
            $data = $this->attributes($request);
            $department = Department::query()->whereKey($data['department_id'] ?? $employee->department_id)->lockForUpdate()->firstOrFail();
            if (! $department->active) {
                throw new \DomainException('This department is inactive.');
            }
            $locked = Employee::query()->whereKey($employee->id)->lockForUpdate()->firstOrFail();
            if (! isset($data['department_id']) && $locked->department_id !== $department->id) {
                throw new \DomainException('The employee changed departments. Reload before retrying.');
            }
            $locked->update($data);

            return new EmployeeResource($locked->load('department'));
        }, attempts: 3));
    }

    public function destroy(Employee $employee)
    {
        DB::transaction(function () use ($employee): void {
            $locked = Employee::query()->whereKey($employee->id)->lockForUpdate()->firstOrFail();
            $locked->update(['active' => false]);
            $locked->delete();
        });

        return response()->noContent();
    }
}
