<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Throwable;

class ReadinessController extends Controller
{
    public function __invoke(): JsonResponse
    {
        $ready = $this->databaseIsReady();

        return response()->json(['ready' => $ready], $ready ? 200 : 503, [
            'Cache-Control' => 'no-store',
        ]);
    }

    private function databaseIsReady(): bool
    {
        try {
            if (DB::connection()->getDriverName() !== 'mysql') {
                return false;
            }

            DB::table('jerigen')->select('id')->first();
            DB::table('prototype_sensor_readings')->select('id')->first();

            return true;
        } catch (Throwable) {
            return false;
        }
    }
}
