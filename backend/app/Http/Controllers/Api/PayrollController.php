<?php

namespace App\Http\Controllers\Api;

use App\Http\Requests\PayrollRequest;
use App\Http\Resources\PayrollRecordResource;
use App\Models\PayrollRecord;
use App\Services\PayrollService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PayrollController extends FinanceController
{
    public function index(Request $request, PayrollService $service)
    {
        return PayrollRecordResource::collection($service->query($this->filters($request))->latest()->orderByDesc('id')->paginate(25)->withQueryString());
    }

    public function show(PayrollRecord $payrollRecord)
    {
        return new PayrollRecordResource($payrollRecord->load('department'));
    }

    public function store(PayrollRequest $request, PayrollService $service)
    {
        $key = $request->requestKey();

        return $this->operation(function () use ($request, $service, $key) {
            $result = $service->generate($request->user(), $request->validated(), $key);

            return (new PayrollRecordResource($result['record']))->response()->setStatusCode($result['replayed'] ? 200 : 201);
        });
    }

    public function pay(Request $request, PayrollRecord $payrollRecord, PayrollService $service)
    {
        return $this->operation(fn () => new PayrollRecordResource($service->pay($request->user(), $payrollRecord)));
    }

    public function summary(Request $request, PayrollService $service)
    {
        return response()->json(['data' => $service->summary($this->filters($request))]);
    }

    public function report(Request $request, PayrollService $service)
    {
        $request->validate(['month' => ['required', 'date_format:Y-m']]);
        $filters = $this->filters($request);

        return DB::transaction(function () use ($service, $filters) {
            $query = $service->query($filters)->orderBy('employee_code')->orderBy('id');
            if ((clone $query)->count() > 5000) {
                throw ValidationException::withMessages(['report' => 'Limit this report to 5000 records using department or employee filters.']);
            }

            return response()->json(['data' => ['month' => $filters['month'], 'generatedAt' => now()->toISOString(),
                'summary' => $service->summary($filters), 'records' => PayrollRecordResource::collection($query->get())->resolve()]]);
        });
    }
}
