<?php

namespace App\Services;

use App\Models\Invoice;
use App\Models\InvoicePayment;
use App\Models\MealPlan;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class InvoiceService
{
    public function query(User $user, array $filters)
    {
        return Invoice::query()->with('payment')->withExists('subscription')
            ->when($user->role === 'student', fn ($q) => $q->where('student_id', $user->id))
            ->when($filters['studentId'] ?? null, fn ($q, $v) => $q->where('student_id', $v))
            ->when($filters['status'] ?? null, fn ($q, $v) => $q->where('status', $v))
            ->when($filters['type'] ?? null, fn ($q, $v) => $q->where('type', $v))
            ->when($filters['search'] ?? null, fn ($q, $v) => $q->where(fn ($q) => $q->where('description', 'like', '%'.$v.'%')->orWhere('id', 'like', '%'.$v.'%')));
    }

    public function summary(User $user, array $filters): array
    {
        $paid = $unpaid = $cancelled = $count = 0;
        foreach ($this->query($user, $filters)->without('payment')->cursor() as $invoice) {
            $cents = Money::cents($invoice->amount);
            if ($invoice->status === Invoice::STATUS_PAID) {
                $paid += $cents;
            } elseif ($invoice->status === Invoice::STATUS_UNPAID) {
                $unpaid += $cents;
            } else {
                $cancelled += $cents;
            }
            $count++;
        }

        return ['totalAmount' => (float) Money::decimal($paid + $unpaid), 'paidAmount' => (float) Money::decimal($paid),
            'unpaidAmount' => (float) Money::decimal($unpaid), 'cancelledAmount' => (float) Money::decimal($cancelled), 'recordCount' => $count];
    }

    public function create(User $actor, array $data, string $key): array
    {
        $fingerprint = hash('sha256', json_encode([(string) $data['studentId'], $data['type'], $data['description'], Money::decimal(Money::cents($data['amount'])), $data['dueDate']], JSON_THROW_ON_ERROR));

        return DB::transaction(function () use ($actor, $data, $key, $fingerprint): array {
            User::query()->whereKey($actor->id)->lockForUpdate()->firstOrFail();
            $existing = Invoice::query()->where('created_by', $actor->id)->where('creation_key', $key)->lockForUpdate()->first();
            if ($existing) {
                if ($existing->creation_fingerprint !== $fingerprint) {
                    throw new \DomainException('This request key was already used for different invoice details.');
                }

                return ['invoice' => $existing->load('payment')->loadExists('subscription'), 'replayed' => true];
            }
            User::query()->whereKey($data['studentId'])->where('role', 'student')->lockForUpdate()->firstOrFail();
            $invoice = Invoice::query()->create(['id' => (string) Str::uuid(), 'student_id' => $data['studentId'], 'type' => 'tuition',
                'description' => $data['description'], 'amount' => Money::decimal(Money::cents($data['amount'])), 'due_date' => $data['dueDate'],
                'status' => Invoice::STATUS_UNPAID, 'created_by' => $actor->id, 'creation_key' => $key, 'creation_fingerprint' => $fingerprint]);

            return ['invoice' => $invoice->load('payment')->loadExists('subscription'), 'replayed' => false];
        }, attempts: 3);
    }

    public function update(Invoice $invoice, array $data): Invoice
    {
        return DB::transaction(function () use ($invoice, $data): Invoice {
            $locked = Invoice::query()->whereKey($invoice->id)->lockForUpdate()->firstOrFail();
            $this->assertManageable($locked);
            $attributes = [];
            foreach (['description' => 'description', 'amount' => 'amount', 'dueDate' => 'due_date'] as $from => $to) {
                if (array_key_exists($from, $data)) {
                    $attributes[$to] = $from === 'amount' ? Money::decimal(Money::cents($data[$from])) : $data[$from];
                }
            }
            $locked->update($attributes);

            return $locked->load('payment')->loadExists('subscription');
        }, attempts: 3);
    }

    public function cancel(User $actor, Invoice $invoice): Invoice
    {
        return DB::transaction(function () use ($actor, $invoice): Invoice {
            $locked = Invoice::query()->whereKey($invoice->id)->lockForUpdate()->firstOrFail();
            $this->assertManageable($locked);
            $locked->update(['status' => Invoice::STATUS_CANCELLED, 'cancelled_at' => now(), 'cancelled_by' => $actor->id]);

            return $locked->load('payment')->loadExists('subscription');
        }, attempts: 3);
    }

    public function pay(User $actor, Invoice $invoice, array $data, string $key): array
    {
        $method = $data['method'] ?? 'demo-manual';
        $reference = $data['reference'] ?? null;

        return DB::transaction(function () use ($actor, $invoice, $method, $reference, $key): array {
            User::query()->whereKey($actor->id)->lockForUpdate()->firstOrFail();
            $existing = InvoicePayment::query()->where('recorded_by', $actor->id)->where('idempotency_key', $key)->lockForUpdate()->first();
            if ($existing) {
                if ($existing->invoice_id !== $invoice->id || $existing->method !== $method || $existing->external_reference !== $reference) {
                    throw new \DomainException('This request key was already used for different payment details.');
                }

                return ['payment' => $existing->load('invoice'), 'replayed' => true];
            }
            $locked = Invoice::query()->whereKey($invoice->id)->lockForUpdate()->firstOrFail();
            $this->assertManageable($locked);
            if (Money::cents($locked->amount) <= 0) {
                throw new \DomainException('The invoice amount must be positive.');
            }
            $payment = InvoicePayment::query()->create(['invoice_id' => $locked->id, 'student_id' => $locked->student_id,
                'amount' => Money::decimal(Money::cents($locked->amount)), 'method' => $method, 'external_reference' => $reference,
                'paid_at' => now(), 'recorded_by' => $actor->id, 'idempotency_key' => $key]);
            $locked->update(['status' => Invoice::STATUS_PAID]);

            return ['payment' => $payment->load('invoice'), 'replayed' => false];
        }, attempts: 3);
    }

    private function assertManageable(Invoice $invoice): void
    {
        if ($invoice->isSourceLinked()) {
            throw new \DomainException('Source-linked and historical meal-plan invoices are read-only.');
        }
        if ($invoice->status !== Invoice::STATUS_UNPAID) {
            throw new \DomainException('Only unpaid invoices can be modified or paid.');
        }
        if ($invoice->payment()->exists()) {
            throw new \DomainException('This invoice already has a recorded payment.');
        }
    }

    public function createMealPlanInvoice(
        User $student,
        MealPlan $plan,
        string $subscriptionId,
        string $dueDate,
    ): Invoice {
        return Invoice::query()->firstOrCreate(
            [
                'source_type' => 'meal-plan-subscription',
                'source_id' => $subscriptionId,
            ],
            [
                'id' => (string) Str::uuid(),
                'student_id' => $student->id,
                'type' => 'meal-plan',
                'description' => 'Meal plan: '.$plan->name,
                'amount' => $plan->price,
                'due_date' => $dueDate,
                'status' => Invoice::STATUS_UNPAID,
            ],
        );
    }
}
