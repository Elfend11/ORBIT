<?php

namespace App\Services;

use DateTimeInterface;
use Dompdf\Dompdf;
use Dompdf\Options;
use InvalidArgumentException;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpWord\IOFactory;
use PhpOffice\PhpWord\PhpWord;
use RuntimeException;

class ReportExportService
{
    public function export(array $payload, string $format): string
    {
        return match ($format) {
            'pdf' => $this->pdf($payload),
            'xlsx' => $this->xlsx($payload),
            'docx' => $this->docx($payload),
            default => throw new InvalidArgumentException('Format laporan tidak didukung.'),
        };
    }

    private function pdf(array $payload): string
    {
        $options = new Options();
        $options->set('isRemoteEnabled', false);
        $options->set('isHtml5ParserEnabled', true);

        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($this->html($payload), 'UTF-8');
        $dompdf->setPaper('A4', 'portrait');
        $dompdf->render();

        $output = $dompdf->output();
        if ($output === '') {
            throw new RuntimeException('Gagal membuat berkas PDF laporan.');
        }

        return $output;
    }

    private function xlsx(array $payload): string
    {
        $spreadsheet = new Spreadsheet();
        $meta = $payload['meta'] ?? [];
        $summarySheet = $spreadsheet->getActiveSheet();
        $summarySheet->setTitle('Ringkasan');

        $summaryRows = [
            ['Laporan', (string) ($meta['title'] ?? '')],
            ['Tipe Laporan', (string) ($meta['report_type'] ?? '')],
            ['Dibuat Pada', (string) ($meta['generated_at'] ?? '')],
            ['Dibuat Oleh', (string) ($meta['generated_by']['name'] ?? '')],
            ['Sumber', implode(', ', $meta['sources'] ?? [])],
            ['Filter', $this->stringify($meta['filters'] ?? [])],
        ];

        foreach ($summaryRows as $rowIndex => $row) {
            $this->writeCell($summarySheet, 'A' . ($rowIndex + 1), $row[0]);
            $this->writeCell($summarySheet, 'B' . ($rowIndex + 1), $row[1]);
        }

        $rowIndex = count($summaryRows) + 2;
        $this->writeCell($summarySheet, 'A' . $rowIndex, 'Ringkasan Sumber');
        $this->writeCell($summarySheet, 'B' . $rowIndex, 'Nilai');
        foreach (($payload['summary'] ?? []) as $source => $summary) {
            $rowIndex++;
            $this->writeCell($summarySheet, 'A' . $rowIndex, (string) $source);
            $this->writeCell($summarySheet, 'B' . $rowIndex, $this->stringify($summary));
        }

        foreach (($payload['data'] ?? []) as $source => $data) {
            $sheet = $spreadsheet->createSheet();
            $sheet->setTitle($this->sheetTitle((string) $source));

            if ($this->isListOfArrays($data)) {
                $headers = $this->collectHeaders($data);
                if ($headers === []) {
                    $this->writeCell($sheet, 'A1', 'Tidak ada data');
                    continue;
                }

                foreach ($headers as $colIndex => $header) {
                    $this->writeCell($sheet, [$colIndex + 1, 1], (string) $header);
                }

                foreach ($data as $rowOffset => $row) {
                    foreach ($headers as $colIndex => $header) {
                        $value = $row[$header] ?? null;
                        $this->writeCell(
                            $sheet,
                            [$colIndex + 1, $rowOffset + 2],
                            $value
                        );
                    }
                }
            } elseif (is_array($data) && $data !== []) {
                $this->writeCell($sheet, 'A1', 'Field');
                $this->writeCell($sheet, 'B1', 'Nilai');
                $rowOffset = 2;
                foreach ($data as $key => $value) {
                    $this->writeCell($sheet, 'A' . $rowOffset, (string) $key);
                    $this->writeCell($sheet, 'B' . $rowOffset, $value);
                    $rowOffset++;
                }
            } else {
                $this->writeCell($sheet, 'A1', 'Tidak ada data');
            }
        }

        $tmpFile = tempnam(sys_get_temp_dir(), 'orbit_xlsx_');
        if ($tmpFile === false) {
            throw new RuntimeException('Gagal menyiapkan berkas sementara XLSX.');
        }

        try {
            (new Xlsx($spreadsheet))->save($tmpFile);
            $contents = file_get_contents($tmpFile);
        } finally {
            @unlink($tmpFile);
        }

        if (! is_string($contents) || $contents === '') {
            throw new RuntimeException('Gagal membuat berkas XLSX laporan.');
        }

        return $contents;
    }

