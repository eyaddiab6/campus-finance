<?php

namespace App\Http\Controllers\Api;

use App\Http\Resources\StudentResource;
use App\Models\User;
use Illuminate\Http\Request;

class StudentController extends FinanceController
{
    public function index(Request $request)
    {
        $filters = $request->validate(['page' => ['sometimes', 'integer', 'min:1'], 'search' => ['sometimes', 'nullable', 'string', 'max:100']]);

        return StudentResource::collection(User::query()->where('role', 'student')
            ->when($filters['search'] ?? null, fn ($q, $v) => $q->where(fn ($q) => $q->where('name', 'like', '%'.$v.'%')->orWhere('id', (string) $v)))
            ->orderBy('name')->orderBy('id')->paginate(25)->withQueryString());
    }
}
