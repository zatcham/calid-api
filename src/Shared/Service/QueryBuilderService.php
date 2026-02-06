<?php

declare(strict_types=1);

namespace App\Shared\Service;

use App\Shared\Attribute\Filterable;
use App\Shared\Attribute\Sortable;
use App\Shared\DTO\PaginatedResult;
use App\Shared\DTO\QueryParameters;
use Doctrine\ORM\QueryBuilder as DoctrineQueryBuilder;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;

class QueryBuilderService
{
    private const CACHE_TTL = 3600;

    public function __construct(
        private readonly ?CacheInterface $cache = null,
    ) {}

    public function parseRequest(Request $request): QueryParameters
    {
        $params = new QueryParameters();

        // Parse filters: filter[field]=value or filter[field][operator]=value
        $filters = $request->query->all('filter');
        if (\is_array($filters)) {
            foreach ($filters as $field => $value) {
                if (\is_array($value)) {
                    // filter[field][operator]=value
                    foreach ($value as $operator => $operatorValue) {
                        $params->filters[$field] = [
                            'operator' => $this->normalizeOperator($operator),
                            'value' => $operatorValue,
                        ];
                    }
                } else {
                    // filter[field]=value (defaults to eq)
                    $params->filters[$field] = [
                        'operator' => 'eq',
                        'value' => $value,
                    ];
                }
            }
        }

        // Parse sort: sort=field or sort=-field (descending) or sort=field1,-field2
        $sort = $request->query->get('sort');
        if (\is_string($sort) && '' !== $sort) {
            $sortFields = explode(',', $sort);
            foreach ($sortFields as $sortField) {
                $sortField = trim($sortField);
                if ('' === $sortField) {
                    continue;
                }

                if (str_starts_with($sortField, '-')) {
                    $params->sort[substr($sortField, 1)] = 'DESC';
                } else {
                    $params->sort[$sortField] = 'ASC';
                }
            }
        }

        // Parse pagination
        $page = $request->query->getInt('page', 1);
        $params->page = max(1, $page);

        $perPage = $request->query->getInt('per_page', $params->perPage);
        $params->perPage = max(1, min($perPage, $params->maxPerPage));

        return $params;
    }

    public function apply(
        DoctrineQueryBuilder $qb,
        QueryParameters $params,
        string $entityClass,
    ): DoctrineQueryBuilder {
        $metadata = $this->getEntityMetadata($entityClass);
        $rootAlias = $qb->getRootAliases()[0] ?? 'e';
        $joinedRelations = [];

        // Apply filters
        foreach ($params->filters as $field => $filter) {
            $fieldInfo = $this->resolveField($field, $metadata, 'filterable');
            if (null === $fieldInfo) {
                continue;
            }

            $allowedOperators = $fieldInfo['operators'] ?? ['eq'];
            if (!\in_array($filter['operator'], $allowedOperators, true)) {
                continue;
            }

            $fieldPath = $this->buildFieldPath(
                $field,
                $fieldInfo['property'],
                $rootAlias,
                $qb,
                $joinedRelations,
            );

            $this->applyFilter($qb, $fieldPath, $filter, $fieldInfo);
        }

        // Apply sorting
        $sortApplied = false;
        foreach ($params->sort as $field => $direction) {
            $fieldInfo = $this->resolveField($field, $metadata, 'sortable');
            if (null === $fieldInfo) {
                continue;
            }

            $fieldPath = $this->buildFieldPath(
                $field,
                $fieldInfo['property'],
                $rootAlias,
                $qb,
                $joinedRelations,
            );

            $qb->addOrderBy($fieldPath, $direction);
            $sortApplied = true;
        }

        // Apply default sort if no sort specified
        if (!$sortApplied) {
            foreach ($metadata['sortable'] as $property => $info) {
                if ($info['default'] ?? false) {
                    $qb->addOrderBy(
                        $rootAlias . '.' . $property,
                        $info['defaultDirection'] ?? 'ASC',
                    );
                    break;
                }
            }
        }

        return $qb;
    }

