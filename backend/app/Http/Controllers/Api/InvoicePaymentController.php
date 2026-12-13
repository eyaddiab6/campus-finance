<?php

namespace App\Http\Controllers\Api;

use App\Http\Requests\RecordInvoicePaymentRequest;
use App\Http\Requests\StudentFinanceFilterRequest;
use App\Http\Resources\InvoicePaymentResource;
use App\Http\Resources\PaymentHistoryResource;
use App\Models\Invoice;
use App\Services\InvoiceService;
use App\Services\PaymentHistoryService;
use Illuminate\Support\Facades\Gate;

class InvoicePaymentController extends FinanceController
{
    public function store(RecordInvoicePaymentRequest $request, Invoice $invoice, InvoiceService $service)
    {
        Gate::authorize('pay', $invoice);
        $key = $request->requestKey();

        return $this->operation(function () use ($request, $invoice, $service, $key) {
            $result = $service->pay($request->user(), $invoice, $request->validated(), $key);

            return (new InvoicePaymentResource($result['payment']))->response()->setStatusCode($result['replayed'] ? 200 : 201);
        });
    }

    public function index(StudentFinanceFilterRequest $request, PaymentHistoryService $service)
    {
        return PaymentHistoryResource::collection($service->query($request->user(), $request->validated())
            ->orderByDesc('paid_at')->orderByDesc('id')->paginate(25)->withQueryString());
    }
}
