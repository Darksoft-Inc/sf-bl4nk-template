# Session log: the generic action system build, 2026-11-23

This file is the work log of one agent session on the branch
`feature/action-framework`. It records what the session did, the
answers the owner gave during it, and every problem the build hit with
its resolution, so the work can be reviewed without replaying it. The
binding design record is `docs/DECISIONS.md` ("Generic action system");
this log points at it and does not repeat it.

## Resume state

- The branch tip was d89df82 ("Start work on new feature: action
  framework"), the commit that added the TODO entry.
- `docs/ACTION_FRAMEWORK_QUESTIONS.md` held thirty open questions and
  the session state to resume: answer the questions starting with
  question 29, record the answers in `docs/DECISIONS.md`, rewrite the
  TODO entry into a build plan, implement on the branch, and delete
  the questions file once the answers landed.
- The previous session's sanity check had passed the whole chain on
  plain PHP because Docker was unavailable; the same condition held
  during this session.

## The five decisions the owner made during the session

The thirty questions were answerable from the project conventions
except five forks. The owner picked:

1. Scope: the framework is domain-independent, with clearly artificial
   demo actions as the proof of concept. No content of the
   investigation MMO named in `docs/PURPOSE.md` enters the starter.
2. Points: one example implementation with demo points, behind an
   interface that allows generic and multiple cost kinds, so a derived
   application registers its own economy.
3. Execution: pure synchronous in the request. The owner's reason: the
   user needs the feedback of what the action did, and an
   asynchronous execution carries none. No action message rides
   Messenger, and the deferred transport decision stays deferred.
4. Surfacing: both a members-facing `/actions` page and the entity
   context of attached actions, the map detail page being the first.
5. Merge criterion: the whole six-capability list built and verified on
   the branch before any merge.

The other twenty-five answers follow the mechanisms the questions
named: the `#[Reference]` compiler pass pattern for the declaration and
validation, the UX Toolkit modal for the popup, one FormType per action,
the `maintenance_run` pattern for the run log, the `app.upload_kind` tag
pattern for shared rules and cost sources, the rate limiter yaml for
double-submit protection, the `actions` translation domain with the
coverage guards, and the reference pages as the documentation channel.
Question 29 was already answered by the README line the previous
session left: the answers land in `docs/DECISIONS.md`.

The design step closed with: the answers written into
`docs/DECISIONS.md` as a new section ("Generic action system"), the
TODO entry rewritten into a build plan with one checkbox per
capability, `docs/ACTION_FRAMEWORK_QUESTIONS.md` deleted, and its line
removed from `docs/README.md`.

## What was built

The decisions above produced this file surface. The details of each
piece are in `docs/ARCHITECTURE.md` and the decision record.

- Core contract (`src/Action/`): `Action` (the attribute, slug rule
  mirrored from `Reference`), `ActionCompilerPass` registered in
  `Kernel::build()`, `ActionRegistry`, `ActionDefinition`,
  `ActionContract`, `ActionContext`, `Refusal`, `ActionRuleInterface`,
  `CostSourceInterface`.
- Evaluation and display: `ActionResolver` (the services behind the
  registry), `ActionEvaluator` (the AND composition: subject presence,
  cited rules, the action's own evaluation, the payment refusal, first
  refusal wins), `ActionPresentation` and `ActionEntry` (the role
  filter, the refusal display, the popup form and preview).
- Execution: `ActionRunner` (rate limit, evaluation, charge, execute,
  run row, callback dispatch, in-callback flag),
  `ActionCallbackEvent`, `ActionOutcome`, `App\Entity\ActionRun` with
  `ActionRunRepository`, and `Version20261123100000`, the hand-written
  PostgreSQL migration adding the `user.points` column (default 100)
  and the `action_run` table.
- Demo set: `PingInput`/`PingAction` (global, member, fixed cost),
  `MapSurveyInput`/`MapSurveyAction` (attached to `Map`, cost 10 plus 1
  per map point plus 5 for a thorough survey, the shared rule, the
  callback on), `SystemCheckInput`/`SystemCheckAction`
  (maintenance-only, free, added during the session because the two
  member actions cannot prove the role filter or the free path),
  `MapSurveyCallbackListener` (the demo callback that marks the run
  row), `MapHasPointsRule` (the first shared rule, id
  `map-has-points`), `DemoPointsCostSource` (id `demo-points`, the
  wallet over `user.points`).
- Forms (`src/Form/Action/`): `PingFormType`, `MapSurveyFormType`,
  `SystemCheckFormType`, each with `translation_domain: 'actions'`.
- Surfaces: `ActionController` (discovery page, preview fragment,
  run endpoint), `AdminActionRunController` (the paginated run list),
  the map page section "Actions on this map" through
  `ActionPresentation`, the navbar link, the admin section link. On the
  rebased branch these classes live in `App\Controller\Content` and
  `App\Controller\Admin`.
- Templates: `templates/content/action/index.html.twig`,
  `_list.html.twig` (entry rows keyed by `data-action-slug` plus the
  popups), `_form.html.twig` (the fragment), the `ActionPopup`
  component on the UX Toolkit `Modal`, and
  `templates/admin/action_run/index.html.twig`.
- Frontend: `assets/controllers/action_form_controller.js`, a
  debounced fetch-and-swap on every field change. No new package: the
  baseline records Stimulus without Turbo and the round trip needs
  none.
- Configuration: the `action_execution` fixed-window limiter (10 per
  hour) in `config/packages/rate_limiter.yaml`, consumed by the runner
  with the key `<user id>:<action slug>`.
- Translations: `translations/actions.en.yaml` (the framework keys and
  the per-slug catalog blocks) and the messages keys for the pages.
- Tests: `tests/Unit/ActionCompilerPassTest.php` (collection plus
  every rejection), `tests/Controller/ActionControllerTest.php` (the
  member and maintenance pages, the runs, the refusals, the fragment,
  the rate limit, the admin list), `tests/Unit/ActionRunnerTest.php` (the
  recursion guard through a rogue listener, the refund of a failed
  execution through a stub action), and the extended
  `TranslationCoverageTest` and `TranslatedPagesTest`.

## Problems the session hit and how each was resolved

1. The registry could not dump `ActionDefinition` objects. The dev
   cache build failed with "Unable to dump a service container if a
   parameter is an object or a resource". The pass now hands plain
   arrays to the registry, the same shape the reference registry uses,
   and the registry rebuilds the definition objects with runtime
   narrowing.
2. An input class without a constructor tripped the "needs constructor
   arguments" check. `getConstructor()?->getNumberOfRequiredParameters()`
   yields null for no constructor, and `0 !== null` is true. The check
   now treats a null constructor as zero required parameters.
3. `Symfony\Component\Security\Core\Security` no longer exists in
   8.2. The presentation service took `AuthorizationCheckerInterface`
   instead, and the controllers pass the user.
4. A tagged iterator without `indexAttribute` yields sequential
   integer keys, not service ids. `ActionResolver` keyed its map by
   `get_class($action)` instead.
5. PHPStan level 10 and the class-string trust boundary. The attribute
   keeps plain `string` phpdocs and required `input` and `form`
   arguments (required before optional, because PHP 8 deprecates the
   reverse), the pass narrows with `class_exists` and `is_a`, and
   `ActionDefinition` holds the validated `class-string` types, rebuilt
   by the registry with the same runtime checks. The `Action` attribute
   is `IS_REPEATABLE` for the same reason `Reference` is: a fixture
   class must be able to declare twice without the engine or the
   static analysis rejecting the file, while the pass fails the build
   naming the class.
6. The deprecated `EventDispatcherInterface` alias. The first full
   run after the container rebuild reported it for the runner. The
   runner now type-hints the contracts interface,
   `Symfony\Contracts\EventDispatcher\EventDispatcherInterface`.
7. The identity map hid the map points from the rule. A test map
   created through the same entity manager the request uses stays the
   identity-mapped instance with an empty in-memory collection, so
   the rule refused surveys on maps that had points. The tests clear
   and refetch, the pattern the map tests already record in
   `docs/DECISIONS.md`.
8. Session-less CSRF token generation. `CsrfTokenManager` needs a
   request session, so a token built outside a request throws. The
   tests read tokens from rendered pages instead; the low-balance test
   captures the token while the balance still renders the form, then
   drops the balance.
9. The compiled test dispatcher refuses runtime listeners. Adding the
   rogue listener to the container dispatcher reported the 8.2
   deprecation. The runner test builds the runner around a plain
   `EventDispatcher` with the demo listener and the rogue one
   registered on it.
10. zend.assertions are off in the test CLI, so the `\assert`
    narrowing in the demo actions does not run there. The refund test
    first used a foreign object to make an execution fail, which
    silently produced a successful run instead. It now drives a stub
    action whose `execute` throws, wired through the real registry,
    resolver, evaluator, and demo cost source.
11. Pluralization needs the `%count%` parameter key. The cost lines
    rendered the raw interval message. The templates pass
    `{'%count%': n}` and the cost source refusal passes `%cost%`.
12. `ux:icons:lock` scans templates only. The icons named in the
    `Action` attribute never appear in a template, so the scan missed
    them; `ux:icons:import` brought in `bi:activity`, `bi:compass`,
    and `bi:cpu`, and the navbar's `bi:lightning-charge` arrived
    through the lock scan. `docs/ARCHITECTURE.md` now states the rule.
13. Twig style required the include function, not the tag. The
    `twig-cs-fixer` fix pass converted the three include tags, and
    php-cs-fixer reformatted five framework files.

## Verification

The chain ran on plain PHP the way `.github/workflows/ci.yml` does,
because Docker is unavailable in this environment:

- `php bin/phpunit`: 249 tests, 1479 assertions, twice in a row, no
  deprecations.
- `vendor/bin/pest`: the same suite, all green.
- `vendor/bin/phpstan analyse --no-progress`: no errors at level 10.
- `vendor/bin/php-cs-fixer fix --dry-run` and
  `vendor/bin/twig-cs-fixer lint templates/`: clean.
- `lint:container`, `lint:twig`, `lint:yaml` over `config/`,
  `datasets/`, and `.github/`, `lint:translations`: clean.
- `doctrine:schema:validate --env=test`: in sync with the mapping.

## Rebase onto the current application, 2026-12-12

The branch was rebased onto `main` at `e119941`. The only merge work
outside the docs was the folder layout and the roles that `main` added
after the branch started:

- `ActionController` moved to `App\Controller\Content`, and the action
  templates moved under `templates/content/action/`, with the map page
  include following.
- `demo.system-check` now requires `ROLE_MAINTAINER`, the role that
  guards maintenance. The run list now requires `ROLE_SUPERVISOR`, the
  role that guards the login audit, because both list operational
  history. The admin navigation shows the action runs link to that
  role.
- The navbar entry and the admin links were reapplied to the role-gated
  layout that `main` introduced.

Verification after the rebase: `php bin/phpunit` passes 262 tests and
1520 assertions, PHPStan level 10 reports no errors, the PHP and Twig
style dry runs are clean, and `lint:container`, `lint:twig`,
`lint:yaml`, and `lint:translations` pass. The development migration
still needs `symfony console doctrine:migrations:migrate -n` against
PostgreSQL when the services are available.

## What remains

- The migration `Version20261123100000` is hand-written and needs
  `symfony console doctrine:migrations:migrate -n` against the
  development PostgreSQL once the Docker services are up, then
  `symfony console doctrine:schema:validate` in the dev environment.
  The dev schema validation did not run in this session for the same
  reason.
- The merge decision belongs to the review: the build plan in
  `TODO.md` is fully checked, and the merge criterion the owner set is
  the whole capability list, which is built and verified.
- Nothing was committed. The working tree holds the design record, the
  implementation, and this log; `git status` lists the files.
- A derived application replaces the three demo actions, the demo
  cost source, the demo rule, and the demo callback listener, and
  declares its own; the declaration path is one service, one
  attribute, one input class, one FormType, one reference page, and
  one catalog block under its slug in `translations/actions.en.yaml`.