    private function docx(array $payload): string
    {
        $meta = $payload['meta'] ?? [];
        $phpWord = new PhpWord();
        $section = $phpWord->addSection();

        $section->addTitle((string) ($meta['title'] ?? 'Laporan ORBIT'), 1);
        $section->addText('Tipe Laporan: ' . ($meta['report_type'] ?? '-'));
        $section->addText('Dibuat Pada: ' . ($meta['generated_at'] ?? '-'));
        $section->addText('Dibuat Oleh: ' . ($meta['generated_by']['name'] ?? '-'));
        $section->addText('Sumber: ' . implode(', ', $meta['sources'] ?? []));
        $section->addText('Filter: ' . $this->stringify($meta['filters'] ?? []));

        $section->addTitle('Ringkasan', 2);
        $summaryTable = $section->addTable();
        foreach (($payload['summary'] ?? []) as $source => $summary) {
            $summaryTable->addRow();
            $summaryTable->addCell(4000)->addText((string) $source);
            $summaryTable->addCell(7000)->addText($this->stringify($summary));
        }

        foreach (($payload['data'] ?? []) as $source => $data) {
            $section->addTitle(ucfirst((string) $source), 2);
            if ($this->isListOfArrays($data)) {
                $headers = $this->collectHeaders($data);
                if ($headers === []) {
                    $section->addText('Tidak ada data.');
                    continue;
                }

                $table = $section->addTable();
                $table->addRow();
                foreach ($headers as $header) {
                    $table->addCell(2000)->addText((string) $header, ['bold' => true]);
                }
                foreach ($data as $row) {
                    $table->addRow();
                    foreach ($headers as $header) {
                        $value = $row[$header] ?? null;
                        $table->addCell(2000)->addText(
                            is_scalar($value) || $value === null ? (string) ($value ?? '') : $this->stringify($value)
                        );
                    }
                }
            } else {
                $section->addText($this->stringify($data));
            }
        }

        $tmpFile = tempnam(sys_get_temp_dir(), 'orbit_docx_');
        if ($tmpFile === false) {
            throw new RuntimeException('Gagal menyiapkan berkas sementara DOCX.');
        }

        try {
            IOFactory::createWriter($phpWord, 'Word2007')->save($tmpFile);
            $contents = file_get_contents($tmpFile);
        } finally {
            @unlink($tmpFile);
        }

        if (! is_string($contents) || $contents === '') {
            throw new RuntimeException('Gagal membuat berkas DOCX laporan.');
        }

        return $contents;
    }

