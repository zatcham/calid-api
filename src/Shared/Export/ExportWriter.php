<?php

declare(strict_types=1);

namespace App\Shared\Export;

interface ExportWriter
{
    public function start(array $headers): void;

    public function writeRow(array $row): void;

    public function finish(): void;

    /**
     * @return string|resource
     */
    public function getOutput(): mixed;
}
