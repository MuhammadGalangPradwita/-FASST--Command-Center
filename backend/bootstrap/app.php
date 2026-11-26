<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Request publik lewat Cloudflare Tunnel -> Next.js (localhost): baca IP asli pengunjung
        $middleware->trustProxies(at: ['127.0.0.1', '::1']);

        $middleware->alias([
            'role' => \App\Http\Middleware\EnsureRole::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Dua pendaftaran NIM/No HP sama yang masuk bersamaan lolos validasi, lalu ditolak unique index DB:
        // kembalikan pesan validasi biasa (422), bukan error server 500
        $exceptions->render(function (\Illuminate\Database\UniqueConstraintViolationException $e) {
            $message = $e->getMessage();

            if (str_contains($message, 'nik')) {
                $field = 'nik';
                $text = 'NIM ini sudah terdaftar dalam sistem.';
            } elseif (str_contains($message, 'no_hp')) {
                $field = 'no_hp';
                $text = 'Nomor WhatsApp ini sudah terdaftar dalam sistem.';
            } else {
                $field = 'data';
                $text = 'Data ini sudah terdaftar dalam sistem.';
            }

            return response()->json([
                'success' => false,
                'message' => $text,
                'errors' => [$field => [$text]],
            ], 422);
        });
    })->create();
