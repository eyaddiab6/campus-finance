<?php

namespace App\Http\Controllers\Api;

use App\Http\Requests\StoreInvoiceRequest;
use App\Http\Requests\StudentFinanceFilterRequest;
use App\Http\Requests\UpdateInvoiceRequest;
use App\Http\Resources\InvoiceResource;
use App\Models\Invoice;
use App\Services\InvoiceService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class InvoiceController extends FinanceController
{
    public function index(StudentFinanceFilterRequest $request, InvoiceService $service)
    {
        Gate::authorize('viewAny', Invoice::class);

        return InvoiceResource::collection($service->query($request->user(), $request->validated())->latest()->orderByDesc('id')->paginate(25)->withQueryString());
    }

    public function summary(StudentFinanceFilterRequest $request, InvoiceService $service)
    {
        return response()->json(['data' => $service->summary($request->user(), $request->validated())]);
    }

    public function show(Request $request, Invoice $invoice)
    {
        Gate::authorize('view', $invoice);

        return new InvoiceResource($invoice->load('payment')->loadExists('subscription'));
    }

    public function store(StoreInvoiceRequest $request, InvoiceService $service)
    {
        Gate::authorize('create', Invoice::class);
        $key = $request->requestKey();

        return $this->operation(function () use ($request, $service, $key) {
            $result = $service->create($request->user(), $request->validated(), $key);

            return (new InvoiceResource($result['invoice']))->response()->setStatusCode($result['replayed'] ? 200 : 201);
        });
    }

    public function update(UpdateInvoiceRequest $request, Invoice $invoice, InvoiceService $service)
    {
        Gate::authorize('update', $invoice);

        return $this->operation(fn () => new InvoiceResource($service->update($invoice, $request->validated())));
    }

    public function cancel(Request $request, Invoice $invoice, InvoiceService $service)
    {
        Gate::authorize('cancel', $invoice);

        return $this->operation(fn () => new InvoiceResource($service->cancel($request->user(), $invoice)));
    }
}
