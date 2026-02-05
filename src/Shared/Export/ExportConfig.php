<?php

declare(strict_types=1);

namespace App\Shared\Export;

class ExportConfig
{
    public function __construct(
        public readonly ExportFormat $format = ExportFormat::CSV,
        public readonly array $fields = [],
        public readonly array $headers = [],
        public readonly ?string $filename = null,
        public readonly bool $includeHeaders = true,
        public readonly string $csvDelimiter = ',',
        public readonly string $dateFormat = 'Y-m-d H:i:s',
    ) {}
}
