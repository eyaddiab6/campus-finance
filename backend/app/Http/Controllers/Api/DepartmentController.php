<?php

namespace App\Http\Controllers\Api;

use App\Http\Requests\DepartmentRequest;
use App\Http\Resources\DepartmentResource;
use App\Models\Department;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DepartmentController extends FinanceController
{
    public function index(Request $request)
    {
        $filters = $this->filters($request);

        return DepartmentResource::collection(Department::query()
            ->when($filters['search'] ?? null, fn ($q, $v) => $q->where('name', 'like', '%'.$v.'%'))
            ->orderBy('code')->paginate(25)->withQueryString());
    }

    public function show(Department $department)
    {
        return new DepartmentResource($department);
    }

    public function store(DepartmentRequest $request)
    {
        return $this->operation(fn () => (new DepartmentResource(Department::query()->create($request->validated())))->response()->setStatusCode(201));
    }

    public function update(DepartmentRequest $request, Department $department)
    {
        return $this->operation(fn () => DB::transaction(function () use ($request, $department) {
            $locked = Department::query()->whereKey($department->id)->lockForUpdate()->firstOrFail();
            $locked->update($request->validated());

            return new DepartmentResource($locked);
        }, attempts: 3));
    }
}
