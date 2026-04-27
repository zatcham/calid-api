<?php

declare(strict_types=1);

namespace App\Sensor\Service;

use App\Shared\Service\S3StorageService;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * Handles data export to files and uploading to S3.
 */
class ExportService
{
    public function __construct(private readonly S3StorageService $s3Service) {}

    /**
     * Creates an export file from the given data and uploads it to S3.
     * Returns the public URL of the uploaded file.
     */
    public function export(array $data, string $format): string
    {
        $tempFilePath = match ($format) {
            'csv' => $this->generateCsvFile($data),
            'xlsx' => $this->generateXlsxFile($data),
            default => throw new \InvalidArgumentException("Unsupported format: $format"),
        };

        try {
            $filename = sprintf('sensor-data_%s.%s', date('Ymd_His'), $format);
            $publicUrl = $this->s3Service->uploadFile($tempFilePath, $filename);

            if (!$publicUrl) {
                throw new \RuntimeException('Failed to upload file to S3');
            }

            return $publicUrl;
        } finally {
            // Ensure the temporary file is always deleted
            if (file_exists($tempFilePath)) {
                unlink($tempFilePath);
            }
        }
    }

    private function generateCsvFile(array $data): string
    {
        $tempFilePath = tempnam(sys_get_temp_dir(), 'export_csv');
        $output = fopen($tempFilePath, 'w');

        $titles = ['Time', 'Data Type', 'Unit', 'Sensor ID', 'Value'];
        fputcsv($output, $titles);

        foreach ($data as $row) {
            $formattedTime = date('Y-m-d H:i:s', strtotime($row['time']));
            fputcsv($output, [
                $formattedTime,
                $row['data_type'],
                $row['unit'],
                $row['sensor_id'],
                $row['value']
            ]);
        }

        fclose($output);
        return $tempFilePath;
    }

    private function generateXlsxFile(array $data): string
    {
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();

        $titles = ['Time', 'Data Type', 'Unit', 'Sensor ID', 'Value'];
        $sheet->fromArray($titles, null, 'A1');

        $rowIndex = 2;
        foreach ($data as $row) {
            $formattedTime = date('Y-m-d H:i:s', strtotime($row['time']));
            $sheet->fromArray([
                $formattedTime,
                $row['data_type'],
                $row['unit'],
                $row['sensor_id'],
                $row['value']
            ], null, 'A' . $rowIndex);
            $rowIndex++;
        }

        $tempFilePath = tempnam(sys_get_temp_dir(), 'export_xlsx');
        $writer = new Xlsx($spreadsheet);
        $writer->save($tempFilePath);

        return $tempFilePath;
    }
}