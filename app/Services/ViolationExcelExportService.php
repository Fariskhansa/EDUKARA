<?php

namespace App\Services;

use App\Models\SchoolClass;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use RuntimeException;
use ZipArchive;

class ViolationExcelExportService
{
    /**
     * Menghasilkan nama file .xlsx yang informatif berdasarkan kelas dan periode aktif.
     */
    public function buildFileName(?SchoolClass $schoolClass, ?string $startDate, ?string $endDate): string
    {
        $classSlug = $schoolClass
            ? preg_replace('/[^A-Za-z0-9]+/', '_', trim($schoolClass->name))
            : 'Semua_Kelas';
        $classSlug = trim((string) $classSlug, '_');

        $monthNames = [
            1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
            5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
            9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
        ];

        $periodSlug = Carbon::now('Asia/Jakarta')->format('Y');
        if (!empty($startDate) && !empty($endDate)) {
            $s = Carbon::parse($startDate, 'Asia/Jakarta');
            $e = Carbon::parse($endDate, 'Asia/Jakarta');
            if ($s->year === $e->year && $s->month === $e->month && $s->day === 1 && $e->day === $e->daysInMonth) {
                $periodSlug = ($monthNames[$s->month] ?? $s->format('m')) . '_' . $s->year;
            } else {
                $periodSlug = $s->format('Ymd') . '_sd_' . $e->format('Ymd');
            }
        } elseif (!empty($startDate)) {
            $periodSlug = 'Mulai_' . Carbon::parse($startDate, 'Asia/Jakarta')->format('Ymd');
        } elseif (!empty($endDate)) {
            $periodSlug = 'Hingga_' . Carbon::parse($endDate, 'Asia/Jakarta')->format('Ymd');
        }

        return "Laporan_Pelanggaran_{$classSlug}_{$periodSlug}.xlsx";
    }

    /**
     * Memformat label periode laporan yang jelas untuk informasi header Excel.
     */
    public function formatPeriodLabel(?string $startDate, ?string $endDate): string
    {
        if (!empty($startDate) && !empty($endDate)) {
            $s = Carbon::parse($startDate, 'Asia/Jakarta')->translatedFormat('d M Y');
            $e = Carbon::parse($endDate, 'Asia/Jakarta')->translatedFormat('d M Y');
            return "{$s} s.d. {$e}";
        }
        if (!empty($startDate)) {
            return 'Mulai ' . Carbon::parse($startDate, 'Asia/Jakarta')->translatedFormat('d M Y');
        }
        if (!empty($endDate)) {
            return 'Hingga ' . Carbon::parse($endDate, 'Asia/Jakarta')->translatedFormat('d M Y');
        }

        return 'Semua Periode';
    }

