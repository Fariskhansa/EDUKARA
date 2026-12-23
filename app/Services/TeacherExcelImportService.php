<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\Role;
use App\Models\SchoolSetting;
use App\Models\Teacher;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use RuntimeException;
use ZipArchive;

class TeacherExcelImportService
{
    private const DEFAULT_PASSWORD = 'situraja123';

    /**
     * Membuat file template Excel (.xlsx) resmi untuk import daftar guru.
     */
    public function generateTemplateXlsx(): string
    {
        $schoolName = mb_strtoupper(SchoolSetting::schoolProfile()['name']);

        $rows = [
            [
                'style' => 2,
                'cells' => ["TEMPLATE IMPORT DATA GURU — EDUKARA {$schoolName}"],
            ],
            [
                'style' => 0,
                'cells' => ['Petunjuk: Isi mulai baris ke-5. Password default akun baru: situraja123 (jika dikosongkan). Kolom Jabatan/Role opsional: Guru, Wakasek Kesiswaan, Wakasek Kurikulum, atau Kepala Sekolah.'],
            ],
            [
                'style' => 0,
                'cells' => [],
            ],
            [
                'style' => 1,
                'cells' => [
                    'NIP',
                    'Nama Lengkap & Gelar',
                    'Email (Opsional)',
                    'Nomor Telepon (Opsional)',
                    'Jabatan / Role (Opsional)',
                    'Password Awal (Opsional)',
                ],
            ],
            [
                'style' => 3,
                'cells' => [
                    '198501012010011001',
                    'Drs. Budi Santoso, M.Pd.',
                    'budi.santoso@sman-situraja.sch.id',
                    '081234567801',
                    'Guru',
                    '',
                ],
            ],
            [
                'style' => 3,
                'cells' => [
                    '198203152009021002',
                    'Dra. Siti Rahmawati, M.M.',
                    'siti.rahmawati@sman-situraja.sch.id',
                    '081234567802',
                    'Wakasek Kesiswaan',
                    '',
                ],
            ],
        ];

        return $this->buildSimpleXlsx($rows, [24, 30, 28, 22, 24, 22], ['A1:F1', 'A2:F2']);
    }

    /**
     * Memproses file Excel (.xlsx) atau CSV dan melakukan upsert daftar guru.
     *
     * @return array{created: int, updated: int, failed: int, total_processed: int, errors: array<int, string>}
     */
    public function importTeachers(UploadedFile $file, int $actorUserId): array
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

        $headerInfo = $this->detectHeaderRow($rawRows);
        if ($headerInfo === null) {
            throw new RuntimeException(
                'Header kolom tidak dikenali. Pastikan file memiliki minimal kolom "NIP" dan "Nama" (gunakan tombol Unduh Template Excel).'
            );
        }

        $headerRowIdx = $headerInfo['row_index'];
        $colMap = $headerInfo['map'];
        $dataRows = array_slice($rawRows, $headerRowIdx + 1, null, true);

        $roleIdsByName = Role::query()
            ->whereIn('name', ['guru', 'wakasek_kesiswaan', 'wakasek_kurikulum', 'kepala_sekolah'])
            ->pluck('id', 'name')
            ->map(fn ($id) => (int) $id)
            ->all();

        $created = 0;
        $updated = 0;
        $errors = [];

