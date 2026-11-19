<?php

namespace App\Http\Controllers;

use App\Services\OperationalContext;
use Illuminate\Http\Request;

class OperationalContextController extends Controller
{
    public function show(Request $request, string $originId, OperationalContext $context)
    {
        return response()->json($context->forUser($request->user(), $originId))
            ->header('Cache-Control', 'no-store, private');
    }
}
