<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;

class MetaController extends Controller
{
    public function propertyTypes(): JsonResponse
    {
        return response()->json([
            'property_types' => config('jays.property_types'),
            'categories' => config('jays.categories'),
        ]);
    }
}
