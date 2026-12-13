<?php

namespace App\Services;

use App\Models\Department;
use App\Models\FinancialRecord;
use App\Models\FoodOrder;
use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class DepartmentFinanceService
{
    /** One read model over the original sources; never copy sales or paid salaries. */
    public function ledger(Department $department, ?string $month = null, bool $includeVoided = false): Builder
    {
        $manual = DB::table('financial_records')->where('department_id', $department->id)
            ->when(! $includeVoided, fn ($q) => $q->whereNull('voided_at'))
            ->select('id', 'department_id', 'kind', 'category', 'amount', 'date', 'description', 'voided_at', 'created_by')
            ->selectRaw("CASE WHEN kind = 'allocation' THEN 'allocation' ELSE 'manual' END AS source");
        $prefix = fn (string $prefix) => DB::getDriverName() === 'mysql' ? "CONCAT('$prefix', id)" : "'$prefix' || id";
        $salaries = DB::table('payroll_records')->where('department_id', $department->id)->where('status', 'paid')
            ->selectRaw($prefix('payroll:')." AS id, department_id, 'expense' AS kind, 'Payroll' AS category, net_salary AS amount, DATE(paid_at) AS date, employee_name AS description, NULL AS voided_at, paid_by AS created_by, 'payroll' AS source");
        $union = $manual->unionAll($salaries);
        if ($department->code === Department::CAFETERIA_CODE) {
            $sales = DB::table('food_orders')->where('status', FoodOrder::STATUS_COMPLETED)
                ->selectRaw($prefix('sale:')." AS id, ? AS department_id, 'income' AS kind, 'Cafeteria sales' AS category, total_amount AS amount, DATE(updated_at) AS date, id AS description, NULL AS voided_at, NULL AS created_by, 'cafeteria-sale' AS source", [$department->id]);
            $union->unionAll($sales);
        }

        return DB::query()->fromSub($union, 'ledger')
            ->when($month, fn ($q) => $q->where('date', '>=', $month.'-01')->where('date', '<', Carbon::parse($month.'-01')->addMonth()->toDateString()));
    }

    public function summary(Department $department, ?string $month = null): array
    {
        $income = $expenses = $incomeCount = $expenseCount = 0;
        $categories = [];
        foreach ($this->ledger($department, $month)->orderBy('date')->orderBy('id')->cursor() as $row) {
            $amount = Money::cents((string) $row->amount);
            if ($row->kind === 'expense') {
                $expenses += $amount;
                $expenseCount++;
                $categories[$row->category] = ($categories[$row->category] ?? 0) + $amount;
            } else {
                $income += $amount;
                $incomeCount++;
            }
        }

        return ['totalIncome' => self::number($income), 'totalExpenses' => self::number($expenses),
            'remainingBalance' => self::number($income - $expenses), 'incomeCount' => $incomeCount, 'expenseCount' => $expenseCount,
            'expensesByCategory' => (object) array_map(self::number(...), $categories)];
    }

    public static function number(int $cents): float
    {
        return (float) Money::decimal($cents);
    }

    /** Caller holds the department lock and has not opened an earlier consistent-read snapshot. */
    public function balanceCents(Department $department): int
    {
        $balance = 0;
        foreach ($this->ledger($department)->cursor() as $row) {
            $balance += ($row->kind === 'expense' ? -1 : 1) * Money::cents((string) $row->amount);
        }

        return $balance;
    }

    public function record(User $actor, Department $department, array $data, string $key): array
    {
        return DB::transaction(function () use ($actor, $department, $data, $key): array {
            User::query()->whereKey($actor->id)->lockForUpdate()->firstOrFail();
            // Current reads here avoid a stale MySQL snapshot before waiting for the department lock.
            $existing = FinancialRecord::query()->where('created_by', $actor->id)->where('idempotency_key', $key)->lockForUpdate()->first();
            if ($existing) {
                if ($existing->department_id !== $department->id || $existing->kind !== $data['kind'] || $existing->category !== $data['category'] || Money::cents($existing->amount) !== Money::cents($data['amount']) || $existing->date->toDateString() !== $data['date'] || $existing->description !== $data['description']) {
                    throw new \DomainException('This request key was already used for different financial details.');
                }

                return ['record' => $existing, 'replayed' => true];
            }
            $locked = Department::query()->whereKey($department->id)->lockForUpdate()->firstOrFail();
            if (! $locked->active) {
                throw new \DomainException('This department is inactive.');
            }
            if ($data['kind'] === 'expense' && $this->balanceCents($locked) < Money::cents($data['amount'])) {
                throw new \DomainException('Insufficient department funds for this expense.');
            }
            $record = FinancialRecord::query()->create([
                'department_id' => $locked->id, 'kind' => $data['kind'], 'category' => $data['category'],
                'amount' => Money::decimal(Money::cents($data['amount'])), 'date' => $data['date'], 'description' => $data['description'],
                'created_by' => $actor->id, 'idempotency_key' => $key,
            ]);

            return ['record' => $record, 'replayed' => false];
        }, attempts: 3);
    }

    public function void(User $actor, Department $department, FinancialRecord $record): void
    {
        DB::transaction(function () use ($actor, $department, $record): void {
            $locked = Department::query()->whereKey($department->id)->lockForUpdate()->firstOrFail();
            $entry = FinancialRecord::query()->whereKey($record->id)->where('department_id', $locked->id)->lockForUpdate()->firstOrFail();
            if ($entry->voided_at) {
                return;
            }
            if ($entry->kind !== 'expense' && $this->balanceCents($locked) < Money::cents($entry->amount)) {
                throw new \DomainException('Voiding this income would overdraw the department.');
            }
            $entry->update(['voided_at' => now(), 'voided_by' => $actor->id]);
        }, attempts: 3);
    }
}
