<?php

declare(strict_types=1);

namespace App\Device\Service;

use App\Device\Entity\FirmwareRelease;

class FirmwareUrlResolver
{
    public function __construct(private readonly string $publicFirmwareBaseUrl = '/firmware') {}

    public function resolve(FirmwareRelease $release): string
    {
        // If filePath already absolute (http/https), return directly
        if (str_starts_with($release->getFilePath(), 'http')) {
            return $release->getFilePath();
        }

        return rtrim($this->publicFirmwareBaseUrl, '/') . '/' . ltrim(basename($release->getFilePath()), '/');
    }
}
