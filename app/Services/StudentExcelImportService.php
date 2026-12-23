<?php

namespace App\Services;

use App\Models\AcademicYear;
use App\Models\ActivityLog;
use App\Models\ClassEnrollment;
use App\Models\Guardian;
use App\Models\Role;
use App\Models\SchoolClass;
use App\Models\SchoolSetting;
use App\Models\Student;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use RuntimeException;
use ZipArchive;

class StudentExcelImportService
{
    /**
     * Membuat file template Excel (.xlsx) resmi untuk pengisian data siswa per kelas.
     */
    public function generateTemplateXlsx(?SchoolClass $schoolClass = null): string
    {
        $schoolName = mb_strtoupper(SchoolSetting::schoolProfile()['name']);
        $classLabel = $schoolClass?->name ?? 'X-1';

        $rows = [
            [
                'style' => 2,
                'cells' => ["TEMPLATE IMPORT DATA SISWA — EDUKARA {$schoolName}"],
            ],
            [
                'style' => 0,
                'cells' => ["Kelas Tujuan: {$classLabel}", '', 'Petunjuk: Isi mulai baris ke-5. Kolom Nama Orang Tua otomatis masuk ke Manajemen Orang Tua & terhubung ke siswa. Format Tanggal Lahir: YYYY-MM-DD atau DD/MM/YYYY.'],
            ],
            [
                'style' => 0,
                'cells' => [],
            ],
            [
                'style' => 1,
                'cells' => [
                    'NIS',
                    'Nama Lengkap',
                    'Jenis Kelamin (L/P)',
                    'Tempat Lahir',
                    'Tanggal Lahir',
                    'Kelas',
                    'Nama Orang Tua / Wali',
                    'No. HP Orang Tua (Opsional)',
                    'NISN (Opsional)',
                ],
            ],
            [
                'style' => 3,
                'cells' => ['2627001', 'Ahmad Fauzi', 'L', 'Sumedang', '2010-05-14', $classLabel, 'Bapak Hendra Fauzi', '081234567890', '0101234567'],
            ],
            [
                'style' => 3,
                'cells' => ['2627002', 'Siti Nurhaliza', 'P', 'Sumedang', '2010-08-21', $classLabel, 'Ibu Rina Kartika', '081298765432', '0107654321'],
            ],
        ];

        return $this->buildSimpleXlsx($rows, [16, 26, 20, 18, 16, 12, 26, 22, 18], ['A1:I1', 'C2:I2']);
    }

