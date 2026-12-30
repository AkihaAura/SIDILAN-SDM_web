<?php

namespace App\Console\Commands;

use App\Models\MasterPegawai;
use App\Models\Satker;
use App\Support\SimpleXlsxReader;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Impor idempotent data DUK (.xlsx) ke tabel `satkers` dan `master_pegawai`.
 *
 * PENTING: Jangan pernah menaruh file DUK asli di dalam repository Git!
 * Simpan file di luar repo lalu panggil dengan path relatif/absolut, contoh:
 *   php artisan sidilan:import-duk "../asset/DUK.xlsx" --dry-run
 *   php artisan sidilan:import-duk "../asset/DUK.xlsx"
 */
class ImportDukCommand extends Command
{
    protected $signature = 'sidilan:import-duk
                            {path : Path file .xlsx DUK di luar repository Git (contoh: ../asset/DUK.xlsx)}
                            {--dry-run : Simulasi & validasi tanpa menyimpan perubahan ke database}';

    protected $description = 'Impor idempotent data satkers dan master_pegawai dari file DUK (.xlsx). Gunakan file di luar repo (mis. ../asset/DUK.xlsx).';

    /** @var array<string, list<string>> */
    private const COLUMN_ALIASES = [
        'nip' => ['nip', 'nipbaru', 'nomorindukpegawai'],
        'nama' => ['nama', 'namalengkap', 'namapegawai'],
        'nama_satker' => ['satker', 'namasatker', 'unitkerja', 'satuankerja', 'tempatbertugas', 'instansi', 'kantor'],
        'jenis_kelamin' => ['jk', 'jeniskelamin', 'kelamin', 'lp'],
        'tempat_lahir' => ['tempatlahir', 'tmplahir'],
        'tanggal_lahir' => ['tanggallahir', 'tgllahir'],
        'agama' => ['agama'],
        'gol_ruang' => ['golruang', 'golongan', 'pangkatgol', 'gol'],
        'tmt_golongan' => ['tmtgolongan', 'tmtgol', 'tmtpangkat'],
        'jabatan' => ['jabatan', 'namajabatan'],
        'tmt_jabatan' => ['tmtjabatan', 'tmtjab'],
        'mk_tahun' => ['mktahun', 'mkthn', 'masakerjatahun', 'mkgtahun'],
        'mk_bulan' => ['mkbulan', 'mkbln', 'masakerjabulan', 'mkgbulan'],
        'pendidikan' => ['pendidikan', 'pendidikanterakhir', 'jurusan'],
        'tahun_lulus' => ['tahunlulus', 'thnlulus', 'lulus'],
        'tingkat_ijazah' => ['tingkatijazah', 'tingkat', 'jenjang'],
        'tmt_pensiun' => ['tmtpensiun', 'pensiun'],
        'keterangan' => ['keterangan', 'ket'],
    ];

