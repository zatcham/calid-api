<?php

declare(strict_types=1);

namespace App\Shared\DTO;

class QueryParameters
{
    /** @var array<string, array{operator: string, value: mixed}> */
    public array $filters = [];

    /** @var array<string, string> */
    public array $sort = [];

    public int $page = 1;

    public int $perPage = 20;

    public int $maxPerPage = 100;
}
