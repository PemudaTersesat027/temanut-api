<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Throwable;

class HealthController extends Controller
{
    /**
     * Report that the API is reachable and whether the database responds.
     */
    public function __invoke(): JsonResponse
    {
        $databaseConnected = $this->databaseIsConnected();
        if (! $databaseConnected) {
            abort(503);
        }

        return response()->json([
            'message' => 'Teman UT API berjalan.',
            'data' => [
                'status' => 'ok',
            ],
            'meta' => (object) [],
        ]);
    }

    /**
     * Check whether a database connection can be established.
     */
    private function databaseIsConnected(): bool
    {
        try {
            DB::connection()->getPdo();

            return true;
        } catch (Throwable) {
            return false;
        }
    }
}
