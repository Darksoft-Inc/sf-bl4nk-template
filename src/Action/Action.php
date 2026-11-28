<?php

namespace App\Action;

/**
 * Declares one action on the service class it sits on. The compiler pass
 * collects every declared action, validates it, and fails the build on
 * any problem, so an action cannot go stale silently. See
 * docs/DECISIONS.md for the format rules.
 *
 * The texts of an action live in the actions translation domain under
 * keys named after the slug: "<slug>.title", "<slug>.summary",
 * "<slug>.description", "<slug>.help", and "<slug>.flash.success", which
 * the runner flashes with the result as the %result% parameter.
 */
// Repeatable on purpose: a duplicated declaration must fail the build
// with a message that names the class, not crash the engine at
// newInstance() nor let the first declaration win silently.
#[\Attribute(\Attribute::TARGET_CLASS | \Attribute::IS_REPEATABLE)]
final class Action
{
    /**
     * The slug rule every action follows, for the compiler pass that
     * validates a slug with preg_match().
     */
    public const SLUG_PATTERN = '/^[a-z0-9]+(?:[.-][a-z0-9]+)*$/';

    /**
     * The same rule as a route requirement fragment, without the
     * delimiters and anchors a route regex cannot embed.
     */
    public const SLUG_REQUIREMENT = '[a-z0-9]+(?:[.-][a-z0-9]+)*';

    /**
     * @param string       $slug       the stable name of the action, used in routes, in the run log, and as the key prefix of its catalog texts
     * @param string       $input      the class name of the action input: instantiable without constructor arguments, with default values a display can cost against; the pass requires the class to exist
     * @param string       $form       the FormType class name of the popup form; the pass requires a FormType
     * @param string       $role       the role a user needs before the action appears at all; the policy decides usability on top of it
     * @param string|null  $subject    the class name of the entity an attached action runs against, or null for a global action; the pass requires an entity class
     * @param string       $icon       the ux-icons name rendered beside the title
     * @param string       $costSource the id of the cost source that charges this action, or '' when the action is free
     * @param bool         $callback   whether a successful execution dispatches the callback event of this action
     * @param list<string> $rules      ids of shared rules, evaluated in this order before the action's own evaluation, combined with AND
     */
    public function __construct(
        public readonly string $slug,
        public readonly string $input,
        public readonly string $form,
        public readonly string $role = 'ROLE_USER',
        public readonly ?string $subject = null,
        public readonly string $icon = '',
        public readonly string $costSource = '',
        public readonly bool $callback = false,
        public readonly array $rules = [],
    ) {
    }
}
