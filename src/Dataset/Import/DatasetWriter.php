<?php

namespace App\Dataset\Import;

use App\Dataset\Definition\DatasetException;
use App\Dataset\Definition\DatasetMode;
use App\Dataset\Definition\DatasetRecord;
use App\Dataset\Definition\DatasetResult;
use App\Dataset\Definition\DatasetTypeInterface;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Exclude;

/**
 * Writes the records of a validated load. The insert mode refuses known
 * slugs before any write, the update mode applies the fields a record
 * names on a known slug, and the records are written in batches so the
 * unit of work holds one batch at a time.
 */
#[Exclude]
final class DatasetWriter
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
     * The insert mode leaves known slugs alone, so a slug that already
     * exists is a stop, not an overwrite: one query per loaded type
     * collects every collision, and the refusal names them all before
     * any write.
     *
     * @param array<string, array<string, DatasetRecord>> $records
     */
    public function assertSlugsAreNew(array $records): void
    {
        $collisions = [];

        foreach ($records as $type => $bySlug) {
            $existing = $this->em->getRepository($this->types[$type]->getEntityClass())
                ->createQueryBuilder('e')
                ->select('e.datasetSlug')
                ->andWhere('e.datasetSlug IS NOT NULL')
                ->getQuery()
                ->getSingleColumnResult();
            $existing = array_values(array_filter($existing, 'is_string'));

            $perType = array_values(array_intersect($existing, array_keys($bySlug)));

            if ([] !== $perType) {
                $collisions[$type] = $perType;
            }
        }

        if ([] === $collisions) {
            return;
        }

        $lines = [];
        foreach ($collisions as $type => $perType) {
            $names = \array_slice($perType, 0, 10);
            $more = \count($perType) > 10 ? \sprintf(', and %d more', \count($perType) - 10) : '';

            $lines[] = \sprintf('%s (%s%s)', $type, implode(', ', $names), $more);
        }

        throw new DatasetException(\sprintf('Slugs that already exist: %s. Run with --update to apply the fields the records name, or --clear to start from empty tables.', implode('; ', $lines)));
    }

    /**
     * Writes the records in the validated order, in batches. Each full
     * batch is flushed and the entity manager cleared, so the unit of
     * work holds one batch at a time. Update mode looks every slug up
     * and applies the named fields; the other modes proved their slugs
     * new, so they insert without the lookup.
     *
     * @param list<DatasetRecord> $order
     */
    public function write(array $order, DatasetResolver $resolver, int $batchSize, DatasetResult $result, DatasetMode $mode): void
    {
        $written = 0;

        foreach ($order as $record) {
            if (DatasetMode::Update === $mode) {
                $this->processRecord($record, $resolver, $result);
            } else {
                $this->insertRecord($record, $resolver, $result);
            }

            ++$written;

            if (0 === $written % $batchSize) {
                $this->em->flush();
                $this->em->clear();
                $resolver->forgetEntities();
            }
        }
    }

    /**
     * Writes one ordered record in update mode: a known slug updates
     * the entity, a new slug creates one.
     */
    private function processRecord(DatasetRecord $record, DatasetResolver $resolver, DatasetResult $result): void
    {
        $type = $this->types[$record->type];
        $entity = $this->em->getRepository($type->getEntityClass())->findOneBy(['datasetSlug' => $record->slug]);

        if (null !== $entity) {
            $type->update($entity, $record, $resolver);
            $result->updated($record->type);
        } else {
            $this->assertRequiredFields($record);
            $entity = $type->create($record, $resolver);
            $this->em->persist($entity);
            $result->created($record->type);
        }

        $resolver->add($record->type, $record->slug, $entity);
    }

    /**
     * Writes one ordered record in insert mode: the collision check
     * proved the slug new, and the unique index remains as the backstop
     * if a row appears between the check and the write.
     */
    private function insertRecord(DatasetRecord $record, DatasetResolver $resolver, DatasetResult $result): void
    {
        $this->assertRequiredFields($record);
        $entity = $this->types[$record->type]->create($record, $resolver);
        $this->em->persist($entity);
        $result->created($record->type);

        $resolver->add($record->type, $record->slug, $entity);
    }

    private function assertRequiredFields(DatasetRecord $record): void
    {
        foreach ($this->types[$record->type]->getRequiredFieldNames() as $field) {
            if (!$record->has($field)) {
                $record->fail(\sprintf('the field "%s" is required when the slug is new; it updates only named fields on an existing row', $field));
            }
        }
    }
}
