<?php

declare(strict_types=1);

namespace App\Shared\Controller;

use App\Shared\Export\ExportConfig;
use App\Shared\Export\ExportFormat;
use App\Shared\Service\ExportService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/v1/export')]
class ExportController extends AbstractController
{
    private const ENTITY_NAMESPACE = 'App\\Entity\\';

    public function __construct(
        private readonly ExportService $exportService,
        private readonly EntityManagerInterface $em,
    ) {}

    #[Route('/{entity}', name: 'api.v1.export', methods: ['GET'])]
    public function export(string $entity, Request $request): StreamedResponse
    {
        $entityClass = $this->resolveEntityClass($entity);

        if ($entityClass === null) {
            throw new NotFoundHttpException(sprintf('Entity "%s" not found or not exportable.', $entity));
        }

        $format = $this->resolveFormat($request->query->getString('format', 'csv'));
        $fields = $this->parseFields($request->query->getString('fields', ''));
        $filters = $request->query->all('filter');

        $repository = $this->em->getRepository($entityClass);
        $qb = $repository->createQueryBuilder('e');

        // Apply filters
        $this->applyFilters($qb, $filters);

        $config = new ExportConfig(
            format: $format,
            fields: $fields,
            filename: $request->query->getString('filename') ?: null,
            includeHeaders: $request->query->getBoolean('headers', true),
            csvDelimiter: $request->query->getString('delimiter', ','),
        );

        return $this->exportService->export($qb, $config);
    }

    private function resolveEntityClass(string $entity): ?string
    {
        // Convert entity name to class name (e.g., "sensor" -> "App\Entity\Sensor")
        $className = self::ENTITY_NAMESPACE . ucfirst($entity);

        if (!class_exists($className)) {
            // Try with plural to singular conversion
            $singularClassName = self::ENTITY_NAMESPACE . ucfirst(rtrim($entity, 's'));
            if (class_exists($singularClassName)) {
                $className = $singularClassName;
            } else {
                return null;
            }
        }

        // Verify it's a Doctrine entity
        $metadata = $this->em->getClassMetadata($className);
        if ($metadata === null) {
            return null;
        }

        return $className;
    }

    private function resolveFormat(string $format): ExportFormat
    {
        try {
            return ExportFormat::from(strtolower($format));
        } catch (\ValueError) {
            throw new BadRequestHttpException(sprintf(
                'Invalid export format "%s". Supported formats: %s',
                $format,
                implode(', ', array_column(ExportFormat::cases(), 'value'))
            ));
        }
    }

    private function parseFields(string $fields): array
    {
        if (empty($fields)) {
            return [];
        }

        return array_filter(array_map('trim', explode(',', $fields)));
    }

    private function applyFilters(\Doctrine\ORM\QueryBuilder $qb, array $filters): void
    {
        $paramIndex = 0;

        foreach ($filters as $field => $value) {
            // Sanitize field name to prevent injection
            if (!preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/', $field)) {
                continue;
            }

            $paramName = 'filter_' . $paramIndex++;

            if (is_array($value)) {
                $qb->andWhere(sprintf('e.%s IN (:%s)', $field, $paramName))
                    ->setParameter($paramName, $value);
            } elseif ($value === 'null' || $value === '') {
                $qb->andWhere(sprintf('e.%s IS NULL', $field));
            } elseif (str_starts_with($value, '!')) {
                $qb->andWhere(sprintf('e.%s != :%s', $field, $paramName))
                    ->setParameter($paramName, substr($value, 1));
            } elseif (str_starts_with($value, '>=')) {
                $qb->andWhere(sprintf('e.%s >= :%s', $field, $paramName))
                    ->setParameter($paramName, substr($value, 2));
            } elseif (str_starts_with($value, '<=')) {
                $qb->andWhere(sprintf('e.%s <= :%s', $field, $paramName))
                    ->setParameter($paramName, substr($value, 2));
            } elseif (str_starts_with($value, '>')) {
                $qb->andWhere(sprintf('e.%s > :%s', $field, $paramName))
                    ->setParameter($paramName, substr($value, 1));
            } elseif (str_starts_with($value, '<')) {
                $qb->andWhere(sprintf('e.%s < :%s', $field, $paramName))
                    ->setParameter($paramName, substr($value, 1));
            } elseif (str_contains($value, '%')) {
                $qb->andWhere(sprintf('e.%s LIKE :%s', $field, $paramName))
                    ->setParameter($paramName, $value);
            } else {
                $qb->andWhere(sprintf('e.%s = :%s', $field, $paramName))
                    ->setParameter($paramName, $value);
            }
        }
    }
}
