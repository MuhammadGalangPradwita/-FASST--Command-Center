<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\RelawanSheetService;
use Illuminate\Http\Request;

class SheetsController extends Controller
{
    /**
     * Data relawan untuk Google Sheets Jenderal. Diakses Apps Script dengan header X-Sheets-Token
     * (token dibuat di server: php artisan sheets:token).
     */
    public function relawan(Request $request)
    {
        $token = RelawanSheetService::currentToken();

        if (!$token) {
            return response()->json([
                'success' => false,
                'message' => 'Sinkronisasi Google Sheets belum diaktifkan di server.',
            ], 503);
        }

        if (!hash_equals($token, (string) $request->header('X-Sheets-Token'))) {
            return response()->json([
                'success' => false,
                'message' => 'Token Google Sheets tidak valid.',
            ], 401);
        }

        return response()
            ->json(['success' => true, ...RelawanSheetService::build()])
            ->header('Cache-Control', 'no-store');
    }
}
