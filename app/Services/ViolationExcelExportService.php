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
    public function buildFileName(
        ?SchoolClass $schoolClass,
        ?string $startDate,
        ?string $endDate,
        ?int $gradeLevel = null,
        ?string $month = null
    ): string {
        if ($schoolClass) {
            $classSlug = preg_replace('/[^A-Za-z0-9]+/', '_', trim($schoolClass->name));
        } elseif ($gradeLevel) {
            $classSlug = match ($gradeLevel) {
                10 => 'Angkatan_X',
                11 => 'Angkatan_XI',
                12 => 'Angkatan_XII',
                default => "Angkatan_{$gradeLevel}",
            };
        } else {
            $classSlug = 'Semua_Kelas';
        }
        $classSlug = trim((string) $classSlug, '_');

        $monthNames = [
            1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
            5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
            9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
        ];

        $periodSlug = Carbon::now('Asia/Jakarta')->format('Y');
        if (!empty($month) && preg_match('/^\d{4}-\d{2}$/', $month)) {
            $mDt = Carbon::createFromFormat('Y-m-d', $month . '-01', 'Asia/Jakarta');
            $periodSlug = ($monthNames[$mDt->month] ?? $mDt->format('m')) . '_' . $mDt->year;
        } elseif (!empty($startDate) && !empty($endDate)) {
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
        string $exportedByName,
        ?int $gradeLevel = null,
        ?string $month = null
    ): string {
        if (!class_exists(ZipArchive::class)) {
            throw new RuntimeException('Ekstensi PHP ZipArchive diperlukan untuk ekspor Excel (.xlsx).');
        }

        $periodLabel = !empty($month) && preg_match('/^\d{4}-\d{2}$/', $month)
            ? Carbon::createFromFormat('Y-m-d', $month . '-01', 'Asia/Jakarta')->locale('id')->translatedFormat('F Y')
            : $this->formatPeriodLabel($startDate, $endDate);
        $classLabel = $schoolClass
            ? "Kelas {$schoolClass->name}"
            : ($gradeLevel ? match ($gradeLevel) {
                10 => 'Angkatan Kelas X',
                11 => 'Angkatan Kelas XI',
                12 => 'Angkatan Kelas XII',
                default => "Angkatan {$gradeLevel}",
            } : 'Semua Kelas');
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

        // --- Build Sheet 3: Grafik Pelanggaran (Tabel Ringkasan Kategori + Native Bar & Pie Chart) ---
        $categoryStats = [];
        foreach ($violations as $item) {
            $catName = trim((string) ($item->category?->name ?? 'Pelanggaran Tata Tertib'));
            if ($catName === '') {
                $catName = 'Pelanggaran Tata Tertib';
            }
            if (!isset($categoryStats[$catName])) {
                $categoryStats[$catName] = ['label' => $catName, 'cases' => 0, 'points' => 0];
            }
            $categoryStats[$catName]['cases']++;
            $categoryStats[$catName]['points'] += (int) $item->points;
        }
        $categoryItems = array_values($categoryStats);
        usort($categoryItems, fn ($a, $b) => ($b['cases'] <=> $a['cases']) ?: ($b['points'] <=> $a['points']));

        $sheet3Rows = [
            [
                'style' => 2,
                'cells' => ["GRAFIK & RINGKASAN PELANGGARAN SISWA — EDUKARA {$upperSchoolName}"],
            ],
            [
                'style' => 0,
                'cells' => ['Periode Laporan', $periodLabel, $classLabel],
            ],
            ['style' => 0, 'cells' => []],
            [
                'style' => 1,
                'cells' => ['Jenis Pelanggaran', 'Jumlah Kasus', 'Total Poin'],
            ],
        ];

        $sheet3Merges = ['A1:C1'];
        $sheet3Cols = [34, 16, 16];
        $sheet3DrawingFiles = [];

        if (empty($categoryItems)) {
            $sheet3Rows[] = [
                'style' => 3,
                'cells' => ['Belum ada data pelanggaran untuk divisualisasikan pada filter ini.'],
            ];
            $sheet3Merges[] = 'A5:C5';
        } else {
            foreach ($categoryItems as $ci) {
                $sheet3Rows[] = [
                    'style' => 3,
                    'cells' => [$ci['label'], (int) $ci['cases'], (int) $ci['points']],
                ];
            }

            $chartStartRow = 5;
            $chartEndRow = 4 + count($categoryItems);
            $sheet3DrawingFiles = $this->buildViolationChartFiles(
                sheetName: 'Grafik Pelanggaran',
                categoryItems: $categoryItems,
                startRow: $chartStartRow,
                endRow: $chartEndRow,
                classLabel: $classLabel,
                periodLabel: $periodLabel,
                sheetNumber: 3
            );
        }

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
            [
                'name' => 'Grafik Pelanggaran',
                'rows' => $sheet3Rows,
                'merges' => $sheet3Merges,
                'cols' => $sheet3Cols,
                'has_drawing' => !empty($sheet3DrawingFiles),
                'drawing_files' => $sheet3DrawingFiles,
            ],
        ]);
    }

    /**
     * Membuat file relasi drawing, drawing1.xml, serta native OpenXML Bar Chart & Pie Chart untuk Sheet 3.
     *
     * @param  array<int, array{label: string, cases: int, points: int}>  $categoryItems
     * @return array<string, string>
     */
    private function buildViolationChartFiles(
        string $sheetName,
        array $categoryItems,
        int $startRow,
        int $endRow,
        string $classLabel,
        string $periodLabel,
        int $sheetNumber
    ): array {
        $esc = fn (string $v) => htmlspecialchars($v, ENT_XML1 | ENT_QUOTES, 'UTF-8');
        $formulaSheetRef = "'" . str_replace("'", "''", $sheetName) . "'";
        $catFormula = "{$formulaSheetRef}!\$A\${$startRow}:\$A\${$endRow}";
        $valFormula = "{$formulaSheetRef}!\$B\${$startRow}:\$B\${$endRow}";

        $palette = ['B91C1C', 'D97706', '1E73BE', '7C3AED', '0284C7', '16A34A', '0F766E', 'DB2777'];
        $ptCount = count($categoryItems);

        $dPtsXml = '';
        $strPtsXml = '';
        $numPtsXml = '';
        foreach ($categoryItems as $idx => $item) {
            $color = $palette[$idx % count($palette)];
            $dPtsXml .= "<c:dPt><c:idx val=\"{$idx}\"/><c:spPr><a:solidFill><a:srgbClr val=\"{$color}\"/></a:solidFill></c:spPr></c:dPt>";
            $strPtsXml .= "<c:pt idx=\"{$idx}\"><c:v>{$esc($item['label'])}</c:v></c:pt>";
            $numPtsXml .= "<c:pt idx=\"{$idx}\"><c:v>{$item['cases']}</c:v></c:pt>";
        }

        $barTitle = $esc("Grafik Batang Pelanggaran — {$classLabel} ({$periodLabel})");
        $pieTitle = $esc("Proporsi Pelanggaran — {$classLabel} ({$periodLabel})");

        $chart1Xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<c:chartSpace xmlns:c="http://schemas.openxmlformats.org/drawingml/2006/chart" xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<c:lang val="id-ID"/>'
            . '<c:chart>'
            . '<c:title><c:tx><c:rich><a:bodyPr/><a:lstStyle/><a:p><a:pPr><a:defRPr b="1" sz="1200"/></a:pPr><a:r><a:rPr lang="id-ID" b="1" sz="1200"><a:solidFill><a:srgbClr val="092540"/></a:solidFill></a:rPr><a:t>' . $barTitle . '</a:t></a:r></a:p></c:rich></c:tx><c:overlay val="0"/></c:title>'
            . '<c:plotArea><c:layout/>'
            . '<c:barChart>'
            . '<c:barDir val="col"/>'
            . '<c:grouping val="clustered"/>'
            . '<c:varyColors val="1"/>'
            . '<c:ser>'
            . '<c:idx val="0"/><c:order val="0"/>'
            . '<c:tx><c:v>Jumlah Kasus</c:v></c:tx>'
            . $dPtsXml
            . '<c:dLbls><c:showLegendKey val="0"/><c:showVal val="1"/><c:showCatName val="0"/><c:showSerName val="0"/><c:showPercent val="0"/></c:dLbls>'
            . '<c:cat><c:strRef><c:f>' . $esc($catFormula) . '</c:f><c:strCache><c:ptCount val="' . $ptCount . '"/>' . $strPtsXml . '</c:strCache></c:strRef></c:cat>'
            . '<c:val><c:numRef><c:f>' . $esc($valFormula) . '</c:f><c:numCache><c:formatCode>0</c:formatCode><c:ptCount val="' . $ptCount . '"/>' . $numPtsXml . '</c:numCache></c:numRef></c:val>'
            . '</c:ser>'
            . '<c:gapWidth val="80"/>'
            . '<c:axId val="333333"/><c:axId val="444444"/>'
            . '</c:barChart>'
            . '<c:catAx><c:axId val="333333"/><c:scaling><c:orientation val="minMax"/></c:scaling><c:delete val="0"/><c:axPos val="b"/><c:majorTickMark val="out"/><c:minorTickMark val="none"/><c:tickLblPos val="nextTo"/><c:crossAx val="444444"/><c:crosses val="autoZero"/><c:auto val="1"/><c:lblAlgn val="ctr"/><c:lblOffset val="100"/></c:catAx>'
            . '<c:valAx><c:axId val="444444"/><c:scaling><c:orientation val="minMax"/><c:min val="0"/></c:scaling><c:delete val="0"/><c:axPos val="l"/><c:majorGridlines/><c:numFmt formatCode="0" sourceLinked="0"/><c:majorTickMark val="out"/><c:minorTickMark val="none"/><c:tickLblPos val="nextTo"/><c:crossAx val="333333"/><c:crosses val="autoZero"/><c:crossBetween val="between"/></c:valAx>'
            . '</c:plotArea>'
            . '<c:legend><c:legendPos val="b"/><c:overlay val="0"/></c:legend>'
            . '<c:plotVisOnly val="1"/>'
            . '</c:chart>'
            . '</c:chartSpace>';

        $chart2Xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<c:chartSpace xmlns:c="http://schemas.openxmlformats.org/drawingml/2006/chart" xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<c:lang val="id-ID"/>'
            . '<c:chart>'
            . '<c:title><c:tx><c:rich><a:bodyPr/><a:lstStyle/><a:p><a:pPr><a:defRPr b="1" sz="1200"/></a:pPr><a:r><a:rPr lang="id-ID" b="1" sz="1200"><a:solidFill><a:srgbClr val="092540"/></a:solidFill></a:rPr><a:t>' . $pieTitle . '</a:t></a:r></a:p></c:rich></c:tx><c:overlay val="0"/></c:title>'
            . '<c:plotArea><c:layout/>'
            . '<c:pieChart>'
            . '<c:varyColors val="1"/>'
            . '<c:ser>'
            . '<c:idx val="0"/><c:order val="0"/>'
            . '<c:tx><c:v>Proporsi Pelanggaran</c:v></c:tx>'
            . $dPtsXml
            . '<c:dLbls><c:showLegendKey val="0"/><c:showVal val="1"/><c:showCatName val="1"/><c:showSerName val="0"/><c:showPercent val="1"/><c:separator> - </c:separator></c:dLbls>'
            . '<c:cat><c:strRef><c:f>' . $esc($catFormula) . '</c:f><c:strCache><c:ptCount val="' . $ptCount . '"/>' . $strPtsXml . '</c:strCache></c:strRef></c:cat>'
            . '<c:val><c:numRef><c:f>' . $esc($valFormula) . '</c:f><c:numCache><c:formatCode>0</c:formatCode><c:ptCount val="' . $ptCount . '"/>' . $numPtsXml . '</c:numCache></c:numRef></c:val>'
            . '</c:ser>'
            . '</c:pieChart>'
            . '</c:plotArea>'
            . '<c:legend><c:legendPos val="b"/><c:overlay val="0"/></c:legend>'
            . '<c:plotVisOnly val="1"/>'
            . '</c:chart>'
            . '</c:chartSpace>';

        $drawing1Xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<xdr:wsDr xmlns:xdr="http://schemas.openxmlformats.org/drawingml/2006/spreadsheetDrawing" xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships" xmlns:c="http://schemas.openxmlformats.org/drawingml/2006/chart">'
            . '<xdr:twoCellAnchor>'
            . '<xdr:from><xdr:col>4</xdr:col><xdr:colOff>0</xdr:colOff><xdr:row>3</xdr:row><xdr:rowOff>0</xdr:rowOff></xdr:from>'
            . '<xdr:to><xdr:col>11</xdr:col><xdr:colOff>0</xdr:colOff><xdr:row>19</xdr:row><xdr:rowOff>0</xdr:rowOff></xdr:to>'
            . '<xdr:graphicFrame macro=""><xdr:nvGraphicFramePr><xdr:cNvPr id="2" name="Grafik Batang Pelanggaran"/><xdr:cNvGraphicFramePr/></xdr:nvGraphicFramePr>'
            . '<xdr:xfrm><a:off x="0" y="0"/><a:ext cx="0" cy="0"/></xdr:xfrm>'
            . '<a:graphic><a:graphicData uri="http://schemas.openxmlformats.org/drawingml/2006/chart"><c:chart r:id="rId1"/></a:graphicData></a:graphic>'
            . '</xdr:graphicFrame><xdr:clientData/>'
            . '</xdr:twoCellAnchor>'
            . '<xdr:twoCellAnchor>'
            . '<xdr:from><xdr:col>12</xdr:col><xdr:colOff>0</xdr:colOff><xdr:row>3</xdr:row><xdr:rowOff>0</xdr:rowOff></xdr:from>'
            . '<xdr:to><xdr:col>18</xdr:col><xdr:colOff>0</xdr:colOff><xdr:row>19</xdr:row><xdr:rowOff>0</xdr:rowOff></xdr:to>'
            . '<xdr:graphicFrame macro=""><xdr:nvGraphicFramePr><xdr:cNvPr id="3" name="Grafik Pie Pelanggaran"/><xdr:cNvGraphicFramePr/></xdr:nvGraphicFramePr>'
            . '<xdr:xfrm><a:off x="0" y="0"/><a:ext cx="0" cy="0"/></xdr:xfrm>'
            . '<a:graphic><a:graphicData uri="http://schemas.openxmlformats.org/drawingml/2006/chart"><c:chart r:id="rId2"/></a:graphicData></a:graphic>'
            . '</xdr:graphicFrame><xdr:clientData/>'
            . '</xdr:twoCellAnchor>'
            . '</xdr:wsDr>';

        $drawingRelsXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/chart" Target="../charts/chart1.xml"/>'
            . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/chart" Target="../charts/chart2.xml"/>'
            . '</Relationships>';

        $sheetRelsXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/drawing" Target="../drawings/drawing1.xml"/>'
            . '</Relationships>';

        return [
            "xl/worksheets/_rels/sheet{$sheetNumber}.xml.rels" => $sheetRelsXml,
            'xl/drawings/drawing1.xml' => $drawing1Xml,
            'xl/drawings/_rels/drawing1.xml.rels' => $drawingRelsXml,
            'xl/charts/chart1.xml' => $chart1Xml,
            'xl/charts/chart2.xml' => $chart2Xml,
        ];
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
        $extraFiles = [];
        $hasChartOverrides = false;
        foreach ($sheets as $idx => $sheet) {
            $sheetNumber = $idx + 1;
            $rId = 'rId' . $sheetNumber;
            $partPath = "/xl/worksheets/sheet{$sheetNumber}.xml";
            $contentTypes .= '<Override PartName="' . $partPath . '" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';

            $safeName = substr(str_replace([':', '\\', '/', '?', '*', '[', ']'], '', (string) $sheet['name']), 0, 31);
            $workbookSheetsXml .= '<sheet name="' . $esc($safeName) . '" sheetId="' . $sheetNumber . '" r:id="' . $rId . '"/>';
            $workbookRelsXml .= '<Relationship Id="' . $rId . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet' . $sheetNumber . '.xml"/>';

            $hasDrawing = !empty($sheet['has_drawing']) && !empty($sheet['drawing_files']);
            $sheetFiles["xl/worksheets/sheet{$sheetNumber}.xml"] = $this->buildWorksheetXml(
                $sheet['rows'],
                $sheet['merges'] ?? [],
                $sheet['cols'] ?? [],
                $hasDrawing
            );

            if ($hasDrawing) {
                $hasChartOverrides = true;
                foreach ($sheet['drawing_files'] as $extraPath => $extraXml) {
                    $extraFiles[$extraPath] = $extraXml;
                }
            }
        }

        if ($hasChartOverrides) {
            $contentTypes .= '<Override PartName="/xl/drawings/drawing1.xml" ContentType="application/vnd.openxmlformats-officedocument.drawing+xml"/>'
                . '<Override PartName="/xl/charts/chart1.xml" ContentType="application/vnd.openxmlformats-officedocument.drawingml.chart+xml"/>'
                . '<Override PartName="/xl/charts/chart2.xml" ContentType="application/vnd.openxmlformats-officedocument.drawingml.chart+xml"/>';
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
        foreach ($extraFiles as $path => $xmlContent) {
            $zip->addFromString($path, $xmlContent);
        }

        $zip->close();
        $binary = (string) file_get_contents($tmpFile);
        @unlink($tmpFile);

        return $binary;
    }

    private function buildWorksheetXml(array $rows, array $merges, array $colWidths, bool $hasDrawing = false): string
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

        $wsOpen = $hasDrawing
            ? '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            : '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">';

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . $wsOpen
            . $colsXml
            . '<sheetData>' . $rowsXml . '</sheetData>'
            . $mergeXml
            . ($hasDrawing ? '<drawing r:id="rId1"/>' : '')
            . '</worksheet>';
    }
}
