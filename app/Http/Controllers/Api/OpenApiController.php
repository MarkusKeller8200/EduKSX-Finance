<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;

/** Beschreibung der API (OpenAPI 3.1) aus openapi/finance-v1.json */
final class OpenApiController extends Controller
{
    public function __invoke(): JsonResponse
    {
        /** @var array<string, mixed> $spec */
        $spec = json_decode((string) file_get_contents(base_path('openapi/finance-v1.json')), true, flags: JSON_THROW_ON_ERROR);

        return response()->json($spec);
    }
}
