<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\InvoiceResource;
use App\Models\Invoice;
use Illuminate\Http\Request;

class InvoiceController extends Controller
{
    public function index(Request $request)
    {
        $query = Invoice::query();
        if ($request->user()->role === 'student') {
            $query->where('student_id', $request->user()->id);
        }

        return InvoiceResource::collection($query->latest()->paginate(25));
    }
}