    public function handle(SimpleXlsxReader $reader): int
    {
        $inputPath = (string) $this->argument('path');
        $isDryRun = (bool) $this->option('dry-run');

        if (!is_file($inputPath)) {
            $this->error("File tidak ditemukan: {$inputPath}");
            $this->line('Contoh penggunaan (file di luar repo): php artisan sidilan:import-duk "../asset/DUK.xlsx" --dry-run');

            return self::FAILURE;
        }

        if (strtolower(pathinfo($inputPath, PATHINFO_EXTENSION)) !== 'xlsx') {
            $this->error('Format file wajib .xlsx.');

            return self::FAILURE;
        }

        try {
            $rows = $reader->readFirstSheetRows($inputPath);
        } catch (Throwable $e) {
            $this->error('Gagal membaca file .xlsx: ' . $e->getMessage());

            return self::FAILURE;
        }

        if (empty($rows)) {
            $this->warn('File .xlsx tidak memiliki baris data.');

            return self::SUCCESS;
        }

        $headerDetection = $this->detectHeaderRow($rows);
        if ($headerDetection === null) {
            $this->error('Baris header tidak ditemukan. Pastikan minimal terdapat kolom "NIP" dan "NAMA" pada 10 baris pertama.');

            return self::FAILURE;
        }

        [$headerRowIndex, $columnMap] = $headerDetection;

        $stats = [
            'processed' => 0,
            'created' => 0,
            'updated' => 0,
            'satker_created' => 0,
            'skipped' => 0,
            'errors' => 0,
        ];
        $errorSamples = [];
        $satkerCache = [];

        DB::beginTransaction();

        try {
            $totalRows = count($rows);

            for ($i = $headerRowIndex + 1; $i < $totalRows; $i++) {
                $rowNumber = $i + 1;
                $row = $rows[$i];

                if ($this->isEmptyRow($row)) {
                    $stats['skipped']++;
                    continue;
                }

                $stats['processed']++;

                $nipRaw = $this->cellValue($row, $columnMap, 'nip');
                $nip = $this->normalizeNip($nipRaw);
                $nama = trim((string) $this->cellValue($row, $columnMap, 'nama'));

                if (!preg_match('/^\d{18}$/', $nip)) {
                    $stats['errors']++;
                    if (count($errorSamples) < 10) {
                        $errorSamples[] = "Baris {$rowNumber}: NIP tidak valid (harus 18 digit angka).";
                    }
                    continue;
                }

                if ($nama === '') {
                    $stats['errors']++;
                    if (count($errorSamples) < 10) {
                        $errorSamples[] = "Baris {$rowNumber}: Kolom NAMA kosong.";
                    }
                    continue;
                }

                $satkerId = null;
                $namaSatker = trim((string) $this->cellValue($row, $columnMap, 'nama_satker'));
                if ($namaSatker !== '') {
                    if (!isset($satkerCache[$namaSatker])) {
                        $satker = Satker::firstOrCreate(['nama_satker' => $namaSatker]);
                        $satkerCache[$namaSatker] = $satker->id;
                        if ($satker->wasRecentlyCreated) {
                            $stats['satker_created']++;
                        }
                    }
                    $satkerId = $satkerCache[$namaSatker];
                }

                $data = [
                    'nama' => $nama,
                    'satker_id' => $satkerId,
                    'jenis_kelamin' => $this->normalizeJenisKelamin($this->cellValue($row, $columnMap, 'jenis_kelamin')),
                    'tempat_lahir' => $this->nullableTrim($this->cellValue($row, $columnMap, 'tempat_lahir'), 100),
                    'tanggal_lahir' => $this->parseDate($this->cellValue($row, $columnMap, 'tanggal_lahir')),
                    'agama' => $this->nullableTrim($this->cellValue($row, $columnMap, 'agama'), 30),
                    'gol_ruang' => $this->nullableTrim($this->cellValue($row, $columnMap, 'gol_ruang'), 20),
                    'tmt_golongan' => $this->parseDate($this->cellValue($row, $columnMap, 'tmt_golongan')),
                    'jabatan' => $this->nullableTrim($this->cellValue($row, $columnMap, 'jabatan')),
                    'tmt_jabatan' => $this->parseDate($this->cellValue($row, $columnMap, 'tmt_jabatan')),
                    'mk_tahun' => max(0, (int) $this->normalizeNumeric($this->cellValue($row, $columnMap, 'mk_tahun'))),
                    'mk_bulan' => min(11, max(0, (int) $this->normalizeNumeric($this->cellValue($row, $columnMap, 'mk_bulan')))),
                    'pendidikan' => $this->nullableTrim($this->cellValue($row, $columnMap, 'pendidikan'), 255),
                    'tahun_lulus' => $this->parseYear($this->cellValue($row, $columnMap, 'tahun_lulus')),
                    'tingkat_ijazah' => $this->nullableTrim($this->cellValue($row, $columnMap, 'tingkat_ijazah'), 50),
                    'tmt_pensiun' => $this->parseDate($this->cellValue($row, $columnMap, 'tmt_pensiun')),
                    'keterangan' => $this->nullableTrim($this->cellValue($row, $columnMap, 'keterangan')),
                ];

                $pegawai = MasterPegawai::updateOrCreate(
                    ['nip' => $nip],
                    $data
                );

                if ($pegawai->wasRecentlyCreated) {
                    $stats['created']++;
                } else {
                    $stats['updated']++;
                }
            }

            if ($isDryRun) {
                DB::rollBack();
            } else {
                DB::commit();
            }
        } catch (Throwable $e) {
            DB::rollBack();
            $this->error('Impor dibatalkan karena kesalahan: ' . $e->getMessage());

            return self::FAILURE;
        }

        $this->newLine();
        $this->info('Ringkasan Impor DUK:');
        $this->table(
            ['Metrik', 'Nilai'],
            [
                ['Mode', $isDryRun ? 'DRY-RUN (rollback, tidak disimpan)' : 'COMMIT (disimpan ke DB)'],
                ['Baris Header', $headerRowIndex + 1],
                ['Total Baris Diproses', $stats['processed']],
                ['Baris Valid (baru)', $stats['created']],
                ['Baris Valid (diperbarui)', $stats['updated']],
                ['Satker Baru', $stats['satker_created']],
                ['Baris Di-skip (kosong)', $stats['skipped']],
                ['Baris Error (tidak valid)', $stats['errors']],
            ]
        );

        if (!empty($errorSamples)) {
            $this->warn('Contoh baris error (maks. 10):');
            foreach ($errorSamples as $sample) {
                $this->line(" - {$sample}");
            }
        }

        if ($isDryRun) {
            $this->comment('[DRY-RUN] Transaksi telah di-rollback. Tidak ada data yang ditulis ke database.');
        }

        $this->line('Catatan: Pastikan file DUK asli tetap disimpan di luar repository Git (mis. ../asset/DUK.xlsx).');

        return self::SUCCESS;
    }

