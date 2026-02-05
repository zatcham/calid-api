<?php

declare(strict_types=1);

namespace App\Shared\Export;

enum ExportFormat: string
{
    case CSV = 'csv';
    case JSON = 'json';
    case EXCEL = 'xlsx';

    public function getContentType(): string
    {
        return match ($this) {
            self::CSV => 'text/csv; charset=UTF-8',
            self::JSON => 'application/json',
            self::EXCEL => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        };
    }

    public function getExtension(): string
    {
        return $this->value;
    }
}