    public function paginate(DoctrineQueryBuilder $qb, QueryParameters $params): PaginatedResult
    {
        // Clone for count query
        $countQb = clone $qb;
        $countQb->select('COUNT(DISTINCT ' . $countQb->getRootAliases()[0] . ')');
        $countQb->resetDQLPart('orderBy');

        $total = (int) $countQb->getQuery()->getSingleScalarResult();
        $totalPages = (int) ceil($total / $params->perPage);

        // Apply pagination
        $offset = ($params->page - 1) * $params->perPage;
        $qb->setFirstResult($offset)->setMaxResults($params->perPage);

        $data = $qb->getQuery()->getResult();

        return new PaginatedResult(
            data: $data,
            total: $total,
            page: $params->page,
            perPage: $params->perPage,
            totalPages: $totalPages,
        );
    }

    /**
     * @return array{filterable: array<string, array>, sortable: array<string, array>}
     */
    public function getEntityMetadata(string $entityClass): array
    {
        $cacheKey = 'query_builder_metadata_' . md5($entityClass);

        if (null !== $this->cache) {
            return $this->cache->get($cacheKey, function (ItemInterface $item) use ($entityClass) {
                $item->expiresAfter(self::CACHE_TTL);

                return $this->extractMetadata($entityClass);
            });
        }

        return $this->extractMetadata($entityClass);
    }

    /**
     * @return array{filterable: array<string, array>, sortable: array<string, array>}
     */
    private function extractMetadata(string $entityClass): array
    {
        $metadata = [
            'filterable' => [],
            'sortable' => [],
        ];

        try {
            $reflection = new \ReflectionClass($entityClass);
        } catch (\ReflectionException) {
            return $metadata;
        }

        foreach ($reflection->getProperties() as $property) {
            // Check for Filterable attribute
            $filterableAttrs = $property->getAttributes(Filterable::class);
            if (!empty($filterableAttrs)) {
                $attr = $filterableAttrs[0]->newInstance();
                $key = $attr->alias ?? $property->getName();
                $metadata['filterable'][$key] = [
                    'property' => $property->getName(),
                    'operators' => $attr->operators,
                    'exact' => $attr->exact,
                    'type' => $this->getPropertyType($property),
                ];
            }

            // Check for Sortable attribute
            $sortableAttrs = $property->getAttributes(Sortable::class);
            if (!empty($sortableAttrs)) {
                $attr = $sortableAttrs[0]->newInstance();
                $key = $attr->alias ?? $property->getName();
                $metadata['sortable'][$key] = [
                    'property' => $property->getName(),
                    'default' => $attr->default,
                    'defaultDirection' => $attr->defaultDirection,
                ];
            }
        }

        return $metadata;
    }

    private function getPropertyType(\ReflectionProperty $property): string
    {
        $type = $property->getType();
        if ($type instanceof \ReflectionNamedType) {
            return $type->getName();
        }

        return 'string';
    }

    private function normalizeOperator(string $operator): string
    {
        return strtolower(trim($operator));
    }

    private function resolveField(string $field, array $metadata, string $type): ?array
    {
        // Handle relation fields (e.g., user.email)
        if (str_contains($field, '.')) {
            $parts = explode('.', $field);
            $baseField = $parts[0];

            // For relation fields, check if base relation is filterable/sortable
            if (isset($metadata[$type][$baseField])) {
                return $metadata[$type][$baseField];
            }

            // Allow relation field access if the relation itself is marked
            return $metadata[$type][$field] ?? null;
        }

        return $metadata[$type][$field] ?? null;
    }

    private function buildFieldPath(
        string $field,
        string $property,
        string $rootAlias,
        DoctrineQueryBuilder $qb,
        array &$joinedRelations,
    ): string {
        if (!str_contains($field, '.')) {
            return $rootAlias . '.' . $property;
        }

        $parts = explode('.', $field);
        $currentAlias = $rootAlias;

        for ($i = 0; $i < \count($parts) - 1; ++$i) {
            $relation = $parts[$i];
            $joinAlias = $currentAlias . '_' . $relation;

            if (!isset($joinedRelations[$joinAlias])) {
                $qb->leftJoin($currentAlias . '.' . $relation, $joinAlias);
                $joinedRelations[$joinAlias] = true;
            }

            $currentAlias = $joinAlias;
        }

        return $currentAlias . '.' . end($parts);
    }