        foreach ($dataRows as $rowIdx => $cells) {
            $lineNumber = $rowIdx + 1;

            // Lewati baris kosong total
            $nonEmpty = array_filter($cells, fn ($v) => trim((string) $v) !== '');
            if (empty($nonEmpty)) {
                continue;
            }

            $rawNip = $this->cellValue($cells, $colMap['nip'] ?? null);
            $nip = $this->normalizeNip($rawNip);
            $fullName = $this->cellValue($cells, $colMap['full_name'] ?? null);

            if ($nip === '') {
                $errors[] = "Baris {$lineNumber}: NIP guru kosong atau tidak valid.";
                continue;
            }

            if (mb_strlen($nip) > 30) {
                $errors[] = "Baris {$lineNumber}: NIP '{$nip}' melebihi 30 karakter.";
                continue;
            }

            if ($fullName === '') {
                $errors[] = "Baris {$lineNumber}: Nama lengkap guru wajib diisi (NIP: {$nip}).";
                continue;
            }

            $fullName = mb_substr($fullName, 0, 255);
            $rawEmail = $this->cellValue($cells, $colMap['email'] ?? null);
            $rawPhone = $this->cellValue($cells, $colMap['phone'] ?? null);
            $phone = $rawPhone !== '' ? mb_substr($rawPhone, 0, 30) : null;
            $rawRole = $this->cellValue($cells, $colMap['role'] ?? null);
            $rawPassword = $this->cellValue($cells, $colMap['password'] ?? null);

            $validPassword = null;
            if ($rawPassword !== '') {
                if (mb_strlen($rawPassword) >= 6) {
                    $validPassword = mb_substr($rawPassword, 0, 100);
                } else {
                    $errors[] = "Baris {$lineNumber}: Password kurang dari 6 karakter untuk NIP {$nip}, password default/lama digunakan.";
                }
            }

            $additionalRoles = $this->parseAdditionalRoles($rawRole);
            $resolvedRoleNames = array_values(array_unique(array_merge(['guru'], $additionalRoles)));

            $emailCandidate = null;
            if ($rawEmail !== '') {
                if (filter_var($rawEmail, FILTER_VALIDATE_EMAIL) && mb_strlen($rawEmail) <= 255) {
                    $emailCandidate = strtolower($rawEmail);
                } else {
                    $errors[] = "Baris {$lineNumber}: Email '{$rawEmail}' tidak valid, kolom email dilewati.";
                }
            }

            try {
                $status = DB::transaction(function () use (
                    $nip,
                    $fullName,
                    $emailCandidate,
                    $phone,
                    $validPassword,
                    $resolvedRoleNames,
                    $roleIdsByName,
                    $actorUserId,
                    $lineNumber,
                    &$errors
                ) {
                    $existing = Teacher::with('user')->where('nip', $nip)->first();

                    $roleSyncPayload = [];
                    foreach ($resolvedRoleNames as $rName) {
                        if (isset($roleIdsByName[$rName])) {
                            $roleSyncPayload[$roleIdsByName[$rName]] = [
                                'assigned_by' => $actorUserId,
                                'assigned_at' => now(),
                            ];
                        }
                    }

                    if ($existing) {
                        $teacherUpdates = [
                            'full_name' => $fullName,
                            'is_active' => true,
                        ];
                        if ($phone !== null) {
                            $teacherUpdates['phone'] = $phone;
                        }
                        $existing->update($teacherUpdates);

                        $user = $existing->user;
                        if (!$user) {
                            $usableEmail = null;
                            if ($emailCandidate !== null) {
                                $emailTaken = User::where('email', $emailCandidate)->exists();
                                if (!$emailTaken) {
                                    $usableEmail = $emailCandidate;
                                } else {
                                    $errors[] = "Baris {$lineNumber}: Email '{$emailCandidate}' tidak valid/sudah dipakai akun lain, kolom email dilewati.";
                                }
                            }

                            $user = User::create([
                                'name' => $fullName,
                                'username' => $this->generateUniqueUsername($nip),
                                'email' => $usableEmail,
                                'password' => Hash::make($validPassword ?: self::DEFAULT_PASSWORD),
                                'is_active' => true,
                            ]);
                            $existing->update(['user_id' => $user->id]);
                        } else {
                            $userUpdates = [
                                'name' => $fullName,
                                'is_active' => true,
                            ];

                            if ($emailCandidate !== null) {
                                $emailTaken = User::where('email', $emailCandidate)
                                    ->where('id', '!=', $user->id)
                                    ->exists();
                                if (!$emailTaken) {
                                    $userUpdates['email'] = $emailCandidate;
                                } else {
                                    $errors[] = "Baris {$lineNumber}: Email '{$emailCandidate}' tidak valid/sudah dipakai akun lain, kolom email dilewati.";
                                }
                            }

                            if ($validPassword !== null) {
                                $userUpdates['password'] = Hash::make($validPassword);
                            }

                            $user->update($userUpdates);
                        }

                        if (!empty($roleSyncPayload)) {
                            $user->roles()->syncWithoutDetaching($roleSyncPayload);
                        }

                        return 'updated';
                    }

                    // Create new Teacher + User
                    $usableEmail = null;
                    if ($emailCandidate !== null) {
                        $emailTaken = User::where('email', $emailCandidate)->exists();
                        if (!$emailTaken) {
                            $usableEmail = $emailCandidate;
                        } else {
                            $errors[] = "Baris {$lineNumber}: Email '{$emailCandidate}' tidak valid/sudah dipakai akun lain, kolom email dilewati.";
                        }
                    }

                    $user = User::create([
                        'name' => $fullName,
                        'username' => $this->generateUniqueUsername($nip),
                        'email' => $usableEmail,
                        'password' => Hash::make($validPassword ?: self::DEFAULT_PASSWORD),
                        'is_active' => true,
                    ]);

                    if (!empty($roleSyncPayload)) {
                        $user->roles()->attach($roleSyncPayload);
                    }

                    Teacher::create([
                        'user_id' => $user->id,
                        'nip' => $nip,
                        'full_name' => $fullName,
                        'phone' => $phone,
                        'is_active' => true,
                    ]);

                    return 'created';
                });

                if ($status === 'created') {
                    $created++;
                } else {
                    $updated++;
                }
            } catch (\Throwable $e) {
                $errors[] = "Baris {$lineNumber} (NIP: {$nip}): Gagal disimpan — {$e->getMessage()}";
            }
        }