    /**
     * Memproses file Excel (.xlsx) atau CSV dan melakukan upsert data siswa ke kelas tujuan.
     *
     * @return array{created: int, updated: int, failed: int, total_processed: int, errors: array<int, string>}
     */
    public function importForClass(UploadedFile $file, SchoolClass $schoolClass, int $actorUserId, string $source = 'admin'): array
    {
        $ext = strtolower($file->getClientOriginalExtension() ?: '');
        $realPath = $file->getRealPath();

        if (!$realPath || !is_file($realPath)) {
            throw new RuntimeException('File yang diunggah tidak dapat dibaca oleh server.');
        }

        $rawRows = match ($ext) {
            'xlsx' => $this->readXlsxRows($realPath),
            'csv', 'txt' => $this->readCsvRows($realPath),
            default => throw new RuntimeException('Format file harus .xlsx atau .csv.'),
        };

        if (empty($rawRows)) {
            throw new RuntimeException('File Excel kosong atau tidak memiliki baris data.');
        }

        // Cari baris header (maksimal scan 12 baris pertama)
        $headerInfo = $this->detectHeaderRow($rawRows);
        if ($headerInfo === null) {
            throw new RuntimeException(
                'Header kolom tidak dikenali. Pastikan file memiliki minimal kolom "NIS" dan "Nama" (gunakan tombol Unduh Template Excel).'
            );
        }

        $headerRowIdx = $headerInfo['row_index'];
        $colMap = $headerInfo['map'];
        $dataRows = array_slice($rawRows, $headerRowIdx + 1, null, true);

        $activeYearId = $schoolClass->academic_year_id
            ?: AcademicYear::where('is_active', true)->value('id')
            ?: AcademicYear::orderByDesc('starts_on')->value('id');

        if (!$activeYearId) {
            throw new RuntimeException('Tahun Ajaran aktif belum tersedia. Silakan atur Tahun Ajaran terlebih dahulu.');
        }

        $siswaRoleId = Role::where('name', 'siswa')->value('id');

        $created = 0;
        $updated = 0;
        $guardiansLinked = 0;
        $errors = [];
        $seenNisInFile = [];

        foreach ($dataRows as $zeroIdx => $cells) {
            $excelRowNumber = $zeroIdx + 1;

            // Lewati baris kosong total
            $nonEmpty = array_filter($cells, fn ($v) => trim((string) $v) !== '');
            if (empty($nonEmpty)) {
                continue;
            }

            $rawNis = $this->cellValue($cells, $colMap['nis'] ?? null);
            $rawName = $this->cellValue($cells, $colMap['full_name'] ?? null);
            $rawGender = $this->cellValue($cells, $colMap['gender'] ?? null);
            $rawBirthPlace = $this->cellValue($cells, $colMap['birth_place'] ?? null);
            $rawBirthDate = $this->cellValue($cells, $colMap['birth_date'] ?? null);
            $rawTtl = $this->cellValue($cells, $colMap['ttl'] ?? null);
            $rawGuardianName = $this->cellValue($cells, $colMap['guardian_name'] ?? null);
            $rawGuardianPhone = $this->cellValue($cells, $colMap['guardian_phone'] ?? null);
            $rawGuardianRel = $this->cellValue($cells, $colMap['guardian_relationship'] ?? null);
            $rawNisn = $this->cellValue($cells, $colMap['nisn'] ?? null);

            $nis = $this->normalizeDigits($rawNis);
            $fullName = trim(preg_replace('/\s+/', ' ', $rawName));

            // Lewati baris petunjuk jika ada yang tidak sengaja tertinggal
            if ($nis === '' && $fullName === '') {
                continue;
            }
            if ($nis === '' || !preg_match('/^[0-9]{3,20}$/', $nis)) {
                $errors[] = "Baris {$excelRowNumber}: NIS tidak valid ('{$rawNis}'). Harus berupa angka (3–20 digit).";
                continue;
            }
            if ($fullName === '' || mb_strlen($fullName) < 2) {
                $errors[] = "Baris {$excelRowNumber} (NIS {$nis}): Nama lengkap siswa wajib diisi.";
                continue;
            }
            if (isset($seenNisInFile[$nis])) {
                $errors[] = "Baris {$excelRowNumber}: NIS {$nis} duplikat di dalam file (sudah diproses pada baris {$seenNisInFile[$nis]}).";
                continue;
            }
            $seenNisInFile[$nis] = $excelRowNumber;

            // Parse Tempat & Tanggal Lahir (mendukung kolom terpisah maupun gabungan "Tempat, Tanggal Lahir")
            $birthPlace = trim($rawBirthPlace) !== '' ? mb_substr(trim($rawBirthPlace), 0, 120) : null;
            $birthDate = $this->parseBirthDate($rawBirthDate);

            if ($rawTtl !== '' && ($birthPlace === null || $birthDate === null)) {
                [$parsedPlace, $parsedDate] = $this->parseCombinedTtl($rawTtl);
                if ($birthPlace === null && $parsedPlace !== null) {
                    $birthPlace = $parsedPlace;
                }
                if ($birthDate === null && $parsedDate !== null) {
                    $birthDate = $parsedDate;
                }
            }

            if (trim($rawBirthDate) !== '' && $birthDate === null) {
                $errors[] = "Baris {$excelRowNumber} (NIS {$nis}): Format tanggal lahir '{$rawBirthDate}' tidak dikenali (gunakan YYYY-MM-DD atau DD/MM/YYYY).";
                continue;
            }

            $gender = $this->normalizeGender($rawGender);
            $nisn = $this->normalizeDigits($rawNisn);
            $nisn = ($nisn !== '' && strlen($nisn) <= 20) ? $nisn : null;
            $guardianName = trim(preg_replace('/\s+/', ' ', $rawGuardianName));
            $guardianPhone = trim($rawGuardianPhone) !== '' ? mb_substr(trim($rawGuardianPhone), 0, 30) : null;
            $guardianRelationship = $this->normalizeRelationship($rawGuardianRel);

            try {
                $txResult = DB::transaction(function () use (
                    $nis,
                    $nisn,
                    $fullName,
                    $gender,
                    $birthPlace,
                    $birthDate,
                    $guardianName,
                    $guardianPhone,
                    $guardianRelationship,
                    $schoolClass,
                    $activeYearId,
                    $siswaRoleId,
                    $actorUserId
                ): array {
                    $existing = Student::withTrashed()->where('nis', $nis)->first();

                    // Pastikan NISN tidak bentrok dengan siswa lain
                    $safeNisn = $nisn;
                    if ($safeNisn !== null) {
                        $nisnConflict = Student::withTrashed()
                            ->where('nisn', $safeNisn)
                            ->when($existing, fn ($q) => $q->where('id', '!=', $existing->id))
                            ->exists();
                        if ($nisnConflict) {
                            $safeNisn = null;
                        }
                    }

                    if ($existing) {
                        if ($existing->trashed()) {
                            $existing->restore();
                        }

                        $user = $existing->user_id
                            ? User::withTrashed()->find($existing->user_id)
                            : null;

                        if ($user) {
                            if ($user->trashed()) {
                                $user->restore();
                            }
                            $user->update([
                                'name' => $fullName,
                                'is_active' => true,
                            ]);
                        } else {
                            $user = User::create([
                                'name' => $fullName,
                                'username' => null,
                                'email' => null,
                                'password' => null,
                                'is_active' => true,
                            ]);
                        }

                        if ($siswaRoleId) {
                            $user->roles()->syncWithoutDetaching([
                                $siswaRoleId => ['assigned_by' => $actorUserId, 'assigned_at' => now()],
                            ]);
                        }

                        $updateData = [
                            'user_id' => $user->id,
                            'full_name' => $fullName,
                            'status' => 'aktif',
                        ];
                        if ($gender !== null) {
                            $updateData['gender'] = $gender;
                        }
                        if ($birthPlace !== null) {
                            $updateData['birth_place'] = $birthPlace;
                        }
                        if ($birthDate !== null) {
                            $updateData['birth_date'] = $birthDate;
                        }
                        if ($safeNisn !== null) {
                            $updateData['nisn'] = $safeNisn;
                        }

                        $existing->update($updateData);

                        ClassEnrollment::updateOrCreate(
                            [
                                'student_id' => $existing->id,
                                'academic_year_id' => $activeYearId,
                            ],
                            [
                                'class_id' => $schoolClass->id,
                                'enrolled_at' => now('Asia/Jakarta')->toDateString(),
                                'left_at' => null,
                            ]
                        );

                        $linked = false;
                        if ($guardianName !== '' && $guardianName !== '-') {
                            $this->linkGuardianToStudent($existing, $guardianName, $guardianPhone, $guardianRelationship, $actorUserId);
                            $linked = true;
                        }

                        return ['type' => 'updated', 'guardian_linked' => $linked];
                    }

                    // Siswa baru: buat akun User (login NIS tanpa password) + profil Student + ClassEnrollment
                    $user = User::create([
                        'name' => $fullName,
                        'username' => null,
                        'email' => null,
                        'password' => null,
                        'is_active' => true,
                    ]);

                    if ($siswaRoleId) {
                        $user->roles()->attach($siswaRoleId, [
                            'assigned_by' => $actorUserId,
                            'assigned_at' => now(),
                        ]);
                    }

                    $student = Student::create([
                        'user_id' => $user->id,
                        'nis' => $nis,
                        'nisn' => $safeNisn,
                        'full_name' => $fullName,
                        'birth_place' => $birthPlace,
                        'birth_date' => $birthDate,
                        'gender' => $gender ?? 'L',
                        'status' => 'aktif',
                    ]);

                    ClassEnrollment::updateOrCreate(
                        [
                            'student_id' => $student->id,
                            'academic_year_id' => $activeYearId,
                        ],
                        [
                            'class_id' => $schoolClass->id,
                            'enrolled_at' => now('Asia/Jakarta')->toDateString(),
                            'left_at' => null,
                        ]
                    );

                    $linked = false;
                    if ($guardianName !== '' && $guardianName !== '-') {
                        $this->linkGuardianToStudent($student, $guardianName, $guardianPhone, $guardianRelationship, $actorUserId);
                        $linked = true;
                    }

                    return ['type' => 'created', 'guardian_linked' => $linked];
                });

                if ($txResult['type'] === 'created') {
                    $created++;
                } else {
                    $updated++;
                }
                if ($txResult['guardian_linked']) {
                    $guardiansLinked++;
                }
            } catch (\Throwable $e) {
                $errors[] = "Baris {$excelRowNumber} (NIS {$nis}): Gagal menyimpan ({$e->getMessage()}).";
            }
        }

        ActivityLog::record('students.excel_imported', $actorUserId, $schoolClass, [
            'source' => $source,
            'class_id' => $schoolClass->id,
            'class_name' => $schoolClass->name,
            'created' => $created,
            'updated' => $updated,
            'guardians_linked' => $guardiansLinked,
            'failed' => count($errors),
        ]);

        return [
            'created' => $created,
            'updated' => $updated,
            'guardians_linked' => $guardiansLinked,
            'failed' => count($errors),
            'total_processed' => $created + $updated,
            'errors' => $errors,
        ];
    }

