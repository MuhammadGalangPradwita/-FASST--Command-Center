<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('akun:reset-password {email : Email akun Jenderal}', function (string $email) {
    $jenderal = \App\Models\Jenderal::where('email', $email)->first();

    if (!$jenderal) {
        $this->error("Akun Jenderal dengan email {$email} tidak ditemukan.");
        return 1;
    }

    $temporary = \App\Services\PasswordResetService::issueTemporaryPassword($jenderal);
    \App\Models\LogActivity::log('system', null, 'PASSWORD_RESET', "Kata sandi Jenderal {$jenderal->nama} direset lewat server");

    $this->info("Kata sandi sementara untuk {$jenderal->nama}: {$temporary}");
    $this->line('Jenderal wajib mengganti kata sandi ini saat login berikutnya.');
})->purpose('Reset kata sandi Jenderal (yang tidak punya atasan) dari server');

Artisan::command('sheets:token {--show : Tampilkan token yang sedang aktif tanpa menggantinya}', function () {
    if ($this->option('show')) {
        $token = \App\Services\RelawanSheetService::currentToken();
        $this->line($token ?? 'Belum ada token. Jalankan: php artisan sheets:token');
        return $token ? 0 : 1;
    }

    $token = \App\Services\RelawanSheetService::issueToken();
    \App\Models\LogActivity::log('system', null, 'SHEETS_TOKEN', 'Token sinkronisasi Google Sheets dibuat/diganti lewat server');

    $this->info("Token Google Sheets baru: {$token}");
    $this->line('Token lama (bila ada) langsung tidak berlaku. Masukkan token ini lewat menu FASST > Atur Koneksi di Google Sheets.');
})->purpose('Buat/ganti token sinkronisasi data relawan ke Google Sheets');
