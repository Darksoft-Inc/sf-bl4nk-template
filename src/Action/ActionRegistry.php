<?php

namespace App\Action;

/**
 * Every action the compiler pass collected, keyed by slug. The
 * constructor takes the plain arrays the container can dump, the same
 * shape the reference registry uses.
 */
final class ActionRegistry
{
    /** @var array<string, ActionDefinition> */
    private readonly array $bySlug;

    /** @var list<ActionDefinition> */
    private readonly array $definitions;

    /**
     * @param list<array<string, mixed>> $definitions
     */
    public function __construct(
        array $definitions = [],
    ) {
        $built = [];
        $bySlug = [];
        foreach ($definitions as $row) {
            $definition = self::build($row);
            $built[] = $definition;
            $bySlug[$definition->slug] = $definition;
        }

        $this->definitions = $built;
        $this->bySlug = $bySlug;
    }

    /**
     * Restores the types the plain array lost. The compiler pass
     * validated every value before it landed in the container, so an
     * assert that fails names a pass that skipped its validation.
     *
     * @param array<string, mixed> $row
     */
    private static function build(array $row): ActionDefinition
    {
        $slug = $row['slug'] ?? null;
        \assert(\is_string($slug));
        $service = $row['service'] ?? null;
        \assert(\is_string($service));
        $role = $row['role'] ?? null;
        \assert(\is_string($role));
        $subject = $row['subject'];
        \assert(null === $subject || (\is_string($subject) && \class_exists($subject)));
        $input = $row['input'] ?? null;
        \assert(\is_string($input) && \class_exists($input));
        $form = $row['form'] ?? null;
        \assert(\is_string($form) && \is_a($form, \Symfony\Component\Form\FormTypeInterface::class, true));
        $icon = $row['icon'] ?? null;
        \assert(\is_string($icon));
        $costSource = $row['costSource'] ?? null;
        \assert(\is_string($costSource));
        $callback = $row['callback'] ?? null;
        \assert(\is_bool($callback));
        $rules = $row['rules'] ?? null;
        \assert(\is_array($rules) && \array_is_list($rules));

        foreach ($rules as $rule) {
            \assert(\is_string($rule));
        }

        return new ActionDefinition($slug, $service, $role, $subject, $input, $form, $icon, $costSource, $callback, $rules);
    }

    /**
     * @return list<ActionDefinition>
     */
    public function all(): array
    {
        return $this->definitions;
    }

    public function get(string $slug): ?ActionDefinition
    {
        return $this->bySlug[$slug] ?? null;
    }

    /**
     * The actions attached to one subject class, in declaration order.
     *
     * @param class-string $subject
     *
     * @return list<ActionDefinition>
     */
    public function forSubject(string $subject): array
    {
        return array_values(array_filter(
            $this->definitions,
            static fn (ActionDefinition $definition): bool => $definition->subject === $subject,
        ));
    }
}