        ActivityLog::record('admin.teachers.excel_imported', $actorUserId, null, [
            'created' => $created,
            'updated' => $updated,
            'failed' => count($errors),
            'filename' => $file->getClientOriginalName(),
        ]);

        return [
            'created' => $created,
            'updated' => $updated,
            'failed' => count($errors),
            'total_processed' => $created + $updated,
            'errors' => $errors,
        ];
    }

    /**
     * Membuat username unik guru dari NIP (maks 60 karakter).
     */
    private function generateUniqueUsername(string $nip): string
    {
        $clean = preg_replace('/[^0-9A-Za-z]/', '', $nip) ?: 'staff';
        $base = substr('guru_' . $clean, 0, 50);
        $username = $base;

        if (User::withTrashed()->where('username', $username)->exists()) {
            $suffix = '_' . ((int) User::withTrashed()->max('id') + 1);
            $username = substr($base, 0, 60 - strlen($suffix)) . $suffix;
            $counter = 2;
            while (User::withTrashed()->where('username', $username)->exists()) {
                $extra = '_' . $counter;
                $username = substr($base, 0, 60 - strlen($extra)) . $extra;
                $counter++;
            }
        }

        return $username;
    }

    /**
     * Memetakan teks kolom Jabatan/Role ke nama role sistem (tanpa mengizinkan elevasi admin_sistem).
     *
     * @return array<int, string>
     */
    private function parseAdditionalRoles(string $raw): array
    {
        $norm = strtolower(trim(preg_replace('/[^a-z0-9]+/i', ' ', $raw)));
        if ($norm === '') {
            return [];
        }

        $roles = [];

        if (str_contains($norm, 'kesiswaan')) {
            $roles[] = 'wakasek_kesiswaan';
        }
        if (str_contains($norm, 'kurikulum')) {
            $roles[] = 'wakasek_kurikulum';
        }
        if (str_contains($norm, 'kepala sekolah') || str_contains($norm, 'kepsek')) {
            $roles[] = 'kepala_sekolah';
        }

        return array_values(array_unique($roles));
    }

    /**
     * Menormalisasi NIP (menangani tanda petik awal, notasi ilmiah Excel, dan akhiran .0).
     */
    private function normalizeNip(string $raw): string
    {
        $clean = ltrim(trim($raw), "'");
        if ($clean === '') {
            return '';
        }

        if (preg_match('/^[0-9]+(\.[0-9]+)?e[\+\-]?[0-9]+$/i', $clean)) {
            $clean = sprintf('%.0f', (float) $clean);
        } elseif (preg_match('/^([0-9]+)\.0+$/', $clean, $m)) {
            $clean = $m[1];
        }

        return preg_replace('/[\s\-\.]+/', '', $clean) ?? '';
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

        $content = preg_replace('/^\xEF\xBB\xBF/', '', $content);
        $lines = preg_split("/\r\n|\n|\r/", $content);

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
     * Mendeteksi baris header kolom data guru (nip, email, phone, role, password sebelum full_name).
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

                if (!isset($map['nip']) && (
                    $norm === 'nip'
                    || str_starts_with($norm, 'nip ')
                    || str_contains($norm, 'nomor induk pegawai')
                    || str_contains($norm, 'no induk pegawai')
                    || str_contains($norm, 'nuptk')
                )) {
                    $map['nip'] = $colIdx;
                } elseif (!isset($map['email']) && (str_contains($norm, 'email') || str_contains($norm, 'e mail') || str_contains($norm, 'surel'))) {
                    $map['email'] = $colIdx;
                } elseif (!isset($map['phone']) && preg_match('/\b(hp|telp|telepon|whatsapp|wa|phone)\b/', $norm)) {
                    $map['phone'] = $colIdx;
                } elseif (!isset($map['role']) && (str_contains($norm, 'jabatan') || str_contains($norm, 'role') || str_contains($norm, 'tugas') || str_contains($norm, 'peran'))) {
                    $map['role'] = $colIdx;
                } elseif (!isset($map['password']) && (str_contains($norm, 'password') || str_contains($norm, 'sandi') || str_contains($norm, 'kata sandi'))) {
                    $map['password'] = $colIdx;
                } elseif (!isset($map['full_name']) && (str_contains($norm, 'nama') || $norm === 'name' || $norm === 'full name')) {
                    $map['full_name'] = $colIdx;
                }
            }

            if (isset($map['nip']) && isset($map['full_name'])) {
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
            . '<sheets><sheet name="Data Guru" sheetId="1" r:id="rId1"/></sheets></workbook>';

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

        $tmpFile = tempnam(sys_get_temp_dir(), 'edukara_tpl_guru_');
        $zip = new ZipArchive();
        if ($zip->open($tmpFile, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Gagal membuat template Excel guru.');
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
