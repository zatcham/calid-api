<?php

declare(strict_types=1);

namespace App\Shared\Service;

use App\Shared\Attribute\SoftDeletable;
use App\Shared\DTO\ArchivalResult;
use App\Shared\Trait\SoftDeleteTrait;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Serializer\SerializerInterface;

class ArchivalService
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly LoggerInterface $logger,
        private readonly ?S3StorageService $s3Service = null,
        private readonly ?SerializerInterface $serializer = null,
    ) {}

    /**
     * @param class-string $entityClass
     */
    public function archiveOldRecords(string $entityClass, int $olderThanDays): ArchivalResult
    {
        $this->disableSoftDeleteFilter();

        try {
            $threshold = new \DateTimeImmutable(sprintf('-%d days', $olderThanDays));

            $qb = $this->em->createQueryBuilder()
                ->select('e')
                ->from($entityClass, 'e')
                ->where('e.deletedAt IS NOT NULL')
                ->andWhere('e.deletedAt < :threshold')
                ->setParameter('threshold', $threshold);

            $entities = $qb->getQuery()->getResult();

            if (empty($entities)) {
                return new ArchivalResult(0, 0);
            }

            $archivePath = $this->generateArchivePath($entityClass);
            $this->archiveToStorage($entities, $archivePath);

            $archived = 0;
            $failed = 0;
            $errors = [];

            foreach ($entities as $entity) {
                try {
                    $this->em->remove($entity);
                    $archived++;
                } catch (\Throwable $e) {
                    $failed++;
                    $errors[] = sprintf('Failed to remove entity: %s', $e->getMessage());
                    $this->logger->error('Failed to archive entity', [
                        'entity' => get_class($entity),
                        'error' => $e->getMessage(),
                    ]);
                }
            }

            $this->em->flush();

            $this->logger->info('Archived old records', [
                'entityClass' => $entityClass,
                'archived' => $archived,
                'failed' => $failed,
                'archivePath' => $archivePath,
            ]);

            return new ArchivalResult($archived, $failed, $archivePath, $errors);
        } finally {
            $this->enableSoftDeleteFilter();
        }
    }

    /**
     * @param array<object> $entities
     */
    public function archiveToStorage(array $entities, string $path): void
    {
        if (empty($entities)) {
            return;
        }

        $data = $this->serializeEntities($entities);

        if ($this->isS3Path($path) && $this->s3Service !== null) {
            $this->archiveToS3($data, $path);
        } else {
            $this->archiveToLocalFile($data, $path);
        }

        $this->logger->info('Archived entities to storage', [
            'path' => $path,
            'count' => count($entities),
        ]);
    }

    /**
     * @return array<object>
     */
    public function restoreFromArchive(string $archivePath): array
    {
        $data = $this->loadFromStorage($archivePath);
        $decoded = json_decode($data, true);

        if ($decoded === null) {
            throw new \RuntimeException(sprintf('Failed to decode archive data from %s', $archivePath));
        }

        $entities = [];

        foreach ($decoded['entities'] as $entityData) {
            $entityClass = $entityData['_class'];
            unset($entityData['_class']);

            if ($this->serializer !== null) {
                $entity = $this->serializer->denormalize($entityData, $entityClass);
            } else {
                $entity = $this->hydrateEntity($entityClass, $entityData);
            }

            // Restore the entity (clear soft delete fields)
            if (method_exists($entity, 'restore')) {
                $entity->restore();
            }

            $this->em->persist($entity);
            $entities[] = $entity;
        }

        $this->em->flush();

        $this->logger->info('Restored entities from archive', [
            'archivePath' => $archivePath,
            'count' => count($entities),
        ]);

        return $entities;
    }

    /**
     * @return array<string, int>
     */
    public function getArchivalCandidates(): array
    {
        $candidates = [];
        $this->disableSoftDeleteFilter();

        try {
            $metadata = $this->em->getMetadataFactory()->getAllMetadata();

            foreach ($metadata as $classMetadata) {
                $entityClass = $classMetadata->getName();

                if (!$this->usesSoftDeleteTrait($entityClass)) {
                    continue;
                }

                $attribute = $this->getSoftDeletableAttribute($entityClass);

                if ($attribute === null || $attribute->archiveAfterDays <= 0) {
                    continue;
                }

                $threshold = new \DateTimeImmutable(sprintf('-%d days', $attribute->archiveAfterDays));

                $count = $this->em->createQueryBuilder()
                    ->select('COUNT(e)')
                    ->from($entityClass, 'e')
                    ->where('e.deletedAt IS NOT NULL')
                    ->andWhere('e.deletedAt < :threshold')
                    ->setParameter('threshold', $threshold)
                    ->getQuery()
                    ->getSingleScalarResult();

                if ($count > 0) {
                    $candidates[$entityClass] = (int) $count;
                }
            }

            return $candidates;
        } finally {
            $this->enableSoftDeleteFilter();
        }
    }

    /**
     * @param class-string $entityClass
     */
    private function generateArchivePath(string $entityClass): string
    {
        $shortName = (new \ReflectionClass($entityClass))->getShortName();
        $timestamp = (new \DateTimeImmutable())->format('Y-m-d_His');

        return sprintf('archives/%s/%s_%s.json', strtolower($shortName), strtolower($shortName), $timestamp);
    }

    /**
     * @param array<object> $entities
     */
    private function serializeEntities(array $entities): string
    {
        $data = [
            'archived_at' => (new \DateTimeImmutable())->format(\DateTimeInterface::ATOM),
            'entity_class' => !empty($entities) ? get_class($entities[0]) : null,
            'count' => count($entities),
            'entities' => [],
        ];

        foreach ($entities as $entity) {
            if ($this->serializer !== null) {
                $entityData = $this->serializer->normalize($entity);
            } else {
                $entityData = $this->extractEntityData($entity);
            }

            $entityData['_class'] = get_class($entity);
            $data['entities'][] = $entityData;
        }

        return json_encode($data, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR);
    }

    /**
     * @return array<string, mixed>
     */
    private function extractEntityData(object $entity): array
    {
        $data = [];
        $reflection = new \ReflectionClass($entity);

        foreach ($reflection->getProperties() as $property) {
            $property->setAccessible(true);
            $value = $property->getValue($entity);

            if ($value instanceof \DateTimeInterface) {
                $value = $value->format(\DateTimeInterface::ATOM);
            } elseif (is_object($value)) {
                if (method_exists($value, 'getId')) {
                    $value = ['_reference' => get_class($value), 'id' => $value->getId()];
                } else {
                    continue; // Skip non-serializable objects
                }
            }

            $data[$property->getName()] = $value;
        }

        return $data;
    }

    /**
     * @param class-string $entityClass
     * @param array<string, mixed> $data
     */
    private function hydrateEntity(string $entityClass, array $data): object
    {
        $reflection = new \ReflectionClass($entityClass);
        $entity = $reflection->newInstanceWithoutConstructor();

        foreach ($data as $propertyName => $value) {
            if (!$reflection->hasProperty($propertyName)) {
                continue;
            }

            $property = $reflection->getProperty($propertyName);
            $property->setAccessible(true);

            // Handle date fields
            if (is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}T/', $value)) {
                $value = new \DateTimeImmutable($value);
            }

            // Handle references (skip for now, would need more complex logic)
            if (is_array($value) && isset($value['_reference'])) {
                continue;
            }

            $property->setValue($entity, $value);
        }

        return $entity;
    }

    private function isS3Path(string $path): bool
    {
        return str_starts_with($path, 's3://');
    }

    private function archiveToS3(string $data, string $path): void
    {
        if ($this->s3Service === null) {
            throw new \RuntimeException('S3 storage service is not configured');
        }

        $tempFile = tempnam(sys_get_temp_dir(), 'archive_');
        file_put_contents($tempFile, $data);

        try {
            $s3Path = str_replace('s3://', '', $path);
            $this->s3Service->uploadFile($tempFile, $s3Path);
        } finally {
            unlink($tempFile);
        }
    }

    private function archiveToLocalFile(string $data, string $path): void
    {
        $directory = dirname($path);

        if (!is_dir($directory)) {
            if (!mkdir($directory, 0755, true) && !is_dir($directory)) {
                throw new \RuntimeException(sprintf('Directory "%s" was not created', $directory));
            }
        }

        file_put_contents($path, $data);
    }

    private function loadFromStorage(string $path): string
    {
        if ($this->isS3Path($path)) {
            throw new \RuntimeException('S3 restore not implemented - use presigned URL to download first');
        }

        if (!file_exists($path)) {
            throw new \RuntimeException(sprintf('Archive file not found: %s', $path));
        }

        return file_get_contents($path);
    }

    /**
     * @param class-string $entityClass
     */
    private function usesSoftDeleteTrait(string $entityClass): bool
    {
        $traits = $this->getClassTraits($entityClass);

        return in_array(SoftDeleteTrait::class, $traits, true);
    }

    /**
     * @param class-string $entityClass
     * @return array<string>
     */
    private function getClassTraits(string $entityClass): array
    {
        $traits = [];

        do {
            $traits = array_merge($traits, class_uses($entityClass) ?: []);
        } while ($entityClass = get_parent_class($entityClass));

        foreach ($traits as $trait) {
            $traits = array_merge($traits, $this->getTraitTraits($trait));
        }

        return array_unique($traits);
    }

    /**
     * @return array<string>
     */
    private function getTraitTraits(string $trait): array
    {
        $traits = class_uses($trait) ?: [];

        foreach ($traits as $usedTrait) {
            $traits = array_merge($traits, $this->getTraitTraits($usedTrait));
        }

        return $traits;
    }

    /**
     * @param class-string $entityClass
     */
    private function getSoftDeletableAttribute(string $entityClass): ?SoftDeletable
    {
        $reflection = new \ReflectionClass($entityClass);
        $attributes = $reflection->getAttributes(SoftDeletable::class);

        if (count($attributes) === 0) {
            return null;
        }

        return $attributes[0]->newInstance();
    }

    private function disableSoftDeleteFilter(): void
    {
        $filters = $this->em->getFilters();
        if ($filters->isEnabled('soft_delete')) {
            $filters->disable('soft_delete');
        }
    }

    private function enableSoftDeleteFilter(): void
    {
        $filters = $this->em->getFilters();
        if (!$filters->isEnabled('soft_delete')) {
            $filters->enable('soft_delete');
        }
    }
}
