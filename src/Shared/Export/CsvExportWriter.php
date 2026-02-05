<?php

declare(strict_types=1);

namespace App\Shared\Export;

class CsvExportWriter implements ExportWriter
{
    /** @var resource */
    private $handle;

    public function __construct(
        private readonly string $delimiter = ',',
        private readonly string $enclosure = '"',
        private readonly string $escape = '\\',
    ) {
        $handle = fopen('php://temp', 'r+');
        if ($handle === false) {
            throw new \RuntimeException('Failed to open temp stream for CSV export');
        }
        $this->handle = $handle;
    }

    public function start(array $headers): void
    {
        // Add UTF-8 BOM for Excel compatibility
        fwrite($this->handle, "\xEF\xBB\xBF");

        if (!empty($headers)) {
            fputcsv($this->handle, $headers, $this->delimiter, $this->enclosure, $this->escape);
        }
    }

    public function writeRow(array $row): void
    {
        fputcsv($this->handle, $row, $this->delimiter, $this->enclosure, $this->escape);
    }

    public function finish(): void
    {
        // Nothing to finalize for CSV
    }

    public function getOutput(): mixed
    {
        rewind($this->handle);

        return $this->handle;
    }

    public function __destruct()
    {
        if (is_resource($this->handle)) {
            fclose($this->handle);
        }
    }
}