    /**
     * Menghasilkan binary file .xlsx OpenXML dengan 2 sheet:
     * Sheet 1: Laporan Pelanggaran (sesuai 9 kolom FR-16 + metadata periode & kelas)
     * Sheet 2: Rekap Poin Siswa (akumulasi poin per siswa sesuai filter aktif)
     */
    public function generateXlsx(
        Collection $violations,
        Collection $studentRecap,
        array $summary,
        ?SchoolClass $schoolClass,
        ?string $startDate,
        ?string $endDate,
        string $exportedByName
    ): string {
        if (!class_exists(ZipArchive::class)) {
            throw new RuntimeException('Ekstensi PHP ZipArchive diperlukan untuk ekspor Excel (.xlsx).');
        }

        $periodLabel = $this->formatPeriodLabel($startDate, $endDate);
        $classLabel = $schoolClass ? "Kelas {$schoolClass->name}" : 'Semua Kelas';
        $printedAt = Carbon::now('Asia/Jakarta')->format('d/m/Y H:i') . ' WIB';
        $upperSchoolName = mb_strtoupper(\App\Models\SchoolSetting::schoolProfile()['name']);

        // --- Build Sheet 1: Laporan Pelanggaran ---
        $sheet1Rows = [];
        $sheet1Rows[] = [
            'style' => 2,
            'cells' => ["LAPORAN PELANGGARAN SISWA — EDUKARA {$upperSchoolName}"],
        ];
        $sheet1Rows[] = [
            'style' => 0,
            'cells' => ['Periode Laporan', $periodLabel, '', 'Kelas', $classLabel],
        ];
        $sheet1Rows[] = [
            'style' => 0,
            'cells' => [
                'Total Catatan', (int) ($summary['total_violations'] ?? 0),
                '', 'Total Akumulasi Poin', (int) ($summary['total_points'] ?? 0),
                '', 'Siswa Tercatat', (int) ($summary['students_with_violations'] ?? 0),
            ],
        ];
        $sheet1Rows[] = [
            'style' => 0,
            'cells' => ['Dicetak Oleh', $exportedByName, '', 'Waktu Ekspor', $printedAt],
        ];
        $sheet1Rows[] = ['style' => 0, 'cells' => []];
        $sheet1Rows[] = [
            'style' => 1,
            'cells' => [
                'Nomor',
                'NIS',
                'Nama Siswa',
                'Kelas',
                'Tanggal Pelanggaran',
                'Jenis Pelanggaran',
                'Bobot Poin',
                'Keterangan',
                'Guru Pencatat',
            ],
        ];

        $rowNo = 1;
        $totalPoints = 0;
        foreach ($violations as $item) {
            $pts = (int) $item->points;
            $totalPoints += $pts;
            $sheet1Rows[] = [
                'style' => 3,
                'cells' => [
                    $rowNo++,
                    (string) ($item->student?->nis ?? '-'),
                    (string) ($item->student?->full_name ?? '-'),
                    (string) ($item->schoolClass?->name ?? '-'),
                    $item->occurred_at ? $item->occurred_at->timezone('Asia/Jakarta')->format('d/m/Y H:i') : '-',
                    (string) ($item->category?->name ?? '-'),
                    $pts,
                    (string) ($item->description ?: '-'),
                    (string) ($item->reporter_display_name),
                ],
            ];
        }

        if ($violations->isEmpty()) {
            $sheet1Rows[] = [
                'style' => 3,
                'cells' => ['Tidak ada data pelanggaran tercatat pada periode/kelas yang dipilih.'],
            ];
        } else {
            $sheet1Rows[] = [
                'style' => 4,
                'cells' => ['', '', '', '', '', 'TOTAL AKUMULASI POIN', $totalPoints, '', ''],
            ];
        }

        $sheet1Merges = ['A1:I1'];
        if ($violations->isEmpty()) {
            $sheet1Merges[] = 'A7:I7';
        }
        $sheet1Cols = [8, 15, 26, 12, 19, 34, 13, 40, 26];

        // --- Build Sheet 2: Rekap Poin Siswa ---
        $sheet2Rows = [];
        $sheet2Rows[] = [
            'style' => 2,
            'cells' => ["REKAPITULASI AKUMULASI POIN SISWA — EDUKARA {$upperSchoolName}"],
        ];
        $sheet2Rows[] = [
            'style' => 0,
            'cells' => ['Periode Laporan', $periodLabel, '', 'Kelas', $classLabel],
        ];
        $sheet2Rows[] = ['style' => 0, 'cells' => []];
        $sheet2Rows[] = [
            'style' => 1,
            'cells' => [
                'Nomor',
                'NIS',
                'Nama Siswa',
                'Kelas',
                'Jumlah Pelanggaran',
                'Total Akumulasi Poin',
            ],
        ];

        $recapNo = 1;
        $recapTotalCases = 0;
        $recapTotalPoints = 0;
        foreach ($studentRecap as $rec) {
            $cases = (int) $rec->violations_count;
            $pts = (int) $rec->total_points;
            $recapTotalCases += $cases;
            $recapTotalPoints += $pts;
            $sheet2Rows[] = [
                'style' => 3,
                'cells' => [
                    $recapNo++,
                    (string) $rec->nis,
                    (string) $rec->full_name,
                    (string) $rec->class_name,
                    $cases,
                    $pts,
                ],
            ];
        }

        if ($studentRecap->isEmpty()) {
            $sheet2Rows[] = [
                'style' => 3,
                'cells' => ['Belum ada siswa tercatat pelanggaran pada filter ini.'],
            ];
        } else {
            $sheet2Rows[] = [
                'style' => 4,
                'cells' => ['', '', '', 'TOTAL', $recapTotalCases, $recapTotalPoints],
            ];
        }

        $sheet2Merges = ['A1:F1'];
        if ($studentRecap->isEmpty()) {
            $sheet2Merges[] = 'A5:F5';
        }
        $sheet2Cols = [8, 15, 28, 12, 20, 22];

        return $this->packageWorkbook([
            [
                'name' => 'Laporan Pelanggaran',
                'rows' => $sheet1Rows,
                'merges' => $sheet1Merges,
                'cols' => $sheet1Cols,
            ],
            [
                'name' => 'Rekap Poin Siswa',
                'rows' => $sheet2Rows,
                'merges' => $sheet2Merges,
                'cols' => $sheet2Cols,
            ],
        ]);
    }

