<?php

namespace App\Support;

use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Cell\StringCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Options;
use OpenSpout\Writer\XLSX\Writer;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class ReportWorkbook
{
    /** @param array<string, iterable<array>> $sheets */
    public static function download(string $filename, array $sheets): StreamedResponse
    {
        return response()->streamDownload(static function () use ($sheets): void {
            $options = new Options;
            $options->setTempFolder(storage_path('framework'));
            $options->DEFAULT_COLUMN_WIDTH = 22;
            $writer = new Writer($options);
            $writer->openToFile('php://output');
            $header = (new Style)->setFontBold()->setFontColor('FFFFFF')->setBackgroundColor('991B1B');
            try {
                foreach ($sheets as $name => $rows) {
                    $sheet = $name === array_key_first($sheets)
                        ? $writer->getCurrentSheet() : $writer->addNewSheetAndMakeItCurrent();
                    $sheet->setName($name);
                    $first = true;
                    $widths = [];
                    foreach ($rows as $values) {
                        $cells = [];
                        foreach (array_values($values) as $index => $value) {
                            // User-provided text must never become an Excel formula.
                            $cells[] = is_string($value) ? new StringCell($value, null) : Cell::fromValue($value);
                            $widths[$index] = max($widths[$index] ?? 12, min(65, mb_strlen((string) $value) + 4));
                        }
                        $writer->addRow(new Row($cells, $first ? $header : null));
                        $first = false;
                    }
                    foreach ($widths as $index => $width) {
                        $sheet->setColumnWidth($width, $index + 1);
                    }
                }
            } finally {
                $writer->close();
            }
        }, $filename, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }
}
