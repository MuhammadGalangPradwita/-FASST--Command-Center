<?php

namespace App\Services;

use App\Models\Anggota;
use App\Models\Mc;
use App\Models\Pic;
use Illuminate\Support\Str;

/**
 * Data relawan untuk Google Sheets (disinkronkan oleh Apps Script di deploy/google-sheets).
 * Nama yang bukan nama orang (isian uji coba, ketikan acak) dilewati.
 */
class RelawanSheetService
{
    private const TIMEZONE = 'Asia/Jakarta';

    // Kata yang menandakan isian uji coba / bukan nama orang
    private const NON_NAME_WORDS = [
        'test', 'tes', 'testing', 'tester', 'coba', 'dummy', 'contoh', 'sample', 'demo',
        'admin', 'administrator', 'user', 'nama', 'name', 'anggota', 'relawan',
        'pic', 'mc', 'koordinator', 'null', 'undefined', 'abc', 'haha', 'wkwk', 'wkwkwk',
    ];

    private const KEYBOARD_MASH = '/asdf|sdfg|dfgh|fghj|ghjk|hjkl|qwer|wert|erty|zxcv|xcvb/';

    /**
     * Token disimpan di file (bukan .env) agar bisa dibuat/diganti dari server tanpa menyentuh konfigurasi.
     */
    public static function tokenPath(): string
    {
        return storage_path('app/sheets_token');
    }

    public static function currentToken(): ?string
    {
        $path = self::tokenPath();
        $token = is_file($path) ? trim((string) file_get_contents($path)) : '';

        return $token !== '' ? $token : null;
    }

    public static function issueToken(): string
    {
        $token = Str::random(48);
        file_put_contents(self::tokenPath(), $token);
        @chmod(self::tokenPath(), 0600);

        return $token;
    }

    /**
     * Link spreadsheet tujuan, juga disimpan di file server: repo GitHub publik dan sheet bisa dibuka siapa pun yang punya link.
     * Hanya dikirim ke dashboard Jenderal yang login, tidak ditanam di bundle frontend publik.
     */
    public static function sheetUrlPath(): string
    {
        return storage_path('app/sheet_url');
    }

    public static function sheetUrl(): ?string
    {
        $path = self::sheetUrlPath();
        $url = is_file($path) ? trim((string) file_get_contents($path)) : '';

        return $url !== '' ? $url : null;
    }

    /** Heuristik sederhana: true bila teks terlihat seperti nama orang sungguhan. */
    public static function isPersonName(?string $raw): bool
    {
        $name = preg_replace('/\s+/u', ' ', trim((string) $raw));

        // Hanya huruf, spasi, titik, koma, tanda hubung, dan apostrof (gelar & nama seperti Ma'ruf)
        if (!preg_match("/^[\p{L}\s.,'’-]+$/u", $name)) {
            return false;
        }

        $lower = mb_strtolower($name);
        if (mb_strlen(preg_replace('/[^\p{L}]/u', '', $lower)) < 3) {
            return false;
        }
        if (preg_match('/(\p{L})\1\1/u', $lower)) {
            return false; // aaa, xxx
        }
        if (preg_match(self::KEYBOARD_MASH, $lower)) {
            return false;
        }

        $words = preg_split("/[\s.,'’-]+/u", $lower, -1, PREG_SPLIT_NO_EMPTY);
        foreach ($words as $word) {
            if (
                in_array($word, self::NON_NAME_WORDS, true) ||
                str_starts_with($word, 'test') ||
                // Kata panjang tanpa huruf vokal hampir pasti ketikan acak
                (mb_strlen($word) >= 4 && !preg_match('/[aiueoy]/', $word))
            ) {
                return false;
            }
        }

        return true;
    }

    /** Rapikan kapitalisasi: "budi santoso, s.kom" -> "Budi Santoso, S.Kom". */
    public static function tidyName(?string $raw): string
    {
        $name = mb_strtolower(str_replace('’', "'", preg_replace('/\s+/u', ' ', trim((string) $raw))));

        return preg_replace_callback(
            '/(^|[\s.-])(\p{L})/u',
            fn ($m) => $m[1] . mb_strtoupper($m[2]),
            $name,
        );
    }

    private static function sortByName(array $rows): array
    {
        usort($rows, fn ($a, $b) => strnatcasecmp($a['nama'], $b['nama']));

        return $rows;
    }

    private static function numbered(array $rows): array
    {
        return array_map(fn ($row, $i) => [$i + 1, ...$row], $rows, array_keys($rows));
    }

