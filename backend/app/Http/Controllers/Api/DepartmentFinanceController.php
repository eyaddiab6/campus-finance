<?php

namespace App\Http\Controllers\Api;

use App\Http\Requests\FinancialRecordRequest;
use App\Http\Resources\FinancialRecordResource;
use App\Models\Department;
use App\Models\FinancialRecord;
use App\Services\DepartmentFinanceService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class DepartmentFinanceController extends FinanceController
{
    public function index(Request $request, Department $department, DepartmentFinanceService $service)
    {
        $filters = $this->filters($request);

        return FinancialRecordResource::collection($service->ledger($department, $filters['month'] ?? null, $filters['includeVoided'] ?? false)
            ->orderByDesc('date')->orderByDesc('id')->paginate(25)->withQueryString());
    }

    public function store(FinancialRecordRequest $request, Department $department, DepartmentFinanceService $service)
    {
        $key = $request->requestKey();

        return $this->operation(function () use ($request, $department, $service, $key) {
            $result = $service->record($request->user(), $department, $request->validated(), $key);

            return (new FinancialRecordResource($result['record']))->response()->setStatusCode($result['replayed'] ? 200 : 201);
        });
    }

    public function destroy(Request $request, Department $department, FinancialRecord $financialRecord, DepartmentFinanceService $service)
    {
        abort_unless($financialRecord->department_id === $department->id, 404);

        return $this->operation(function () use ($request, $department, $financialRecord, $service) {
            $service->void($request->user(), $department, $financialRecord);

            return response()->noContent();
        });
    }

    public function summary(Request $request, Department $department, DepartmentFinanceService $service)
    {
        $filters = $this->filters($request);

        return response()->json(['data' => $service->summary($department, $filters['month'] ?? null)]);
    }

    public function report(Request $request, Department $department, DepartmentFinanceService $service)
    {
        $filters = $this->filters($request);

        return DB::transaction(function () use ($department, $service, $filters) {
            $query = $service->ledger($department, $filters['month'] ?? null)->orderBy('date')->orderBy('id');
            if ((clone $query)->count() > 5000) {
                throw ValidationException::withMessages(['report' => 'Limit this report to a month with at most 5000 records.']);
            }

            return response()->json(['data' => ['departmentId' => $department->id, 'department' => $department->name,
                'month' => $filters['month'] ?? null, 'generatedAt' => now()->toISOString(), 'summary' => $service->summary($department, $filters['month'] ?? null),
                'records' => FinancialRecordResource::collection($query->get())->resolve()]]);
        });
    }
}