    /**
     * Membuat atau menemukan akun Orang Tua / Wali lalu langsung menghubungkannya ke siswa terkait.
     */
    public function linkGuardianToStudent(
        Student $student,
        string $guardianName,
        ?string $guardianPhone,
        string $relationship,
        int $actorUserId
    ): Guardian {
        $cleanName = mb_substr(trim(preg_replace('/\s+/', ' ', $guardianName)), 0, 255);
        $cleanPhone = ($guardianPhone !== null && trim($guardianPhone) !== '')
            ? mb_substr(trim($guardianPhone), 0, 30)
            : null;
        $rel = in_array($relationship, ['ayah', 'ibu', 'wali', 'lainnya'], true) ? $relationship : 'wali';

        // 1. Cek apakah siswa sudah terhubung dengan Orang Tua bernama sama
        $guardian = $student->guardians()
            ->whereRaw('LOWER(guardians.full_name) = ?', [mb_strtolower($cleanName)])
            ->first();

        // 2. Jika belum, cek apakah sudah ada Orang Tua dengan nama (+ telepon) sama agar kakak-adik terhubung ke 1 akun
        if (!$guardian) {
            $query = Guardian::query()->whereRaw('LOWER(full_name) = ?', [mb_strtolower($cleanName)]);
            if ($cleanPhone !== null) {
                $query->where('phone', $cleanPhone);
            } else {
                $query->where(function ($q) {
                    $q->whereNull('phone')->orWhere('phone', '');
                });
            }
            $guardian = $query->first();
        }

        $ortuRoleId = Role::where('name', 'orang_tua')->value('id');

        if ($guardian) {
            $update = ['is_active' => true];
            if ($cleanPhone !== null && empty($guardian->phone)) {
                $update['phone'] = $cleanPhone;
            }
            $guardian->update($update);

            if ($guardian->user_id) {
                $gUser = User::withTrashed()->find($guardian->user_id);
                if ($gUser) {
                    if ($gUser->trashed()) {
                        $gUser->restore();
                    }
                    $gUser->update(['is_active' => true]);
                    if ($ortuRoleId) {
                        $gUser->roles()->syncWithoutDetaching([
                            $ortuRoleId => ['assigned_by' => $actorUserId, 'assigned_at' => now()],
                        ]);
                    }
                }
            }
        } else {
            $nextNum = (int) User::withTrashed()->max('id') + 1;
            $username = 'ortu' . $nextNum;
            while (User::withTrashed()->where('username', $username)->exists()) {
                $nextNum++;
                $username = 'ortu' . $nextNum;
            }

            $gUser = User::create([
                'name' => $cleanName,
                'username' => $username,
                'email' => null,
                'password' => Hash::make('situraja123'),
                'is_active' => true,
            ]);

            if ($ortuRoleId) {
                $gUser->roles()->attach($ortuRoleId, [
                    'assigned_by' => $actorUserId,
                    'assigned_at' => now(),
                ]);
            }

            $guardian = Guardian::create([
                'user_id' => $gUser->id,
                'full_name' => $cleanName,
                'phone' => $cleanPhone,
                'email' => null,
                'is_active' => true,
            ]);
        }

        $guardian->students()->syncWithoutDetaching([
            $student->id => [
                'relationship' => $rel,
                'is_primary_contact' => true,
                'verification_status' => 'verified',
                'verified_by' => $actorUserId,
                'verified_at' => now(),
            ],
        ]);

        return $guardian;
    }