    /**
     * Susun semua sheet. Kolom bertipe "text" ditulis apa adanya di Sheets
     * (nomor HP & NIM tidak berubah jadi angka dan kehilangan nol di depan).
     */
    public static function build(): array
    {
        $rawPics = Pic::query()->select('id', 'nama', 'no_hp', 'wilayah')->get();
        $rawMcs = Mc::query()
            ->select('id', 'pic_id', 'nama', 'no_hp')
            ->with('pic:id,nama,wilayah')
            ->withCount('anggotas')
            ->get();
        $rawAnggota = Anggota::query()->with(['mc:id,pic_id,nama', 'mc.pic:id,nama,wilayah'])->get();

        $pics = $rawPics->filter(fn ($p) => self::isPersonName($p->nama));
        $mcs = $rawMcs->filter(fn ($m) => self::isPersonName($m->nama));
        $anggota = $rawAnggota->filter(fn ($a) => self::isPersonName($a->nama));
        $skipped = $rawPics->count() - $pics->count()
            + $rawMcs->count() - $mcs->count()
            + $rawAnggota->count() - $anggota->count();

        // Jumlah MC & anggota per PIC dihitung dari seluruh MC (termasuk yang namanya dilewati)
        $mcCountByPic = $rawMcs->countBy('pic_id');
        $anggotaCountByPic = $rawMcs->groupBy('pic_id')->map->sum('anggotas_count');

        $picRows = self::sortByName($pics->map(fn ($p) => [
            'nama' => self::tidyName($p->nama),
            'no_hp' => (string) $p->no_hp,
            'wilayah' => (string) $p->wilayah,
            'mc' => (int) ($mcCountByPic[$p->id] ?? 0),
            'anggota' => (int) ($anggotaCountByPic[$p->id] ?? 0),
        ])->values()->all());

        $mcRows = self::sortByName($mcs->map(fn ($m) => [
            'nama' => self::tidyName($m->nama),
            'no_hp' => (string) $m->no_hp,
            'pic' => $m->pic ? self::tidyName($m->pic->nama) : '-',
            'wilayah' => $m->pic->wilayah ?? '-',
            'anggota' => (int) $m->anggotas_count,
        ])->values()->all());

        $anggotaRows = self::sortByName($anggota->map(fn ($a) => [
            'nama' => self::tidyName($a->nama),
            'nim' => (string) $a->nik,
            'no_hp' => (string) $a->no_hp,
            'jurusan' => $a->jurusan ?? '',
            'angkatan' => $a->angkatan ?? '',
            'domisili' => $a->domisili ?? '',
            'pekerjaan' => $a->pekerjaan ?? '',
            'mc' => $a->mc ? self::tidyName($a->mc->nama) : '-',
            'pic' => $a->mc?->pic ? self::tidyName($a->mc->pic->nama) : '-',
            'wilayah' => $a->mc?->pic->wilayah ?? '-',
            'sumber' => $a->created_by === 'mc' ? 'Ditambahkan MC' : 'Daftar via Link',
            'tanggal' => $a->created_at?->timezone(self::TIMEZONE)->format('d/m/Y H:i') ?? '',
            'masukan' => $a->masukan ?? '',
        ])->values()->all());

        $col = fn (string $header, int $width, string $type = 'text') => compact('header', 'width', 'type');

        $sheets = [
            [
                'name' => 'PIC',
                'columns' => [
                    $col('No', 6, 'number'),
                    $col('Nama PIC', 32),
                    $col('No. WhatsApp', 18),
                    $col('Wilayah', 26),
                    $col('Jumlah MC', 12, 'number'),
                    $col('Jumlah Anggota', 16, 'number'),
                ],
                'rows' => self::numbered(array_map('array_values', $picRows)),
            ],
            [
                'name' => 'MC',
                'columns' => [
                    $col('No', 6, 'number'),
                    $col('Nama MC', 32),
                    $col('No. WhatsApp', 18),
                    $col('PIC', 28),
                    $col('Wilayah', 26),
                    $col('Jumlah Anggota', 16, 'number'),
                ],
                'rows' => self::numbered(array_map('array_values', $mcRows)),
            ],
            [
                'name' => 'Anggota',
                'columns' => [
                    $col('No', 6, 'number'),
                    $col('Nama', 32),
                    $col('NIM', 16),
                    $col('No. WhatsApp', 18),
                    $col('Jurusan', 24),
                    $col('Angkatan', 10, 'number'),
                    $col('Domisili', 22),
                    $col('Pekerjaan', 20),
                    $col('MC', 28),
                    $col('PIC', 28),
                    $col('Wilayah', 22),
                    $col('Sumber', 16),
                    $col('Tanggal Daftar', 18),
                    $col('Kritik & Masukan', 40),
                ],
                'rows' => self::numbered(array_map('array_values', $anggotaRows)),
            ],
        ];

        $summary = [
            'pic' => count($picRows),
            'mc' => count($mcRows),
            'anggota' => count($anggotaRows),
            'total' => count($picRows) + count($mcRows) + count($anggotaRows),
            'skipped' => $skipped,
        ];

        return [
            // Sidik data: Apps Script melewati penulisan ulang sheet bila isinya tidak berubah
            'version' => md5(json_encode([$summary, $sheets])),
            'generated_at' => now()->timezone(self::TIMEZONE)->format('d/m/Y H:i:s'),
            'summary' => $summary,
            'sheets' => $sheets,
        ];
    }
}