    private function applyFilter(
        DoctrineQueryBuilder $qb,
        string $fieldPath,
        array $filter,
        array $fieldInfo,
    ): void {
        $paramName = 'param_' . str_replace('.', '_', $fieldPath) . '_' . uniqid("", true);
        $operator = $filter['operator'];
        $value = $this->castValue($filter['value'], $fieldInfo['type'] ?? 'string');

        match ($operator) {
            'eq' => $qb->andWhere($qb->expr()->eq($fieldPath, ':' . $paramName))
                ->setParameter($paramName, $value),

            'neq' => $qb->andWhere($qb->expr()->neq($fieldPath, ':' . $paramName))
                ->setParameter($paramName, $value),

            'gt' => $qb->andWhere($qb->expr()->gt($fieldPath, ':' . $paramName))
                ->setParameter($paramName, $value),

            'gte' => $qb->andWhere($qb->expr()->gte($fieldPath, ':' . $paramName))
                ->setParameter($paramName, $value),

            'lt' => $qb->andWhere($qb->expr()->lt($fieldPath, ':' . $paramName))
                ->setParameter($paramName, $value),

            'lte' => $qb->andWhere($qb->expr()->lte($fieldPath, ':' . $paramName))
                ->setParameter($paramName, $value),

            'like' => $this->applyLikeFilter($qb, $fieldPath, $paramName, $value, $fieldInfo),

            'in' => $this->applyInFilter($qb, $fieldPath, $paramName, $value),

            'null' => $this->applyNullFilter($qb, $fieldPath, $value),

            default => null,
        };
    }

    private function applyLikeFilter(
        DoctrineQueryBuilder $qb,
        string $fieldPath,
        string $paramName,
        mixed $value,
        array $fieldInfo,
    ): void {
        $exact = $fieldInfo['exact'] ?? false;
        $likeValue = $exact ? (string) $value : '%' . $value . '%';

        $qb->andWhere($qb->expr()->like($fieldPath, ':' . $paramName))
            ->setParameter($paramName, $likeValue);
    }

    private function applyInFilter(
        DoctrineQueryBuilder $qb,
        string $fieldPath,
        string $paramName,
        mixed $value,
    ): void {
        $values = \is_array($value) ? $value : explode(',', (string) $value);
        $values = array_map('trim', $values);

        $qb->andWhere($qb->expr()->in($fieldPath, ':' . $paramName))
            ->setParameter($paramName, $values);
    }

    private function applyNullFilter(
        DoctrineQueryBuilder $qb,
        string $fieldPath,
        mixed $value,
    ): void {
        $isNull = \in_array($value, [true, 1, '1', 'true', 'yes'], true);

        if ($isNull) {
            $qb->andWhere($qb->expr()->isNull($fieldPath));
        } else {
            $qb->andWhere($qb->expr()->isNotNull($fieldPath));
        }
    }

    private function castValue(mixed $value, string $type): mixed
    {
        if (null === $value || '' === $value) {
            return $value;
        }

        return match ($type) {
            'int', 'integer' => (int) $value,
            'float', 'double' => (float) $value,
            'bool', 'boolean' => \in_array($value, [true, 1, '1', 'true', 'yes'], true),
            'DateTime', 'DateTimeInterface', 'DateTimeImmutable', \DateTime::class, \DateTimeImmutable::class, \DateTimeInterface::class => $this->parseDateTime($value),
            default => $value,
        };
    }

    private function parseDateTime(mixed $value): ?\DateTimeInterface
    {
        if ($value instanceof \DateTimeInterface) {
            return $value;
        }

        if (\is_string($value)) {
            try {
                return new \DateTimeImmutable($value);
            } catch (\Exception) {
                return null;
            }
        }

        return null;
    }
}
