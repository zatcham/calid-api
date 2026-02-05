<?php

declare(strict_types=1);

namespace App\Shared\Export;

class JsonExportWriter implements ExportWriter
{
    /** @var resource */
    private $handle;

    private array $headers = [];

    private bool $firstRow = true;

    public function __construct()
    {
        $handle = fopen('php://temp', 'r+');
        if ($handle === false) {
            throw new \RuntimeException('Failed to open temp stream for JSON export');
        }
        $this->handle = $handle;
    }

    public function start(array $headers): void
    {
        $this->headers = $headers;
        fwrite($this->handle, '[');
    }

    public function writeRow(array $row): void
    {
        if (!$this->firstRow) {
            fwrite($this->handle, ',');
        }
        $this->firstRow = false;

        // If headers are provided, create associative array
        if (!empty($this->headers) && count($this->headers) === count($row)) {
            $row = array_combine($this->headers, $row);
        }

        $json = json_encode($row, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($json === false) {
            throw new \RuntimeException('Failed to encode row as JSON: ' . json_last_error_msg());
        }

        fwrite($this->handle, $json);
    }

    public function finish(): void
    {
        fwrite($this->handle, ']');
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
