<?php

namespace App\Policies;

use App\Models\Invoice;
use App\Models\User;

class InvoicePolicy
{
    public function viewAny(User $user): bool
    {
        return in_array($user->role, ['student', 'accounting', 'admin'], true);
    }

    public function view(User $user, Invoice $invoice): bool
    {
        return in_array($user->role, ['accounting', 'admin'], true) || ($user->role === 'student' && $invoice->student_id === $user->id);
    }

    public function create(User $user): bool
    {
        return in_array($user->role, ['accounting', 'admin'], true);
    }

    public function update(User $user, Invoice $invoice): bool
    {
        return $this->create($user);
    }

    public function cancel(User $user, Invoice $invoice): bool
    {
        return $this->create($user);
    }

    public function pay(User $user, Invoice $invoice): bool
    {
        return $this->create($user);
    }
}