    /**
     * Membaca seluruh baris dari worksheet pertama file .xlsx menggunakan ZipArchive & SimpleXML.
     *
     * @return array<int, array<int, string>>
     */
    private function readXlsxRows(string $filePath): array
    {
        $zip = new ZipArchive();
        if ($zip->open($filePath) !== true) {
            throw new RuntimeException('File .xlsx rusak atau tidak valid.');
        }

        try {
            // 1. Baca Shared Strings (jika ada)
            $sharedStrings = [];
            $ssXml = $zip->getFromName('xl/sharedStrings.xml');
            if ($ssXml !== false) {
                $ssDoc = @simplexml_load_string($ssXml);
                if ($ssDoc !== false) {
                    $ssDoc->registerXPathNamespace('s', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
                    foreach ($ssDoc->si as $si) {
                        if (isset($si->t)) {
                            $sharedStrings[] = (string) $si->t;
                        } else {
                            $buf = '';
                            foreach ($si->r as $run) {
                                $buf .= (string) $run->t;
                            }
                            $sharedStrings[] = $buf;
                        }
                    }
                }
            }

            // 2. Temukan path worksheet pertama
            $sheetPath = 'xl/worksheets/sheet1.xml';
            if ($zip->locateName($sheetPath) === false) {
                for ($i = 0; $i < $zip->numFiles; $i++) {
                    $entryName = (string) $zip->getNameIndex($i);
                    if (preg_match('#^xl/worksheets/sheet\d+\.xml$#i', $entryName)) {
                        $sheetPath = $entryName;
                        break;
                    }
                }
            }

            $sheetXml = $zip->getFromName($sheetPath);
            if ($sheetXml === false) {
                throw new RuntimeException('Worksheet tidak ditemukan di dalam file .xlsx.');
            }

            $sheetDoc = @simplexml_load_string($sheetXml);
            if ($sheetDoc === false || !isset($sheetDoc->sheetData)) {
                throw new RuntimeException('Isi worksheet .xlsx tidak dapat dibaca.');
            }

            $rows = [];
            foreach ($sheetDoc->sheetData->row as $rowNode) {
                $rowArr = [];
                $maxCol = -1;
                foreach ($rowNode->c as $cell) {
                    $ref = (string) $cell['r'];
                    $colIdx = $this->columnLettersToIndex(preg_replace('/[0-9]/', '', $ref));
                    $type = (string) $cell['t'];

                    $val = '';
                    if ($type === 's') {
                        $idx = (int) $cell->v;
                        $val = $sharedStrings[$idx] ?? '';
                    } elseif ($type === 'inlineStr') {
                        if (isset($cell->is->t)) {
                            $val = (string) $cell->is->t;
                        } elseif (isset($cell->is->r)) {
                            foreach ($cell->is->r as $run) {
                                $val .= (string) $run->t;
                            }
                        }
                    } elseif ($type === 'b') {
                        $val = ((string) $cell->v === '1') ? 'TRUE' : 'FALSE';
                    } else {
                        $val = isset($cell->v) ? (string) $cell->v : '';
                    }

                    $rowArr[$colIdx] = trim($val);
                    if ($colIdx > $maxCol) {
                        $maxCol = $colIdx;
                    }
                }

                if ($maxCol >= 0) {
                    $normalized = [];
                    for ($c = 0; $c <= $maxCol; $c++) {
                        $normalized[$c] = $rowArr[$c] ?? '';
                    }
                    $rows[] = $normalized;
                } else {
                    $rows[] = [];
                }
            }

            return $rows;
        } finally {
            $zip->close();
        }
    }

    /**
     * Membaca seluruh baris dari file CSV (mendukung koma, titik koma, dan tab + UTF-8 BOM).
     *
     * @return array<int, array<int, string>>
     */
    private function readCsvRows(string $filePath): array
    {
        $content = file_get_contents($filePath);
        if ($content === false) {
            return [];
        }

        // Hapus UTF-8 BOM jika ada
        $content = preg_replace('/^\xEF\xBB\xBF/', '', $content);
        $lines = preg_split("/\r\n|\n|\r/", $content);

        // Deteksi pemisah kolom (; vs , vs tab)
        $delimiter = ',';
        foreach ($lines as $line) {
            if (trim($line) === '') {
                continue;
            }
            $semicolons = substr_count($line, ';');
            $commas = substr_count($line, ',');
            $tabs = substr_count($line, "\t");
            if ($semicolons > $commas && $semicolons >= $tabs) {
                $delimiter = ';';
            } elseif ($tabs > $commas && $tabs > $semicolons) {
                $delimiter = "\t";
            }
            break;
        }

        $rows = [];
        foreach ($lines as $line) {
            if (trim($line) === '') {
                $rows[] = [];
                continue;
            }
            $parsed = str_getcsv($line, $delimiter);
            $rows[] = array_map(fn ($v) => trim((string) $v), $parsed);
        }

        return $rows;
    }

    /**
     * Mendeteksi baris header dan memetakan indeks kolom berdasarkan variasi nama kolom Indonesia/Inggris.
     *
     * @param  array<int, array<int, string>>  $rows
     * @return array{row_index: int, map: array<string, int>}|null
     */
    private function detectHeaderRow(array $rows): ?array
    {
        $maxScan = min(12, count($rows));

        for ($r = 0; $r < $maxScan; $r++) {
            $map = [];
            foreach ($rows[$r] as $colIdx => $label) {
                $norm = strtolower(trim(preg_replace('/[^a-z0-9]+/i', ' ', $label)));
                if ($norm === '') {
                    continue;
                }

                if (!isset($map['nisn']) && str_contains($norm, 'nisn')) {
                    $map['nisn'] = $colIdx;
                } elseif (!isset($map['nis']) && ($norm === 'nis' || str_starts_with($norm, 'nis ') || str_contains($norm, 'nomor induk') || str_contains($norm, 'no induk'))) {
                    $map['nis'] = $colIdx;
                } elseif (!isset($map['guardian_phone']) && preg_match('/\b(hp|telp|telepon|whatsapp|wa|phone)\b/', $norm)) {
                    $map['guardian_phone'] = $colIdx;
                } elseif (!isset($map['guardian_relationship']) && (str_contains($norm, 'hubungan') || str_contains($norm, 'relasi'))) {
                    $map['guardian_relationship'] = $colIdx;
                } elseif (!isset($map['guardian_name']) && (str_contains($norm, 'orang tua') || str_contains($norm, 'orangtua') || str_contains($norm, 'ortu') || str_contains($norm, 'wali') || str_contains($norm, 'ayah') || str_contains($norm, 'ibu') || str_contains($norm, 'guardian') || str_contains($norm, 'parent'))) {
                    $map['guardian_name'] = $colIdx;
                } elseif (!isset($map['full_name']) && (str_contains($norm, 'nama') || $norm === 'name' || $norm === 'full name')) {
                    $map['full_name'] = $colIdx;
                } elseif (!isset($map['gender']) && (str_contains($norm, 'kelamin') || $norm === 'jk' || $norm === 'l p' || str_contains($norm, 'gender'))) {
                    $map['gender'] = $colIdx;
                } elseif (!isset($map['ttl']) && (
                    (str_contains($norm, 'tempat') && (str_contains($norm, 'tanggal') || str_contains($norm, 'tgl')))
                    || $norm === 'ttl'
                )) {
                    $map['ttl'] = $colIdx;
                } elseif (!isset($map['birth_place']) && (str_contains($norm, 'tempat') || str_contains($norm, 'birth place'))) {
                    $map['birth_place'] = $colIdx;
                } elseif (!isset($map['birth_date']) && (str_contains($norm, 'tanggal lahir') || str_contains($norm, 'tgl lahir') || str_contains($norm, 'birth date') || $norm === 'tanggal' || $norm === 'tgl')) {
                    $map['birth_date'] = $colIdx;
                } elseif (!isset($map['class']) && (str_contains($norm, 'kelas') || $norm === 'class')) {
                    $map['class'] = $colIdx;
                }
            }

            if (isset($map['nis']) && isset($map['full_name'])) {
                return [
                    'row_index' => $r,
                    'map' => $map,
                ];
            }
        }

        return null;
    }

    private function cellValue(array $cells, ?int $index): string
    {
        if ($index === null) {
            return '';
        }
        return trim((string) ($cells[$index] ?? ''));
    }

    private function columnLettersToIndex(string $letters): int
    {
        $letters = strtoupper($letters);
        $index = 0;
        $len = strlen($letters);
        for ($i = 0; $i < $len; $i++) {
            $index = ($index * 26) + (ord($letters[$i]) - ord('A') + 1);
        }
        return max(0, $index - 1);
    }

    private function normalizeDigits(string $raw): string
    {
        $clean = ltrim(trim($raw), "'");
        if ($clean === '') {
            return '';
        }
        // Tangani notasi ilmiah dari Excel (mis. 1.01234E+09)
        if (preg_match('/^[0-9]+(\.[0-9]+)?e[\+\-]?[0-9]+$/i', $clean)) {
            $clean = sprintf('%.0f', (float) $clean);
        } elseif (preg_match('/^([0-9]+)\.0+$/', $clean, $m)) {
            $clean = $m[1];
        }
        return preg_replace('/[^0-9]/', '', $clean) ?? '';
    }

    private function normalizeGender(string $raw): ?string
    {
        $val = strtolower(trim($raw));
        if ($val === '') {
            return null;
        }
        if (in_array($val, ['l', 'lk', 'laki', 'laki-laki', 'laki laki', 'pria', 'male', 'm'], true)) {
            return 'L';
        }
        if (in_array($val, ['p', 'pr', 'perempuan', 'wanita', 'female', 'f', 'w'], true)) {
            return 'P';
        }
        return null;
    }

    private function normalizeRelationship(string $raw): string
    {
        $val = strtolower(trim($raw));
        if (str_contains($val, 'ayah') || str_contains($val, 'bapak')) {
            return 'ayah';
        }
        if (str_contains($val, 'ibu') || str_contains($val, 'mama')) {
            return 'ibu';
        }
        if (str_contains($val, 'lain')) {
            return 'lainnya';
        }
        return 'wali';
    }

    /**
     * Memecah kolom gabungan "Sumedang, 14 Mei 2010" atau "Bandung, 14/05/2010".
     *
     * @return array{0: ?string, 1: ?string}
     */
    private function parseCombinedTtl(string $raw): array
    {
        $clean = trim($raw);
        if ($clean === '') {
            return [null, null];
        }

        if (str_contains($clean, ',')) {
            [$placePart, $datePart] = array_map('trim', explode(',', $clean, 2));
            $place = $placePart !== '' ? mb_substr($placePart, 0, 120) : null;
            $date = $this->parseBirthDate($datePart);
            return [$place, $date];
        }

        // Jika tidak ada koma, coba ekstrak tanggal saja
        $date = $this->parseBirthDate($clean);
        return $date ? [null, $date] : [mb_substr($clean, 0, 120), null];
    }

    /**
     * Mengonversi tanggal lahir dari angka serial Excel, ISO, DD/MM/YYYY, atau nama bulan Indonesia.
     */
    private function parseBirthDate(string $raw): ?string
    {
        $val = ltrim(trim($raw), "'");
        if ($val === '' || $val === '-') {
            return null;
        }

        // 1. Excel serial date number (misal 40312 => 2010-05-14)
        if (is_numeric($val)) {
            $num = (float) $val;
            if ($num >= 10000 && $num <= 70000) {
                try {
                    return Carbon::create(1899, 12, 30, 0, 0, 0, 'Asia/Jakarta')
                        ->addDays((int) floor($num))
                        ->toDateString();
                } catch (\Throwable $e) {
                    return null;
                }
            }
            return null;
        }

        // 2. Ganti nama bulan Bahasa Indonesia ke Bahasa Inggris
        $idMonths = [
            'januari' => 'January', 'februari' => 'February', 'pebruari' => 'February',
            'maret' => 'March', 'april' => 'April', 'mei' => 'May', 'juni' => 'June',
            'juli' => 'July', 'agustus' => 'August', 'agt' => 'Aug', 'agu' => 'Aug',
            'september' => 'September', 'oktober' => 'October', 'okt' => 'Oct',
            'november' => 'November', 'nopember' => 'November', 'desember' => 'December', 'des' => 'Dec',
        ];
        $translated = str_ireplace(array_keys($idMonths), array_values($idMonths), $val);

        $formats = ['Y-m-d', 'd/m/Y', 'd-m-Y', 'd.m.Y', 'Y/m/d', 'd F Y', 'd M Y', 'j F Y', 'j M Y'];
        foreach ($formats as $fmt) {
            try {
                $dt = Carbon::createFromFormat($fmt, $translated, 'Asia/Jakarta');
                if ($dt && $dt->year >= 1980 && $dt->year <= 2030) {
                    return $dt->toDateString();
                }
            } catch (\Throwable $e) {
                // coba format berikutnya
            }
        }

        try {
            $dt = Carbon::parse($translated, 'Asia/Jakarta');
            if ($dt->year >= 1980 && $dt->year <= 2030) {
                return $dt->toDateString();
            }
        } catch (\Throwable $e) {
            return null;
        }

        return null;
    }

    /**
     * Membuat binary .xlsx valid secara native menggunakan ZipArchive.
     */
    private function buildSimpleXlsx(array $rows, array $colWidths, array $merges = []): string
    {
        $esc = fn (string $v) => htmlspecialchars($v, ENT_XML1 | ENT_QUOTES, 'UTF-8');

        $colLetter = function (int $index): string {
            $letter = '';
            $n = $index + 1;
            while ($n > 0) {
                $rem = ($n - 1) % 26;
                $letter = chr(65 + $rem) . $letter;
                $n = intdiv($n - 1, 26);
            }
            return $letter;
        };

        $colsXml = '<cols>';
        foreach ($colWidths as $idx => $w) {
            $cNum = $idx + 1;
            $colsXml .= "<col min=\"{$cNum}\" max=\"{$cNum}\" width=\"{$w}\" customWidth=\"1\"/>";
        }
        $colsXml .= '</cols>';

        $sheetDataXml = '<sheetData>';
        foreach ($rows as $rIdx => $rowSpec) {
            $rowNum = $rIdx + 1;
            $style = (int) ($rowSpec['style'] ?? 0);
            $cells = $rowSpec['cells'] ?? [];
            $sheetDataXml .= "<row r=\"{$rowNum}\">";
            foreach ($cells as $cIdx => $val) {
                $valStr = (string) $val;
                $ref = $colLetter($cIdx) . $rowNum;
                $sAttr = $style > 0 ? " s=\"{$style}\"" : '';
                if ($valStr !== '') {
                    $sheetDataXml .= "<c r=\"{$ref}\" t=\"inlineStr\"{$sAttr}><is><t>{$esc($valStr)}</t></is></c>";
                } elseif ($style > 0) {
                    $sheetDataXml .= "<c r=\"{$ref}\"{$sAttr}/>";
                }
            }
            $sheetDataXml .= '</row>';
        }
        $sheetDataXml .= '</sheetData>';

        $mergeXml = '';
        if (!empty($merges)) {
            $mergeXml = '<mergeCells count="' . count($merges) . '">';
            foreach ($merges as $m) {
                $mergeXml .= "<mergeCell ref=\"{$m}\"/>";
            }
            $mergeXml .= '</mergeCells>';
        }

        $sheet1Xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . $colsXml . $sheetDataXml . $mergeXml
            . '</worksheet>';

        $stylesXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<fonts count="3">'
            . '<font><sz val="10"/><name val="Calibri"/></font>'
            . '<font><b/><sz val="10"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font>'
            . '<font><b/><sz val="12"/><color rgb="FF092540"/><name val="Calibri"/></font>'
            . '</fonts>'
            . '<fills count="3">'
            . '<fill><patternFill patternType="none"/></fill>'
            . '<fill><patternFill patternType="gray125"/></fill>'
            . '<fill><patternFill patternType="solid"><fgColor rgb="FF092540"/><bgColor indexed="64"/></patternFill></fill>'
            . '</fills>'
            . '<borders count="2">'
            . '<border><left/><right/><top/><bottom/><diagonal/></border>'
            . '<border><left style="thin"><color rgb="FFCBD5E1"/></left><right style="thin"><color rgb="FFCBD5E1"/></right><top style="thin"><color rgb="FFCBD5E1"/></top><bottom style="thin"><color rgb="FFCBD5E1"/></bottom><diagonal/></border>'
            . '</borders>'
            . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            . '<cellXfs count="4">'
            . '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            . '<xf numFmtId="0" fontId="1" fillId="2" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1"/>'
            . '<xf numFmtId="0" fontId="2" fillId="0" borderId="0" xfId="0" applyFont="1"/>'
            . '<xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyBorder="1"/>'
            . '</cellXfs></styleSheet>';

        $workbookXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<sheets><sheet name="Data Siswa" sheetId="1" r:id="rId1"/></sheets></workbook>';

        $workbookRelsXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
            . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
            . '</Relationships>';

        $rootRelsXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            . '</Relationships>';

        $contentTypesXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            . '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            . '</Types>';

        $tmpFile = tempnam(sys_get_temp_dir(), 'edukara_tpl_');
        $zip = new ZipArchive();
        if ($zip->open($tmpFile, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Gagal membuat template Excel.');
        }

        $zip->addFromString('[Content_Types].xml', $contentTypesXml);
        $zip->addFromString('_rels/.rels', $rootRelsXml);
        $zip->addFromString('xl/workbook.xml', $workbookXml);
        $zip->addFromString('xl/_rels/workbook.xml.rels', $workbookRelsXml);
        $zip->addFromString('xl/styles.xml', $stylesXml);
        $zip->addFromString('xl/worksheets/sheet1.xml', $sheet1Xml);
        $zip->close();

        $binary = (string) file_get_contents($tmpFile);
        @unlink($tmpFile);

        return $binary;
    }
}
