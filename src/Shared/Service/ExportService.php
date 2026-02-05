<?php

declare(strict_types=1);

namespace App\Shared\Service;

use App\Shared\Attribute\Exportable;
use App\Shared\Attribute\ExportField;
use App\Shared\Export\CsvExportWriter;
use App\Shared\Export\ExcelExportWriter;
use App\Shared\Export\ExportConfig;
use App\Shared\Export\ExportFormat;
use App\Shared\Export\ExportWriter;
use App\Shared\Export\JsonExportWriter;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\PropertyAccess\PropertyAccessorInterface;

class ExportService
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly PropertyAccessorInterface $propertyAccessor,
    ) {}

    /**
     * Export a Doctrine query result.
     */
    public function export(QueryBuilder $qb, ExportConfig $config): StreamedResponse
    {
        $entityClass = $qb->getRootEntities()[0] ?? null;
        $fields = $this->resolveFields($config->fields, $entityClass);
        $headers = $this->resolveHeaders($fields, $config->headers, $entityClass);

        $exportable = $this->getExportableAttribute($entityClass);
        $maxRows = $exportable?->maxRows ?? 100000;

        $qb->setMaxResults($maxRows);

        return $this->createStreamedResponse($config, $headers, function () use ($qb, $fields, $config) {
            $query = $qb->getQuery();
            foreach ($query->toIterable() as $entity) {
                yield $this->extractRow($entity, $fields, $config);
                $this->em->detach($entity);
            }
        });
    }

    /**
     * Export an array of entities.
     */
    public function exportEntities(array $entities, string $entityClass, ExportConfig $config): StreamedResponse
    {
        $fields = $this->resolveFields($config->fields, $entityClass);
        $headers = $this->resolveHeaders($fields, $config->headers, $entityClass);

        return $this->createStreamedResponse($config, $headers, function () use ($entities, $fields, $config) {
            foreach ($entities as $entity) {
                yield $this->extractRow($entity, $fields, $config);
            }
        });
    }

    /**
     * Export raw array data.
     */
    public function exportArray(array $data, ExportConfig $config): StreamedResponse
    {
        $headers = [];
        if (!empty($data) && !empty($config->fields)) {
            $headers = array_map(
                fn(string $field) => $config->headers[$field] ?? $this->humanizeFieldName($field),
                $config->fields
            );
        } elseif (!empty($data)) {
            $firstRow = reset($data);
            if (is_array($firstRow)) {
                $headers = array_map(
                    fn(string $field) => $config->headers[$field] ?? $this->humanizeFieldName($field),
                    array_keys($firstRow)
                );
            }
        }

        return $this->createStreamedResponse($config, $headers, function () use ($data, $config) {
            foreach ($data as $row) {
                if (!empty($config->fields)) {
                    $filteredRow = [];
                    foreach ($config->fields as $field) {
                        $filteredRow[] = $this->formatValue($row[$field] ?? null, null, $config);
                    }
                    yield $filteredRow;
                } else {
                    yield array_map(fn($v) => $this->formatValue($v, null, $config), $row);
                }
            }
        });
    }

    /**
     * Get exportable fields from entity class.
     *
     * @return array<string, array{name: string, label: string, format: ?string, order: int}>
     */
    public function getExportableFields(string $entityClass): array
    {
        $fields = [];
        $reflection = new \ReflectionClass($entityClass);

        // Get fields from properties
        foreach ($reflection->getProperties() as $property) {
            $attributes = $property->getAttributes(ExportField::class);
            $attribute = !empty($attributes) ? $attributes[0]->newInstance() : null;

            if ($attribute?->exclude) {
                continue;
            }

            $fields[$property->getName()] = [
                'name' => $property->getName(),
                'label' => $attribute?->label ?? $this->humanizeFieldName($property->getName()),
                'format' => $attribute?->format,
                'order' => $attribute?->order ?? 100,
            ];
        }

        // Get fields from methods (getters)
        foreach ($reflection->getMethods(\ReflectionMethod::IS_PUBLIC) as $method) {
            $attributes = $method->getAttributes(ExportField::class);
            if (empty($attributes)) {
                continue;
            }

            $attribute = $attributes[0]->newInstance();
            if ($attribute->exclude) {
                continue;
            }

            $fieldName = $this->extractFieldNameFromMethod($method->getName());
            $fields[$fieldName] = [
                'name' => $fieldName,
                'label' => $attribute->label ?? $this->humanizeFieldName($fieldName),
                'format' => $attribute->format,
                'order' => $attribute->order,
            ];
        }

        // Sort by order
        uasort($fields, fn($a, $b) => $a['order'] <=> $b['order']);

        return $fields;
    }

    private function createWriter(ExportConfig $config): ExportWriter
    {
        return match ($config->format) {
            ExportFormat::CSV => new CsvExportWriter($config->csvDelimiter),
            ExportFormat::JSON => new JsonExportWriter(),
            ExportFormat::EXCEL => new ExcelExportWriter(),
        };
    }

    private function createStreamedResponse(ExportConfig $config, array $headers, callable $rowGenerator): StreamedResponse
    {
        $writer = $this->createWriter($config);
        $format = $config->format;

        // Check if Excel writer fell back to CSV
        if ($writer instanceof ExcelExportWriter && $writer->isUsingFallback()) {
            $format = ExportFormat::CSV;
        }

        $filename = $this->generateFilename($config, $format);

        $response = new StreamedResponse(function () use ($writer, $headers, $rowGenerator, $config) {
            $writer->start($config->includeHeaders ? $headers : []);

            foreach ($rowGenerator() as $row) {
                $writer->writeRow($row);
            }

            $writer->finish();
            $output = $writer->getOutput();

            if (is_resource($output)) {
                fpassthru($output);
            } else {
                echo $output;
            }
        });

        $response->headers->set('Content-Type', $format->getContentType());
        $response->headers->set('Content-Disposition', sprintf('attachment; filename="%s"', $filename));
        $response->headers->set('Cache-Control', 'private');
        $response->headers->set('Pragma', 'public');

        return $response;
    }

    private function resolveFields(array $configFields, ?string $entityClass): array
    {
        if (!empty($configFields)) {
            return $configFields;
        }

        if ($entityClass === null) {
            return [];
        }

        // Check for Exportable attribute with default fields
        $exportable = $this->getExportableAttribute($entityClass);
        if ($exportable && !empty($exportable->defaultFields)) {
            return $exportable->defaultFields;
        }

        // Use all exportable fields
        return array_keys($this->getExportableFields($entityClass));
    }

    private function resolveHeaders(array $fields, array $customHeaders, ?string $entityClass): array
    {
        $exportableFields = $entityClass ? $this->getExportableFields($entityClass) : [];
        $headers = [];

        foreach ($fields as $field) {
            if (isset($customHeaders[$field])) {
                $headers[] = $customHeaders[$field];
            } elseif (isset($exportableFields[$field])) {
                $headers[] = $exportableFields[$field]['label'];
            } else {
                $headers[] = $this->humanizeFieldName($field);
            }
        }

        return $headers;
    }

    private function extractRow(object $entity, array $fields, ExportConfig $config): array
    {
        $entityClass = get_class($entity);
        $exportableFields = $this->getExportableFields($entityClass);
        $row = [];

        foreach ($fields as $field) {
            $value = $this->getFieldValue($entity, $field);
            $format = $exportableFields[$field]['format'] ?? null;
            $row[] = $this->formatValue($value, $format, $config);
        }

        return $row;
    }

    private function getFieldValue(object $entity, string $field): mixed
    {
        try {
            return $this->propertyAccessor->getValue($entity, $field);
        } catch (\Exception) {
            return null;
        }
    }

    private function formatValue(mixed $value, ?string $format, ExportConfig $config): string
    {
        if ($value === null) {
            return '';
        }

        if ($value instanceof \DateTimeInterface) {
            $dateFormat = $config->dateFormat;
            if ($format !== null && str_starts_with($format, 'date:')) {
                $dateFormat = substr($format, 5);
            }

            return $value->format($dateFormat);
        }

        if (is_bool($value)) {
            if ($format !== null && str_starts_with($format, 'bool:')) {
                [$yes, $no] = explode('/', substr($format, 5));

                return $value ? $yes : $no;
            }

            return $value ? 'Yes' : 'No';
        }

        if (is_numeric($value) && $format !== null && str_starts_with($format, 'number:')) {
            $decimals = (int) substr($format, 7);

            return number_format((float) $value, $decimals);
        }

        if (is_array($value) || is_object($value)) {
            return json_encode($value) ?: '';
        }

        return (string) $value;
    }

    private function getExportableAttribute(?string $entityClass): ?Exportable
    {
        if ($entityClass === null) {
            return null;
        }

        try {
            $reflection = new \ReflectionClass($entityClass);
            $attributes = $reflection->getAttributes(Exportable::class);

            return !empty($attributes) ? $attributes[0]->newInstance() : null;
        } catch (\ReflectionException) {
            return null;
        }
    }

    private function generateFilename(ExportConfig $config, ExportFormat $format): string
    {
        if ($config->filename) {
            return $config->filename . '.' . $format->getExtension();
        }

        return 'export_' . date('Y-m-d_His') . '.' . $format->getExtension();
    }

    private function humanizeFieldName(string $field): string
    {
        // Convert camelCase to Title Case
        $result = preg_replace('/([a-z])([A-Z])/', '$1 $2', $field);
        $result = preg_replace('/([A-Z]+)([A-Z][a-z])/', '$1 $2', $result ?? $field);

        return ucwords(str_replace('_', ' ', $result ?? $field));
    }

    private function extractFieldNameFromMethod(string $methodName): string
    {
        if (str_starts_with($methodName, 'get')) {
            return lcfirst(substr($methodName, 3));
        }
        if (str_starts_with($methodName, 'is')) {
            return lcfirst(substr($methodName, 2));
        }
        if (str_starts_with($methodName, 'has')) {
            return lcfirst(substr($methodName, 3));
        }

        return $methodName;
    }
}
