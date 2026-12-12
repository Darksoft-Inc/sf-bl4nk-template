<?php

namespace App\Dataset\Import;

use App\Dataset\Definition\DatasetException;
use App\Dataset\Definition\DatasetRecord;
use App\Dataset\Definition\DatasetTypeInterface;
use Symfony\Component\DependencyInjection\Attribute\Exclude;
use Symfony\Component\Finder\Finder;
use Symfony\Component\Yaml\Exception\ParseException;
use Symfony\Component\Yaml\Yaml;

/**
 * Reads the dataset files and validates their structure: known type
 * sections, well-formed slugs, string field keys, known field names,
 * removal entries, and duplicate slugs. Every later phase trusts the
 * records this parser returns.
 */
#[Exclude]
final class DatasetParser
{
    /**
     * @param array<string, DatasetTypeInterface> $types
     */
    public function __construct(
        private readonly array $types,
    ) {
    }

    /**
     * Returns every YAML file named by the paths. A path is a dataset
     * file or a directory; a directory contributes its YAML files in
     * name order.
     *
     * @param list<string> $paths
     *
     * @return list<string>
     */
    public function findFiles(array $paths): array
    {
        $files = [];

        foreach ($paths as $path) {
            if (\is_file($path)) {
                if (!str_ends_with($path, '.yaml') && !str_ends_with($path, '.yml')) {
                    throw new DatasetException(\sprintf('The dataset file "%s" must end in ".yaml" or ".yml".', $path));
                }

                $files[] = $path;
            } elseif (\is_dir($path)) {
                $finder = Finder::create()
                    ->in($path)
                    ->files()
                    ->depth('== 0')
                    ->name('*.yaml')
                    ->name('*.yml')
                    ->sortByName();

                foreach ($finder as $file) {
                    $files[] = $file->getPathname();
                }
            } else {
                throw new DatasetException(\sprintf('The dataset path "%s" does not exist.', $path));
            }
        }

        return array_values(array_unique($files));
    }

    /**
     * Parses every file once and returns the records keyed by type
     * section and slug, plus the removal entries. The structure, the
     * "remove" flag, the field names, and the duplicate slugs are
     * validated here, so the write phase can trust what it holds.
     *
     * @param list<string> $files
     *
     * @return array{0: array<string, array<string, DatasetRecord>>, 1: list<DatasetRecord>}
     */
    public function parse(array $files): array
    {
        $records = [];
        $removals = [];

        foreach ($files as $file) {
            foreach ($this->parseFile($file) as $type => $bySlug) {
                foreach ($bySlug as $slug => $fields) {
                    $record = new DatasetRecord($type, $slug, $file, $fields);

                    if (\array_key_exists('remove', $fields)) {
                        if (true !== $fields['remove']) {
                            $record->fail('the "remove" flag must be true; drop the entry to leave the row in place');
                        }

                        if (\count($fields) > 1) {
                            $record->fail('a removal entry carries only the "remove" flag, because only the slug identifies the row');
                        }

                        $removals[] = $record;

                        continue;
                    }

                    $this->assertKnownFields($record, $fields);

                    if (isset($records[$type][$slug])) {
                        $record->fail(\sprintf('the slug is already defined in [%s].', $records[$type][$slug]->file));
                    }

                    $records[$type][$slug] = $record;
                }
            }
        }

        return [$records, $removals];
    }

    /**
     * Parses one file and returns its records by type section and slug.
     * Validated here, so every later pass can trust the shape: the
     * sections name known types, the slugs are well formed, and the
     * field keys are strings.
     *
     * @return array<string, array<string, array<string, mixed>>>
     */
    private function parseFile(string $file): array
    {
        try {
            $content = Yaml::parseFile($file, Yaml::PARSE_DATETIME);
        } catch (ParseException $e) {
            throw new DatasetException(\sprintf('The dataset file "%s" is not valid YAML: %s', $file, $e->getMessage()), 0, $e);
        }

        if (!\is_array($content)) {
            throw new DatasetException(\sprintf('The dataset file "%s" must contain a mapping of type names to records.', $file));
        }

        $sections = [];

        foreach ($content as $type => $records) {
            $type = (string) $type;

            if (!isset($this->types[$type])) {
                throw new DatasetException(\sprintf('The dataset file "%s" uses the unknown type "%s". Known types: %s.', $file, $type, implode(', ', array_keys($this->types))));
            }

            if (!\is_array($records)) {
                throw new DatasetException(\sprintf('The "%s" section of "%s" must be a mapping of slugs to records.', $type, $file));
            }

            $bySlug = [];

            foreach ($records as $slug => $record) {
                if (!\is_string($slug) || 1 !== preg_match(DatasetRecord::SLUG_PATTERN, $slug)) {
                    throw new DatasetException(\sprintf('The record key "%s" in the "%s" section of "%s" is not a valid slug: letters, digits, "_" and "-" only.', (string) $slug, $type, $file));
                }

                if (!\is_array($record)) {
                    throw new DatasetException(\sprintf('[%s] %s.%s: the record must be a mapping of field names to values.', $file, $type, $slug));
                }

                $fields = [];
                foreach ($record as $field => $value) {
                    if (!\is_string($field)) {
                        throw new DatasetException(\sprintf('[%s] %s.%s: the field key "%s" must be a string.', $file, $type, $slug, (string) $field));
                    }

                    $fields[$field] = $value;
                }

                $bySlug[$slug] = $fields;
            }

            $sections[$type] = $bySlug;
        }

        return $sections;
    }

    /**
     * @param array<string, mixed> $fields
     */
    private function assertKnownFields(DatasetRecord $record, array $fields): void
    {
        $known = $this->types[$record->type]->getFieldNames();

        foreach (array_keys($fields) as $field) {
            if (!\in_array($field, $known, true)) {
                $record->fail(\sprintf('unknown field "%s". Known fields: %s.', (string) $field, implode(', ', $known)));
            }
        }
    }

    /**
     * @param list<DatasetRecord>                         $removals
     * @param array<string, array<string, DatasetRecord>> $records
     */
    public function assertRemovalsAreNotDefined(array $removals, array $records): void
    {
        foreach ($removals as $removal) {
            if (isset($records[$removal->type][$removal->slug])) {
                $removal->fail('the slug is also defined as a record in this load; a record cannot be removed and written at once');
            }
        }
    }
}
