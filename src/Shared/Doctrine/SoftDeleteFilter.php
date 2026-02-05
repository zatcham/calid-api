<?php

declare(strict_types=1);

namespace App\Shared\Doctrine;

use App\Shared\Trait\SoftDeleteTrait;
use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\ORM\Query\Filter\SQLFilter;

class SoftDeleteFilter extends SQLFilter
{
    /**
     * @param ClassMetadata<object> $targetEntity
     */
    public function addFilterConstraint(ClassMetadata $targetEntity, string $targetTableAlias): string
    {
        if (!$this->usesSoftDeleteTrait($targetEntity)) {
            return '';
        }

        return sprintf('%s.deleted_at IS NULL', $targetTableAlias);
    }

    /**
     * @param ClassMetadata<object> $targetEntity
     */
    private function usesSoftDeleteTrait(ClassMetadata $targetEntity): bool
    {
        $traits = $this->getClassTraits($targetEntity->getName());

        return in_array(SoftDeleteTrait::class, $traits, true);
    }

    /**
     * @param class-string $className
     * @return array<string>
     */
    private function getClassTraits(string $className): array
    {
        $traits = [];

        do {
            $traits = array_merge($traits, class_uses($className) ?: []);
        } while ($className = get_parent_class($className));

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
}