    /**
     * @param array<int, array<int, string|null>> $rows
     * @return array{0: int, 1: array<string, int>}|null
     */
    private function detectHeaderRow(array $rows): ?array
    {
        $limit = min(10, count($rows));

        for ($r = 0; $r < $limit; $r++) {
            $map = [];
            foreach ($rows[$r] as $colIndex => $label) {
                $normalized = strtolower(preg_replace('/[^a-z0-9]+/i', '', (string) $label));
                if ($normalized === '') {
                    continue;
                }

                foreach (self::COLUMN_ALIASES as $field => $aliases) {
                    if (!isset($map[$field]) && in_array($normalized, $aliases, true)) {
                        $map[$field] = $colIndex;
                        break;
                    }
                }
            }

            if (isset($map['nip']) && isset($map['nama'])) {
                return [$r, $map];
            }
        }

        return null;
    }

    /**
     * @param array<int, string|null> $row
     */
    private function isEmptyRow(array $row): bool
    {
        foreach ($row as $value) {
            if (trim((string) $value) !== '') {
                return false;
            }
        }

        return true;
    }

    /**
     * @param array<int, string|null> $row
     * @param array<string, int> $columnMap
     */
    private function cellValue(array $row, array $columnMap, string $field): ?string
    {
        if (!isset($columnMap[$field])) {
            return null;
        }

        return $row[$columnMap[$field]] ?? null;
    }

    private function normalizeNip(?string $raw): string
    {
        if ($raw === null) {
            return '';
        }

        $trimmed = ltrim(trim($raw), "'");

        return preg_replace('/[\s\-\.]+/', '', $trimmed) ?? '';
    }

    private function normalizeJenisKelamin(?string $raw): ?string
    {
        $val = strtoupper(trim((string) $raw));
        if ($val === '') {
            return null;
        }

        return match (true) {
            in_array($val, ['L', 'LK', 'LAKI-LAKI', 'LAKI LAKI', 'PRIA', 'M'], true) => 'Laki-laki',
            in_array($val, ['P', 'PR', 'PEREMPUAN', 'WANITA', 'F'], true) => 'Perempuan',
            default => null,
        };
    }

    private function nullableTrim(?string $raw, ?int $maxLength = null): ?string
    {
        $val = trim((string) $raw);
        if ($val === '' || $val === '-') {
            return null;
        }

        if ($maxLength !== null && mb_strlen($val) > $maxLength) {
            return mb_substr($val, 0, $maxLength);
        }

        return $val;
    }

    private function normalizeNumeric(?string $raw): int
    {
        if ($raw === null) {
            return 0;
        }

        if (!preg_match('/\d+/', $raw, $m)) {
            return 0;
        }

        return (int) $m[0];
    }

    private function parseYear(?string $raw): ?int
    {
        $val = trim((string) $raw);
        if ($val === '') {
            return null;
        }

        if (preg_match('/^(19|20)\d{2}$/', $val)) {
            return (int) $val;
        }

        return null;
    }

    private function parseDate(?string $raw): ?string
    {
        $val = trim((string) $raw);
        if ($val === '' || $val === '-') {
            return null;
        }

        // Excel numeric serial date (epoch 1899-12-30)
        if (is_numeric($val)) {
            $serial = (float) $val;
            if ($serial >= 1 && $serial <= 80000) {
                try {
                    return Carbon::create(1899, 12, 30)->addDays((int) floor($serial))->format('Y-m-d');
                } catch (Throwable) {
                    return null;
                }
            }
        }

        foreach (['Y-m-d', 'd-m-Y', 'd/m/Y', 'd.m.Y', 'Y/m/d'] as $format) {
            try {
                $dt = Carbon::createFromFormat($format, $val);
                if ($dt && $dt->format($format) === $val) {
                    return $dt->format('Y-m-d');
                }
            } catch (Throwable) {
                // coba format berikutnya
            }
        }

        try {
            return Carbon::parse($val)->format('Y-m-d');
        } catch (Throwable) {
            return null;
        }
    }
}
