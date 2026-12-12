<?php

namespace App\Dataset\Import;

use App\Dataset\Definition\DatasetException;
use App\Dataset\Definition\DatasetMode;
use App\Dataset\Definition\DatasetRecord;
use App\Dataset\Definition\DatasetTypeInterface;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Exclude;

/**
 * Validates the references of a parsed load before any write and
 * returns the write order together with the row ids of the external
 * references. Internal references must name a record of the load;
 * external references must name a row of an earlier load, found by its
 * dataset slug. A clear load must be self-contained, because the clear
 * empties every table first and no row of an earlier load survives it.
 */
#[Exclude]
final class DatasetPlanner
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
     * Returns the records in a write order and the ids of the rows of
     * earlier loads their references name. The order comes from the same
     * pass that rejects the cycles: a record is placed after every
     * record it references inside the load.
     *
     * @param array<string, array<string, DatasetRecord>> $records
     * @param list<DatasetRecord>                         $removals
     *
     * @return array{0: list<DatasetRecord>, 1: list<array{0: string, 1: string, 2: int}>}
     */
    public function plan(array $records, array $removals, DatasetMode $mode): array
    {
        $removalKeys = [];
        foreach ($removals as $removal) {
            $removalKeys[$removal->type.'.'.$removal->slug] = true;
        }

        $edges = [];
        $external = [];

        foreach ($records as $bySlug) {
            foreach ($bySlug as $record) {
                $targets = [];

                foreach ($this->referencesOf($record->data) as [$type, $slug, $raw]) {
                    if (!isset($this->types[$type])) {
                        $record->fail(\sprintf('the reference "%s" names the unknown type "%s". Known types: %s.', $raw, $type, implode(', ', array_keys($this->types))));
                    }

                    if (isset($removalKeys[$type.'.'.$slug])) {
                        $record->fail(\sprintf('the reference "%s" points at a record marked for removal in this load.', $raw));
                    }

                    if (isset($records[$type][$slug])) {
                        $targets[] = $type.'.'.$slug;

                        continue;
                    }

                    $external[$type.'.'.$slug] ??= [$type, $slug, $record];
                }

                $edges[$record->type.'.'.$record->slug] = array_values(array_unique($targets));
            }
        }

        if ([] !== $external && DatasetMode::Clear === $mode) {
            [$type, $slug, $record] = reset($external);
            $record->fail(\sprintf(
                'the reference "@%s.%s" targets a row of an earlier load, but --clear empties every table first; include the record in this load instead',
                $type,
                $slug,
            ));
        }

        $ids = [];
        foreach ($external as [$type, $slug, $record]) {
            $class = $this->types[$type]->getEntityClass();
            $entity = $this->em->getRepository($class)->findOneBy(['datasetSlug' => $slug]);

            if (null === $entity) {
                $record->fail(\sprintf(
                    'unknown reference "@%s.%s": neither a record in this load nor a row with this dataset slug exists in the database',
                    $type,
                    $slug,
                ));
            }

            $ids[] = [$type, $slug, $this->identifierOf($this->types[$type], $entity)];
        }

        return [$this->writeOrder($records, $edges), $ids];
    }

    /**
     * Rejects a cycle and returns the records in a write order: a record
     * is placed after every record it references inside the load. The
     * placement is Kahn's algorithm, the same pass that detects the
     * cycles, so the order and the cycle rejection share one walk.
     *
     * @param array<string, array<string, DatasetRecord>> $records
     * @param array<string, list<string>>                 $edges
     *
     * @return list<DatasetRecord>
     */
    private function writeOrder(array $records, array $edges): array
    {
        $byKey = [];
        foreach ($records as $bySlug) {
            foreach ($bySlug as $slug => $record) {
                $byKey[$record->type.'.'.$slug] = $record;
            }
        }

        $indegree = [];
        $dependents = [];
        foreach ($edges as $key => $targets) {
            $indegree[$key] = \count($targets);

            foreach ($targets as $target) {
                $dependents[$target][] = $key;
            }
        }

        $order = [];
        $ready = array_keys(array_filter($indegree, static fn (int $dependencies): bool => 0 === $dependencies));

        while ([] !== $ready) {
            $key = array_shift($ready);
            $order[] = $byKey[$key];
            unset($byKey[$key]);

            foreach ($dependents[$key] ?? [] as $dependent) {
                if (0 === --$indegree[$dependent]) {
                    $ready[] = $dependent;
                }
            }
        }

        if ([] !== $byKey) {
            throw new DatasetException(\sprintf('Circular references among: %s.', implode(', ', array_keys($byKey))));
        }

        return $order;
    }

    /**
     * Collects the records one record references, whatever the field or
     * the nesting depth, because a reference is any string shaped
     * "@type.slug".
     *
     * @param array<string, mixed> $fields
     *
     * @return list<array{0: string, 1: string, 2: string}>
     */
    private function referencesOf(array $fields): array
    {
        $references = [];

        $walk = static function (mixed $value) use (&$walk, &$references): void {
            if (\is_array($value)) {
                foreach ($value as $item) {
                    $walk($item);
                }

                return;
            }

            if (\is_string($value) && 1 === preg_match(DatasetRecord::REFERENCE_PATTERN, $value, $match)) {
                $references[] = [$match[1], $match[2], $value];
            }
        };

        $walk($fields);

        return $references;
    }

    private function identifierOf(DatasetTypeInterface $type, object $entity): int
    {
        $identifier = $this->em->getClassMetadata($type->getEntityClass())->getIdentifierValues($entity);
        $id = $identifier[array_key_first($identifier)] ?? null;

        if (!\is_int($id)) {
            throw new \LogicException(\sprintf('The entity of class "%s" carries no integer identifier.', $type->getEntityClass()));
        }

        return $id;
    }
}