    private function html(array $payload): string
    {
        $meta = $payload['meta'] ?? [];
        $e = fn ($value) => htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        $html = '<!DOCTYPE html><html lang="id"><head><meta charset="UTF-8"><title>'
            . $e($meta['title'] ?? 'Laporan ORBIT')
            . '</title><style>body{font-family:DejaVu Sans,Arial,sans-serif;font-size:11px;color:#1f2937;}'
            . 'h1{font-size:20px;}h2{font-size:14px;margin-top:16px;}table{border-collapse:collapse;width:100%;}'
            . 'th,td{border:1px solid #cbd5e1;padding:5px;text-align:left;vertical-align:top;}pre{white-space:pre-wrap;word-break:break-word;font-size:10px;}</style></head><body>';

        $html .= '<h1>' . $e($meta['title'] ?? 'Laporan ORBIT') . '</h1>';
        $html .= '<p><strong>Tipe Laporan:</strong> ' . $e($meta['report_type'] ?? '-') . '<br>';
        $html .= '<strong>Dibuat Pada:</strong> ' . $e($meta['generated_at'] ?? '-') . '<br>';
        $html .= '<strong>Dibuat Oleh:</strong> ' . $e($meta['generated_by']['name'] ?? '-') . '<br>';
        $html .= '<strong>Sumber:</strong> ' . $e(implode(', ', $meta['sources'] ?? [])) . '<br>';
        $html .= '<strong>Filter:</strong> ' . $e($this->stringify($meta['filters'] ?? [])) . '</p>';

        $html .= '<h2>Ringkasan</h2><table><thead><tr><th>Sumber</th><th>Ringkasan</th></tr></thead><tbody>';
        foreach (($payload['summary'] ?? []) as $source => $summary) {
            $html .= '<tr><td>' . $e($source) . '</td><td>' . $e($this->stringify($summary)) . '</td></tr>';
        }
        $html .= '</tbody></table>';

        foreach (($payload['data'] ?? []) as $source => $data) {
            $html .= '<h2>' . $e(ucfirst((string) $source)) . '</h2>';
            if ($this->isListOfArrays($data) && $this->collectHeaders($data) !== []) {
                $headers = $this->collectHeaders($data);
                $html .= '<table><thead><tr>';
                foreach ($headers as $header) {
                    $html .= '<th>' . $e($header) . '</th>';
                }
                $html .= '</tr></thead><tbody>';
                foreach ($data as $row) {
                    $html .= '<tr>';
                    foreach ($headers as $header) {
                        $value = $row[$header] ?? null;
                        $html .= '<td>' . $e(is_scalar($value) || $value === null ? ($value ?? '') : $this->stringify($value)) . '</td>';
                    }
                    $html .= '</tr>';
                }
                $html .= '</tbody></table>';
            } else {
                $html .= '<pre>' . $e($this->stringify($data)) . '</pre>';
            }
        }

        return $html . '</body></html>';
    }

    private function writeCell(Worksheet $sheet, string|array $coordinate, mixed $value): void
    {
        if (is_int($value) || is_float($value)) {
            if (is_int($value) && abs($value) > 999_999_999_999_999) {
                $sheet->setCellValueExplicit($coordinate, (string) $value, DataType::TYPE_STRING);
            } else {
                $sheet->setCellValueExplicit($coordinate, $value, DataType::TYPE_NUMERIC);
            }

            return;
        }

        if (is_bool($value)) {
            $sheet->setCellValueExplicit($coordinate, $value, DataType::TYPE_BOOL);

            return;
        }

        if ($value instanceof DateTimeInterface) {
            $sheet->setCellValueExplicit($coordinate, $value->format('Y-m-d H:i:s'), DataType::TYPE_STRING);

            return;
        }

        // User-controlled and reported text is always written as an explicit string cell so
        // spreadsheet software never evaluates values such as "=...", "+...", "-..." or "@...".
        $sheet->setCellValueExplicit($coordinate, $this->stringify($value), DataType::TYPE_STRING);
    }

    private function stringify(mixed $value): string
    {
        if (is_string($value)) {
            return $value;
        }
        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }
        if ($value === null) {
            return '';
        }
        if (is_scalar($value)) {
            return (string) $value;
        }

        $encoded = json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($encoded === false) {
            throw new RuntimeException('Data laporan gagal diserialisasi ke JSON.');
        }

        return $encoded;
    }

    private function isListOfArrays(mixed $data): bool
    {
        if (! is_array($data) || $data === [] || ! array_is_list($data)) {
            return false;
        }

        foreach ($data as $item) {
            if (! is_array($item)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param array<int, array<string, mixed>> $rows
     * @return array<int, string>
     */
    private function collectHeaders(array $rows): array
    {
        $headers = [];
        foreach ($rows as $row) {
            foreach (array_keys($row) as $key) {
                $headers[(string) $key] = true;
            }
        }

        return array_keys($headers);
    }

    private function sheetTitle(string $source): string
    {
        $title = preg_replace('/[\\\\\\/\\?\\*\\[\\]:]/', '', ucfirst($source)) ?? 'Data';

        return substr($title !== '' ? $title : 'Data', 0, 31);
    }
}
