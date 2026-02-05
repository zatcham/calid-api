<?php

declare(strict_types=1);

namespace App\Shared\Export;

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class ExcelExportWriter implements ExportWriter
{
    private ?Spreadsheet $spreadsheet = null;

    private int $currentRow = 1;

    private bool $phpSpreadsheetAvailable;

    /** @var resource|null */
    private $fallbackHandle = null;

    private ?CsvExportWriter $fallbackWriter = null;

    public function __construct()
    {
        $this->phpSpreadsheetAvailable = class_exists(Spreadsheet::class);

        if ($this->phpSpreadsheetAvailable) {
            $this->spreadsheet = new Spreadsheet();
        }
    }

    public function start(array $headers): void
    {
        if (!$this->phpSpreadsheetAvailable) {
            $this->fallbackWriter = new CsvExportWriter();
            $this->fallbackWriter->start($headers);

            return;
        }

        if (empty($headers)) {
            return;
        }

        $sheet = $this->spreadsheet->getActiveSheet();
        $column = 'A';

        foreach ($headers as $header) {
            $sheet->setCellValue($column . $this->currentRow, $header);
            $sheet->getColumnDimension($column)->setAutoSize(true);
            ++$column;
        }

        // Style header row
        $lastColumn = chr(ord('A') + count($headers) - 1);
        $headerRange = 'A1:' . $lastColumn . '1';
        $sheet->getStyle($headerRange)->getFont()->setBold(true);

        ++$this->currentRow;
    }

    public function writeRow(array $row): void
    {
        if (!$this->phpSpreadsheetAvailable) {
            $this->fallbackWriter?->writeRow($row);

            return;
        }

        $sheet = $this->spreadsheet->getActiveSheet();
        $column = 'A';

        foreach ($row as $value) {
            $sheet->setCellValue($column . $this->currentRow, $value);
            ++$column;
        }

        ++$this->currentRow;
    }

    public function finish(): void
    {
        if (!$this->phpSpreadsheetAvailable) {
            $this->fallbackWriter?->finish();
        }
    }

    public function getOutput(): mixed
    {
        if (!$this->phpSpreadsheetAvailable) {
            return $this->fallbackWriter?->getOutput();
        }

        $handle = fopen('php://temp', 'r+');
        if ($handle === false) {
            throw new \RuntimeException('Failed to open temp stream for Excel export');
        }

        $writer = new Xlsx($this->spreadsheet);
        $writer->save($handle);

        rewind($handle);
        $this->fallbackHandle = $handle;

        return $handle;
    }

    public function isUsingFallback(): bool
    {
        return !$this->phpSpreadsheetAvailable;
    }

    public function __destruct()
    {
        if (is_resource($this->fallbackHandle)) {
            fclose($this->fallbackHandle);
        }
    }
}
