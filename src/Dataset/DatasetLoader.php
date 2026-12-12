<?php

namespace App\Dataset;

use App\Dataset\Definition\DatasetException;
use App\Dataset\Definition\DatasetMode;
use App\Dataset\Definition\DatasetResult;
use App\Dataset\Definition\DatasetTypeInterface;
use App\Dataset\Import\DatasetCleaner;
use App\Dataset\Import\DatasetParser;
use App\Dataset\Import\DatasetPlanner;
use App\Dataset\Import\DatasetRemovalGuard;
use App\Dataset\Import\DatasetResolver;
use App\Dataset\Import\DatasetWriter;
use Doctrine\DBAL\Exception as DbalException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

/**
 * Loads YAML dataset files into the database. Records are keyed by their
 * dataset slug, and rows whose slug column is null are never touched.
 * Relations between records are written as "@type.slug" references and
 * resolved at load time, either against the current load or against a
 * row of an earlier load, so a subset of a dataset loads on its own.
 *
 * The mode decides what a known slug means: Insert leaves it alone and
 * fails fast before any write, Update applies the fields the record
 * names and accepts removal entries, each checked against the rows
 * that reference it outside the dataset before anything is deleted,
 * and Clear empties every table before loading, so a clear load must
 * name every record it references.
 * The parser validates the structure, the planner validates the
 * references and returns the write order, and the writes run in
 * batches inside one transaction: each full batch is flushed and the
 * entity manager cleared, so memory holds the parsed records and one
 * batch. The peak of a 40,000-row load, the dimensioning ceiling, is
 * recorded in docs/DECISIONS.md. Any failure rolls the transaction
 * back and leaves the database unchanged.
 */
final class DatasetLoader
{
    public const DEFAULT_BATCH_SIZE = 100;

    /** @var array<string, DatasetTypeInterface> */
    private readonly array $types;

    private readonly DatasetParser $parser;
    private readonly DatasetPlanner $planner;
    private readonly DatasetWriter $writer;
    private readonly DatasetRemovalGuard $removalGuard;
    private readonly DatasetCleaner $cleaner;

    /**
     * @param iterable<DatasetTypeInterface> $types
     */
    public function __construct(
        private readonly EntityManagerInterface $em,
        #[AutowireIterator('app.dataset_type')]
        iterable $types,
    ) {
        $byName = [];
        foreach ($types as $type) {
            if (isset($byName[$type->getName()])) {
                throw new \LogicException(\sprintf('Two dataset types share the name "%s".', $type->getName()));
            }

            $byName[$type->getName()] = $type;
        }

        $this->types = $byName;
        $this->parser = new DatasetParser($byName);
        $this->planner = new DatasetPlanner($em, $byName);
        $this->writer = new DatasetWriter($em, $byName);
        $this->removalGuard = new DatasetRemovalGuard($em, $byName);
        $this->cleaner = new DatasetCleaner($em, $byName);
    }

    /**
     * Loads every YAML file under the given paths. A path is a dataset
     * file or a directory; a directory contributes its YAML files in
     * name order.
     *
     * @param list<string> $paths
     *
     * @throws DatasetException when a file is invalid, the mode refuses the load, or the database rejects the data
     */
    public function load(array $paths, DatasetMode $mode = DatasetMode::Insert, bool $dryRun = false, int $batchSize = self::DEFAULT_BATCH_SIZE): DatasetResult
    {
        if ($batchSize < 1) {
            throw new DatasetException('The batch size must be 1 or more.');
        }

        $files = $this->parser->findFiles($paths);
        [$records, $removals] = $this->parser->parse($files);

        // The insert and the clear mode start from a database with
        // nothing to remove, so a removal entry is skipped there, not
        // an error: a file that still carries a historical removal
        // loads on a fresh install, and the load reports the skipped
        // count. The update mode applies the entries, guarded.
        $skippedRemovals = 0;
        if ([] !== $removals && DatasetMode::Update !== $mode) {
            $skippedRemovals = \count($removals);
            $removals = [];
        }

        $this->parser->assertRemovalsAreNotDefined($removals, $records);
        [$order, $external] = $this->planner->plan($records, $removals, $mode);

        if (DatasetMode::Insert === $mode) {
            $this->writer->assertSlugsAreNew($records);
        }

        if ([] !== $removals) {
            $this->removalGuard->guard($removals);
        }

        $result = new DatasetResult(\count($files));

        if ($skippedRemovals > 0) {
            $result->addSkippedRemovals($skippedRemovals);
        }

        $resolver = new DatasetResolver($this->em, $this->types);
        foreach ($external as [$type, $slug, $id]) {
            $resolver->addId($type, $slug, $id);
        }

        $this->em->beginTransaction();
        try {
            // A previous load in the same process may have left managed
            // entities in the identity map. Their inverse collections
            // hold in-memory state instead of the database rows, so the
            // removals and the lookups below read fresh instances.
            $this->em->clear();

            if (DatasetMode::Clear === $mode) {
                $result->addCleared($this->cleaner->clear());
            }

            $this->cleaner->remove($removals, $batchSize, $result);
            $this->writer->write($order, $resolver, $batchSize, $result, $mode);
            $this->em->flush();

            if ($dryRun) {
                $this->em->rollback();
            } else {
                $this->em->commit();
            }
        } catch (\Throwable $e) {
            if ($this->em->getConnection()->isTransactionActive()) {
                $this->em->rollback();
            }

            if ($e instanceof DbalException) {
                throw new DatasetException('The database rejected the dataset: '.$e->getMessage(), 0, $e);
            }

            throw $e;
        }

        return $result;
    }
}
