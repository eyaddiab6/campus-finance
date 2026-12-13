<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;

abstract class FinanceController extends Controller
{
    protected function operation(callable $callback)
    {
        try {
            return $callback();
        } catch (\DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 409);
        } catch (UniqueConstraintViolationException $e) {
            return response()->json(['message' => 'A record with these unique details already exists. Reload before retrying.'], 409);
        }
    }

    protected function filters(Request $request): array
    {
        return $request->validate([
            'month' => ['sometimes', 'nullable', 'date_format:Y-m'], 'page' => ['sometimes', 'integer', 'min:1'],
            'departmentId' => ['sometimes', 'uuid', 'exists:departments,id'],
            'employeeId' => ['sometimes', 'uuid', 'exists:employees,id'],
            'search' => ['sometimes', 'nullable', 'string', 'max:100'],
            'includeArchived' => ['sometimes', 'boolean'], 'includeVoided' => ['sometimes', 'boolean'],
        ]);
    }
}