    /**
     * Menyusun arsip OpenXML (.xlsx) dengan dukungan multi-sheet.
     */
    private function packageWorkbook(array $sheets): string
    {
        $esc = fn (string $v) => htmlspecialchars($v, ENT_XML1 | ENT_QUOTES, 'UTF-8');

        $contentTypes = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>';

        $workbookSheetsXml = '';
        $workbookRelsXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rIdStyles" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>';

        $sheetFiles = [];
        foreach ($sheets as $idx => $sheet) {
            $sheetNumber = $idx + 1;
            $rId = 'rId' . $sheetNumber;
            $partPath = "/xl/worksheets/sheet{$sheetNumber}.xml";
            $contentTypes .= '<Override PartName="' . $partPath . '" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';

            $safeName = substr(str_replace([':', '\\', '/', '?', '*', '[', ']'], '', (string) $sheet['name']), 0, 31);
            $workbookSheetsXml .= '<sheet name="' . $esc($safeName) . '" sheetId="' . $sheetNumber . '" r:id="' . $rId . '"/>';
            $workbookRelsXml .= '<Relationship Id="' . $rId . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet' . $sheetNumber . '.xml"/>';

            $sheetFiles["xl/worksheets/sheet{$sheetNumber}.xml"] = $this->buildWorksheetXml(
                $sheet['rows'],
                $sheet['merges'] ?? [],
                $sheet['cols'] ?? []
            );
        }

        $contentTypes .= '</Types>';
        $workbookRelsXml .= '</Relationships>';

        $rootRelsXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            . '</Relationships>';

        $workbookXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<sheets>' . $workbookSheetsXml . '</sheets>'
            . '</workbook>';

        $stylesXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<fonts count="4">'
            . '<font><sz val="11"/><name val="Calibri"/><color rgb="FF0F172A"/></font>'
            . '<font><b/><sz val="11"/><name val="Calibri"/><color rgb="FFFFFFFF"/></font>'
            . '<font><b/><sz val="13"/><name val="Calibri"/><color rgb="FF092540"/></font>'
            . '<font><b/><sz val="11"/><name val="Calibri"/><color rgb="FF092540"/></font>'
            . '</fonts>'
            . '<fills count="4">'
            . '<fill><patternFill patternType="none"/></fill>'
            . '<fill><patternFill patternType="gray125"/></fill>'
            . '<fill><patternFill patternType="solid"><fgColor rgb="FF092540"/></patternFill></fill>'
            . '<fill><patternFill patternType="solid"><fgColor rgb="FFE0F2FE"/></patternFill></fill>'
            . '</fills>'
            . '<borders count="2">'
            . '<border/>'
            . '<border><left style="thin"><color rgb="FFCBD5E1"/></left><right style="thin"><color rgb="FFCBD5E1"/></right><top style="thin"><color rgb="FFCBD5E1"/></top><bottom style="thin"><color rgb="FFCBD5E1"/></bottom></border>'
            . '</borders>'
            . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            . '<cellXfs count="5">'
            . '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            . '<xf numFmtId="0" fontId="1" fillId="2" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment vertical="center" horizontal="center" wrapText="1"/></xf>'
            . '<xf numFmtId="0" fontId="2" fillId="3" borderId="0" xfId="0" applyFont="1" applyFill="1" applyAlignment="1"><alignment vertical="center"/></xf>'
            . '<xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyBorder="1" applyAlignment="1"><alignment vertical="top" wrapText="1"/></xf>'
            . '<xf numFmtId="0" fontId="3" fillId="3" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment vertical="center"/></xf>'
            . '</cellXfs>'
            . '</styleSheet>';

        $tmpFile = tempnam(sys_get_temp_dir(), 'edukara_vio_xlsx_');
        if ($tmpFile === false) {
            throw new RuntimeException('Gagal membuat file sementara untuk ekspor Excel.');
        }

        $zip = new ZipArchive();
        if ($zip->open($tmpFile, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            @unlink($tmpFile);
            throw new RuntimeException('Gagal menginisialisasi arsip Excel (.xlsx).');
        }

        $zip->addFromString('[Content_Types].xml', $contentTypes);
        $zip->addFromString('_rels/.rels', $rootRelsXml);
        $zip->addFromString('xl/workbook.xml', $workbookXml);
        $zip->addFromString('xl/_rels/workbook.xml.rels', $workbookRelsXml);
        $zip->addFromString('xl/styles.xml', $stylesXml);

        foreach ($sheetFiles as $path => $xmlContent) {
            $zip->addFromString($path, $xmlContent);
        }

        $zip->close();
        $binary = (string) file_get_contents($tmpFile);
        @unlink($tmpFile);

        return $binary;
    }

    private function buildWorksheetXml(array $rows, array $merges, array $colWidths): string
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

        $colsXml = '';
        if (!empty($colWidths)) {
            $colsXml = '<cols>';
            foreach ($colWidths as $idx => $width) {
                $colNum = $idx + 1;
                $colsXml .= "<col min=\"{$colNum}\" max=\"{$colNum}\" width=\"{$width}\" customWidth=\"1\"/>";
            }
            $colsXml .= '</cols>';
        }

        $rowsXml = '';
        $rowNum = 1;
        foreach ($rows as $rowDef) {
            $style = (int) ($rowDef['style'] ?? 0);
            $cells = $rowDef['cells'] ?? [];
            $sAttr = $style > 0 ? " s=\"{$style}\"" : '';
            $rowsXml .= "<row r=\"{$rowNum}\">";

            foreach ($cells as $colIdx => $val) {
                $colRef = $colLetter((int) $colIdx) . $rowNum;
                if (is_int($val) || is_float($val)) {
                    $rowsXml .= "<c r=\"{$colRef}\" t=\"n\"{$sAttr}><v>{$val}</v></c>";
                } else {
                    $strVal = (string) $val;
                    if ($strVal !== '') {
                        $rowsXml .= "<c r=\"{$colRef}\" t=\"inlineStr\"{$sAttr}><is><t>{$esc($strVal)}</t></is></c>";
                    } elseif ($style > 0) {
                        $rowsXml .= "<c r=\"{$colRef}\"{$sAttr}/>";
                    }
                }
            }

            $rowsXml .= '</row>';
            $rowNum++;
        }

        $mergeXml = '';
        if (!empty($merges)) {
            $mergeXml = '<mergeCells count="' . count($merges) . '">';
            foreach ($merges as $ref) {
                $mergeXml .= '<mergeCell ref="' . $esc($ref) . '"/>';
            }
            $mergeXml .= '</mergeCells>';
        }

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . $colsXml
            . '<sheetData>' . $rowsXml . '</sheetData>'
            . $mergeXml
            . '</worksheet>';
    }
}
