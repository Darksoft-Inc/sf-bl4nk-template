<?php

namespace App\Dataset\Import;

use App\Dataset\Definition\DatasetException;
use App\Dataset\Definition\DatasetRecord;
use App\Dataset\Definition\DatasetResult;
use App\Dataset\Definition\DatasetTypeInterface;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Exclude;

/**
 * Removes the rows named by the removal entries and empties every mapped
 * table for a clear load. Both walk the entity metadata to delete
 * children before the rows they reference.
 */
#[Exclude]
final class DatasetCleaner
{
    /**
     * @param array<string, DatasetTypeInterface> $types
     */
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly array $types,
    ) {
    }

    /**
     * Deletes the rows named by the removal entries, children first, in
     * batches like the writes. A removal is a no-op when no row carries
     * the slug.
     *
     * @param list<DatasetRecord> $removals
     */
    public function remove(array $removals, int $batchSize, DatasetResult $result): void
    {
        if ([] === $removals) {
            return;
        }

        $byClass = [];
        foreach ($removals as $record) {
            $byClass[$this->types[$record->type]->getEntityClass()][] = $record;
        }

        $removed = 0;

        foreach ($this->deleteOrder($this->typeClasses()) as $class) {
            foreach ($byClass[$class] ?? [] as $record) {
                $entity = $this->em->getRepository($class)->findOneBy(['datasetSlug' => $record->slug]);

                if (null !== $entity) {
                    $this->em->remove($entity);
                    $result->removed($record->type);
                    ++$removed;

                    if (0 === $removed % $batchSize) {
                        $this->em->flush();
                        $this->em->clear();
                    }
                }
            }
        }
    }

    /**
     * Empties every mapped table, children first, with one statement per
     * table: the platform turns it into a truncate where it has one and
     * into a bulk delete where it does not. Nothing runs through the
     * entity manager, so no row is ever loaded.
     */
    public function clear(): int
    {
        $connection = $this->em->getConnection();
        $platform = $connection->getDatabasePlatform();

        $classes = [];
        foreach ($this->em->getMetadataFactory()->getAllMetadata() as $metadata) {
            $classes[] = $metadata->getName();
        }

        $cleared = 0;
        foreach ($this->deleteOrder($classes) as $class) {
            $table = $this->em->getClassMetadata($class)->getTableName();
            $connection->executeStatement($platform->getTruncateTableSQL($table, true));

            ++$cleared;
        }

        return $cleared;
    }

    /**
     * The dataset types' entity classes.
     *
     * @return list<class-string>
     */
    private function typeClasses(): array
    {
        $classes = [];
        foreach ($this->types as $type) {
            $class = $type->getEntityClass();
            if (!\in_array($class, $classes, true)) {
                $classes[] = $class;
            }
        }

        return $classes;
    }

    /**
     * The given classes ordered so every class that references another
     * is deleted before it: children first, because the referencing side
     * holds the foreign key.
     *
     * @param list<class-string> $classes
     *
     * @return list<class-string>
     */
    private function deleteOrder(array $classes): array
    {
        // Only the owning side carries the foreign key, so only it
        // constrains the delete order; inverse sides would form
        // artificial cycles.
        $referencing = [];
        foreach ($classes as $class) {
            foreach ($this->em->getClassMetadata($class)->getAssociationMappings() as $mapping) {
                if ($mapping->isOwningSide() && \in_array($mapping->targetEntity, $classes, true)) {
                    $referencing[$class][] = $mapping->targetEntity;
                }
            }
        }

        $referencedBy = [];
        foreach ($referencing as $class => $targets) {
            foreach ($targets as $target) {
                $referencedBy[$target][] = $class;
            }
        }

        $order = [];
        $remaining = $classes;

        while ([] !== $remaining) {
            $progress = false;

            foreach ($remaining as $index => $class) {
                if ([] === array_diff($referencedBy[$class] ?? [], $order)) {
                    $order[] = $class;
                    unset($remaining[$index]);
                    $progress = true;
                }
            }

            if (!$progress) {
                throw new DatasetException('The dataset types form a reference cycle, so no delete order exists.');
            }

            $remaining = array_values($remaining);
        }

        return $order;
    }
}
