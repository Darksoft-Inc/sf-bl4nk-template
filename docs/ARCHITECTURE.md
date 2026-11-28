# Architecture

This page describes the current application, not a target design. `TODO.md` lists planned changes.

## Application routes

| Name | Path | Purpose |
|---|---|---|
| `app_health` | `/health` | Dev only, registered by `config/routes/health.yaml` under `when@dev`: answers the local tooling probes with a plain 200. |
| `app_index` | `/` | Neutral start page. |
| `app_register` | `/register` | Registration form and email verification entry point. |
| `app_verify_email` | `/verify/email` | Validates the signed verification link. |
| `app_forgot_password_request` | `/reset-password` | Password reset request form. |
| `app_check_email` | `/reset-password/check-email` | Confirmation page after a reset request. |
| `app_reset_password` | `/reset-password/reset/{token}` | Validates the token and changes the password. |
| `app_login` | `/login` | Displays the login form. The firewall handles POST requests. |
| `app_logout` | `/logout` | POST only, behind the `logout` CSRF token. Intercepted by the firewall to end the session. |
| `app_profile` | `/profile` | Shows account details and a password change form. |
| `app_announcement_index` | `/announcements` | Lists announcements, newest first. |
| `app_announcement_show` | `/announcements/{id}` | Shows one announcement. Unknown ids return 404. |
| `app_map_index` | `/maps` | Lists the published maps, newest first. |
| `app_map_show` | `/maps/{id}` | Shows one annotated map with its filters. Unknown ids return 404. |
| `app_shared_index` | `/shared` | Lists the files the members shared, newest first, 10 per page. Only for signed-in members. |
| `app_shared_new` | `/shared/new` | Upload form for a shared image or plain-text file. |
| `app_shared_show` | `/shared/{id}` | Shows one shared file: the image or the text. Unknown ids return 404. |
| `app_shared_delete` | `/shared/{id}/delete` | Removes a shared file. POST only, behind the `delete-shared` CSRF token, only by its uploader. |
| `app_action_index` | `/actions` | Lists the actions the signed-in member may see, with the popup of each enabled action. |
| `app_action_preview` | `/actions/preview/{slug}` | Re-renders one popup fragment with the entered values. POST only; the Stimulus controller swaps the fragment. |
| `app_action_run` | `/actions/run/{slug}` | Runs one action synchronously and answers at the `return` path with a flash. POST only, behind the action's CSRF token id. Unknown slugs or subjects return 404. |
| `app_reference_index` | `/reference` | Lists the generated reference pages, grouped. |
| `app_reference_show` | `/reference/{slug}` | Shows one generated reference page. Unknown slugs return 404. |
| `app_documentation_show` | `/docs/{page}` | Renders a documentation page. Unknown pages return 404. |
| `app_admin_index` | `/admin` | Admin landing page. The shared admin layout shows the sections the current roles open. |
| `app_admin_user_index` | `/admin/users` | Paginated user list. |
| `app_admin_user_edit` | `/admin/users/{id}/edit` | Saves the user modal form. |
| `app_admin_announcement_index` | `/admin/announcements` | Paginated announcement list. |
| `app_admin_announcement_new` | `/admin/announcements/new` | Creates an announcement. |
| `app_admin_announcement_edit` | `/admin/announcements/{id}/edit` | Edits an announcement. |
| `app_admin_map_index` | `/admin/maps` | Paginated map list. |
| `app_admin_map_new` | `/admin/maps/new` | Creates a map with its parameters. |
| `app_admin_map_edit` | `/admin/maps/{id}/edit` | Edits the map parameters and lists its entries. |
| `app_admin_map_delete` | `/admin/maps/{id}/delete` | Removes a map and its entries. |
| `app_admin_map_images` | `/admin/maps/images` | Lists the map image pool with the upload form. |
| `app_admin_map_image_upload` | `/admin/maps/images/upload` | Stores an uploaded image in the pool. |
| `app_admin_map_point_new` | `/admin/maps/{mapId}/points/new` | Creates a point on a map. |
| `app_admin_map_point_edit` | `/admin/maps/points/{id}/edit` | Edits a point. |
| `app_admin_map_point_delete` | `/admin/maps/points/{id}/delete` | Removes a point. |
| `app_admin_map_route_type_new` | `/admin/maps/{mapId}/route-types/new` | Creates a route type on a map. |
| `app_admin_map_route_type_edit` | `/admin/maps/route-types/{id}/edit` | Edits a route type. |
| `app_admin_map_route_type_delete` | `/admin/maps/route-types/{id}/delete` | Removes a route type with its routes. |
| `app_admin_map_route_new` | `/admin/maps/{mapId}/routes/new` | Creates a route on a map. |
| `app_admin_map_route_edit` | `/admin/maps/routes/{id}/edit` | Edits a route. |
| `app_admin_map_route_delete` | `/admin/maps/routes/{id}/delete` | Removes a route. |
| `app_admin_maintenance_uploads` | `/admin/maintenance/uploads` | Lists the uploads of every kind. |
| `app_admin_maintenance_upload_remove` | `/admin/maintenance/uploads/{kind}/{filename}/remove` | Removes an upload and clears the field that references it. |
| `app_admin_login_audit_index` | `/admin/login-audit` | Paginated login audit list with an IP pattern search. |
| `app_admin_action_run_index` | `/admin/action-runs` | Paginated list of the recorded action runs. |
| `app_admin_maintenance_cleanup` | `/admin/maintenance/cleanup` | Shows the login audit retention state and the recorded runs. |
| `app_admin_maintenance_cleanup_run` | `/admin/maintenance/cleanup/run` | Runs the login audit cleanup by hand. |

`/admin` requires `ROLE_ADMIN`. Each section adds its role: `ROLE_PUBLISHER` for announcements, `ROLE_CARTOGRAPHER` for maps, `ROLE_SUPERVISOR` for the login audit and the action runs, `ROLE_MAINTAINER` for maintenance, and `ROLE_SUPER_ADMIN` for users. The full hierarchy is in `config/packages/security.yaml` and `docs/CONFIGURATION.md`.

The profiler routes exist in development. The autocomplete bundle route `/autocomplete/{alias}` exists in every environment and serves the search fields; it is not a page of its own.

## Controllers

- Controllers sit in `App\Controller\Content`, `App\Controller\Account`, and `App\Controller\Admin` to mirror the template folders; `IndexController` and `HealthController` stay at the root. The admin areas with several controllers have their own subfolder: `Map` and `Maintenance`.
- `App\Controller\IndexController` renders the neutral start page.
- `App\Controller\Content\AnnouncementController` lists announcements and shows one announcement.
- `App\Controller\Content\MapController` lists the maps and builds the public display of one map through `App\Map\UxMapBuilder`.
- `App\Controller\Content\SharedController` lists and shows the files the members share with each other. Contributors upload them, every member reads them, and only the uploader deletes a file. The section is the first one restricted to members only.
- `App\Controller\Content\ActionController` serves the action surfaces: the discovery page, the fragment endpoint that re-renders one popup with the entered values, and the run endpoint that executes synchronously and answers with a flash. The return parameter names the page the popup opened from, and anything but a local path falls back to the action page.
- `App\Controller\Content\ReferenceController` lists the generated reference pages and shows one. Every page comes from the `Reference` attribute of a service, collected and validated at build time, so the controller only resolves slugs.
- `App\Controller\Content\DocumentationController` renders a documentation page from a per-locale template, falling back to the default locale.
- `App\Controller\Admin\AdminHomeController` renders the `/admin` landing page. The shared admin layout shows only the sections the current roles open.
- `App\Controller\Admin\AdminUserController` lists the users page by page and saves the modal edit form that changes the email, the verified state, and the roles. It requires `ROLE_SUPER_ADMIN`. The list column shows each account's roles without `ROLE_USER`, which every account holds, and without the `ROLE_` prefix; the edit form works with the full role names.
- `App\Controller\Admin\AdminAnnouncementController` lists, creates, and edits announcements. It requires `ROLE_PUBLISHER`, and the author of a new announcement is the signed-in publisher.
- `App\Controller\Admin\Map\MapController` lists the maps, saves the map parameters, manages the map image pool with its upload form, and removes maps. The map controllers require `ROLE_CARTOGRAPHER`.
- `App\Controller\Admin\Map\MapPointController` creates, edits, and removes the points of a map.
- `App\Controller\Admin\Map\MapRouteTypeController` creates, edits, and removes the route types of a map; a removal takes the routes of the type with it.
- `App\Controller\Admin\Map\MapRouteController` creates, edits, and removes the routes of a map.
- `App\Controller\Admin\Maintenance\UploadsController` lists the uploads of every registered kind and removes them on request; a removal refused because a map uses the file reports a flash error. The maintenance controllers require `ROLE_MAINTAINER`.
- `App\Controller\Admin\AdminLoginAuditController` lists the login audit rows page by page and filters them by an IP pattern. It requires `ROLE_SUPERVISOR`.
- `App\Controller\Admin\AdminActionRunController` lists the recorded action runs page by page, newest first. It requires `ROLE_SUPERVISOR`.
- `App\Controller\Admin\Maintenance\CleanupController` shows the login audit cleanup state and dispatches the cleanup message by hand.
- `App\Controller\Account\RegistrationController` creates users, sends verification email, and verifies email links. The register action limits POST submissions and the verify action limits every request through the `#[RateLimit]` attribute.
- `App\Controller\Account\ResetPasswordController` handles reset requests, reset confirmation, token validation, and password changes. The reset request action limits POST submissions through the `#[RateLimit]` attribute.
- `App\Controller\Account\SecurityController` displays the login form and declares the logout route.
- `App\Controller\Account\ProfileController` shows account details, changes the signed-in user's password, and replaces the avatar through `App\Uploads\AvatarStorage`: a validated upload saved under a random name, after deleting the previous file.

## Entities

- `App\Entity\User` stores email, roles, password hash, verification state, the avatar filename, and the last connection metadata: `lastConnectedAt` and `lastIp`, set by `LoginAuditSubscriber`. It also holds the demo points balance `points` (default 100) that the demo cost source of the action framework charges. It implements `UserInterface` and `PasswordAuthenticatedUserInterface`.
- `App\Entity\ResetPasswordRequest` stores the selector, hashed token, expiration, and the related user.
- `App\Entity\Announcement` stores the title, content, publication date, and the author. The constructor takes the four fields, and the admin form can change the publication date through `setPublishedAt()`.
- `App\Entity\LoginAudit` stores one authentication event: the user (nullable, cleared when the account is deleted), the identifier snapshot, the client IP, the start of the User-Agent header, the type (`LoginAuditType::Login` for a form login, `LoginAuditType::Resume` for the restore of a persistent session), and the time. The constructor takes the five values; the rows are never updated.
- `App\Entity\MaintenanceRun` stores one run of a maintenance task: the task name, the trigger ("schedule" or "manual"), a result summary, and the time.
- `App\Entity\Map` stores the display name, the optional image file name and its pixel size, the zoom caps, and the creation date. The image size defines the annotation space and survives an image being unset; `getSpaceWidth()` and `getSpaceHeight()` expose it with a nominal fallback.
- `App\Entity\MapPoint` stores one pin: the title, the optional description, the position in image pixels, and the list of symbol icon names in a JSON column. The inverse collections of `Map`, `MapRouteType`, and `MapRoute` hydrate from the database and no constructor writes into them; see the dataset import section for the measured reason.
- `App\Entity\MapRouteType` stores one route type of a map: the name and the "#rrggbb" line color.
- `App\Entity\MapRoute` stores one route: the owning map, the type, the optional name shown in the popup (falling back to the type name through `getDisplayName()`), the optional description, the major flag, and the line vertices in a JSON column.
- `App\Entity\SharedUpload` stores one file a member shared: the category (`SharedUploadType`, image or text), the stored file name (unique), the original name for display, the size, the owner (nullable, cleared when the account is deleted), and the upload time. The constructor takes the six values, and `getPublicUrl()` returns the public path of the stored file.
- `App\Entity\ActionRun` stores one run of an action: the action slug, the user (nullable, cleared when the account is deleted), the subject row id (nullable, the action definition names the entity class), the submitted input as JSON, the charged cost, the result text, the time, and the callback processing time. The constructor takes the seven values, and the rows are never updated except for the callback mark.

## Forms

The form types live in `App\Form\` grouped by area: `Account`, `Action`, `Announcement`, `Field`, `Map`, `Shared`, `Support`, and `User`. The map text parsers `RoutePoints` and `Symbols` live in `App\Map` with `UxMapBuilder`.

- `RegistrationFormType` collects email, password, and terms acceptance. It maps the password to a non-mapped `plainPassword` field. The terms label renders as HTML and links to the placeholder terms page at `/docs/terms` through a router-generated URL.
- `ResetPasswordRequestFormType` collects the email address.
- `ChangePasswordFormType` collects a repeated new password. The profile page and password reset flow both use it.
- `PasswordConstraints` supplies the shared password rules for both forms.
- `AdminUserFormType` edits the email and the verified state, and offers the assignable roles in a multi select. `AdminUserFormType::assignableRoles()` lists the roles a super admin can grant, without `ROLE_USER`, which every account holds. A super admin cannot remove the own super admin role: the controller rejects the change, reloads the user, and reports it with a flash.
- `AnnouncementFormType` edits the title, the publication date, and the content.
- `AnnouncementAutocompleteField` marks an entity autocomplete over `Announcement`, searching the title and the content, served by the bundle at `/autocomplete/announcement_autocomplete_field`. `AnnouncementSearchType` wraps it in a GET form without CSRF, because a search changes nothing.
- `AdminUserAutocompleteField` is the admin counterpart over `User`, searching the email, with the `ROLE_SUPER_ADMIN` guard set on the field itself. `AdminUserSearchType` and `AdminAnnouncementSearchType` wrap the fields in GET forms; the announcement form reuses the public autocompleter, whose results are public data.
- `AvatarFormType` collects the avatar upload through the `ux-dropzone` control, with content-sniffed image validation.
- `SharedUploadFormType` collects one shared upload through the `ux-dropzone` control: a 2 MB PNG, JPEG, WebP, GIF, or text/plain file, checked by content sniffing. The storage decides the category from the sniffed content, not from the original name.
- `LoginAuditSearchType` wraps one IP text field in a GET form without CSRF, because a search changes nothing.
- The three demo action forms collect their inputs and translate in the `actions` domain: `PingFormType` one message, `MapSurveyFormType` a note and the depth choice, `SystemCheckFormType` the check scope. Every action form is one FormType per action, created with the CSRF token id `action-<slug>`, so the fragment re-render and the run validate the same token.
- `MapFormType` edits the map name, the zoom caps, and the background image chosen from the pool; the image field is unmapped because saving it also records the pixel size read from the file. A callback constraint on `maxZoom` rejects a maximum below the minimum.
- `MapImageFormType` collects the pool upload through the `ux-dropzone` control, with the same content-sniffed validation as the avatar.
- `MapPointFormType` edits a pin: title, description, x and y bounded to the map space, and the symbols as icon names parsed through `Symbols`, whose parse rule is shared with the controller write, and validated by rendering them, so an unknown icon cannot reach the public display.
- `MapRouteTypeFormType` edits the type name and the color through the native color input.
- `MapRouteFormType` edits a route: the type among the types of the map, the optional name, the description, the major flag, and the vertices as one "x, y" pair per line through `RoutePoints`, whose parse rule is shared with the controller write.
- `KeepCurrentData` supplies the `empty_data` closure for the mapped fields with non-nullable setters: a submission that a browser cannot produce (an empty required field) keeps the current value instead of crashing the request. See `docs/DECISIONS.md`.

`templates/form/fields.html.twig` is a form theme registered after the Bootstrap layout. It wraps every Symfony-rendered password field with the visibility toggle from the `password-visibility` recipe, including the one on the login form, which `LoginFormType` renders with the field names the firewall expects.

The autocomplete uses `assets/controllers.json`: the recipe entry registers the bundle Stimulus controller eagerly and autoimports the Bootstrap 5 TomSelect stylesheet. `importmap.php` maps `@symfony/ux-autocomplete` to the local vendor controller, and `symfony/stimulus-bundle` generates the controllers module from both sources at serve time.

Registration and password reset use the same password rules. In the `dev` environment, the minimum is 6 characters and the strength and compromise checks are skipped. The `test` and `prod` environments keep the strict rules.

## Repositories and services

- `UserRepository` extends Doctrine's `ServiceEntityRepository` and implements password upgrading.
- `AnnouncementRepository` extends Doctrine's `ServiceEntityRepository` and returns the announcements newest first.
- `ResetPasswordRequestRepository` uses the SymfonyCasts reset password repository trait.
- `LoginAuditRepository` lists the audit rows newest first with the optional IP pattern filter, and counts or removes the rows older than a threshold.
- `MaintenanceRunRepository` returns the latest recorded runs of a task.
- `ActionRunRepository` pages the action runs newest first for the admin list.
- `MapRepository` returns the maps newest first and finds the maps that use one of a list of image file names; the kind uses the second method to report pool owners and refuse in-use removals.
- `EmailVerifier` generates signed verification URLs and marks users as verified after validation.
- `PasswordChanger` sets a new password on an account and writes it; registration, the password reset, and the profile page share the one write path.
- `VerifiedUserChecker` rejects unverified users during authentication and session refresh.
- `App\Security\LoginAuditSubscriber` listens to `LoginSuccessEvent`, records the audit row, and updates the last connection metadata. See `docs/DECISIONS.md` for why this event keeps the table from filling up per request.
- `App\Message\LoginAuditCleanup` is the cleanup message; `App\MessageHandler\LoginAuditCleanupHandler` removes the expired rows and records the run; `App\Task\LoginAuditCleanupTask` is the scheduler entry that dispatches the message once a day. `App\Maintenance\LoginAuditRetention` holds the retention window (`app.login_audit_retention_days`): the handler and the maintenance page both ask it for the threshold, so the parameter and the arithmetic live in one place.
- `App\Uploads` holds the upload kinds: `UploadKindInterface` defines the contract and `AbstractDirectoryUploadKind` implements the directory listing and the name checks shared by the kinds, so each kind states its location, its file-name rule, and who references its files. `AvatarUploadKind` manages the avatars, `MapImageUploadKind` the map image pool, refusing a removal while a map uses the file through `UploadInUseException`, `SharedImageUploadKind` and `SharedTextUploadKind` the shared files of the members, and `AvatarStorage` owns the avatar write path: the profile page replaces an avatar through it and the avatar kind clears a removed file with its referencing account through it. `SharedUploadStorage` owns the shared file write path: `store()` moves the upload under a random hex name with the sniffed extension and records the row, `remove()` deletes the file of its uploader, `clear()` serves the two shared kinds, and `readText()` feeds the detail page. Kinds register through the `app.upload_kind` tag; the map form takes its image choices from the kind's listing, not from its own directory scan.
- `App\Map\UxMapBuilder` turns one `Map` entity into the ux-map definition of the public display: it scales the pixel space into the range `Point` accepts, renders the pin and symbol icons, escapes the popup texts, and carries the image URL and the space in the map `extra`. The design choices are in `docs/DECISIONS.md`.
- `assets/controllers/image_map_controller.js` decorates the ux-map Leaflet controller through its `ux:map:*` events: it switches the map to `L.CRS.Simple`, draws the background image, styles the pins and lines, and applies the pins, symbols, and lines filters.
- `App\Text\MarkdownRenderer` renders member-authored markdown through `league/commonmark`, with raw HTML escaped into visible text and unsafe link targets dropped; `App\Text\MarkdownExtension` exposes it as the Twig filter `app_markdown`, the only raw HTML the templates emit. The announcement detail renders its content through it. See `docs/DECISIONS.md`.

## Generic action system

`App\Action\` holds the framework; the design choices are in `docs/DECISIONS.md`.

- `App\Action\Action` is the attribute a service declares: the slug, the input and form classes, the role, the subject entity class for an attached action, the icon, the cost source id, the callback flag, and the cited rule ids. `ActionCompilerPass`, registered in `Kernel::build()`, collects the declarations, validates them, tags every action service with `app.action`, and registers `ActionRegistry` with the definitions as a plain array. The registry rebuilds the definition objects and offers `all()`, `get()`, and `forSubject()`.
- Every action service implements `App\Action\ActionContract`: the policy evaluation, the cost, the preview, and the execution. `ActionRuleInterface` is a shared rule cited by id (tag `app.action_rule`, the id in the tag attributes), `CostSourceInterface` is a wallet cited by id (tag `app.action_cost`), and `Refusal` carries a refusal reason key of the `actions` domain plus its parameters. The starter ships one rule, `map-has-points`, and one cost source, `demo-points`, a points balance on the user account.
- `ActionResolver` serves the services behind the registry, `ActionEvaluator` runs the AND composition (the subject presence rule, the shared rules, the action's own evaluation, the payment refusal, first refusal wins), and `ActionPresentation` builds the display list: the role filters discovery, a refused action carries its reason instead of its form, and an enabled action carries its form and preview. On the `/actions` page an attached action appears disabled with the reason that it needs its subject.
- `ActionRunner` executes synchronously in the request: the per-user-and-action rate limiter (`action_execution` in `config/packages/rate_limiter.yaml`), the evaluation, the charge, the execution, the run row, and, when the action opts in, the callback event `action.<slug>.callback`. A failed execution refunds the charge and records the failure. The runner carries an in-callback flag: an action executed from inside a callback is refused and the attempt is recorded, which stops every chain back into an action. The flash answers what happened; no action message rides Messenger.
- Three demo actions exercise the contract: `demo.ping` (global, member, fixed cost), `demo.map-survey` (attached to a map, cost varying with the map points and the depth, the shared rule, the callback), and `demo.system-check` (maintenance-only, free, no rule). Each carries its `Reference` page, which the popup links, and texts under its slug in `translations/actions.en.yaml`. `MapSurveyCallbackListener` marks the survey runs as callback-processed: the demo stand-in for the business processing a derived application subscribes.
- `assets/controllers/action_form_controller.js` drives the dynamic update: on every field change it debounce-submits the current values to the preview endpoint and swaps the fragment, so the form, the preview, and the cost track the input without a new package in the baseline.

## Dataset import

- `app:dataset:load` (`App\Command\DatasetLoadCommand`) loads YAML datasets into the database. Without arguments it loads `datasets/shared/` plus `datasets/<environment>/`; arguments name files or directories instead, relative to the project directory. The default mode inserts only and refuses before any write when a loaded slug already exists, naming the collisions; `--update` also applies the fields a record names on a known slug and accepts removal entries, and is the production mode; `--clear` empties every table with one statement each, then inserts, asks for confirmation interactively, requires `--force` otherwise, is exclusive with `--update`, and is refused in the prod environment. `--dry-run` reports without writing and `--batch-size` sets how many records are written between two flushes (default 100).
- `App\Dataset\DatasetLoader` runs one load inside one transaction and delegates the phases. `App\Dataset\Import\DatasetParser` reads every file once and validates the structure, the duplicate slugs, the shape of removal entries, and the field names; `App\Dataset\Import\DatasetPlanner` validates the references and returns the write order from the same pass that rejects the cycles, so a record is written after every record it references, and every structural failure happens before any write; `App\Dataset\Import\DatasetWriter` writes the records in batches, each full batch flushed and the entity manager cleared, so memory holds the parsed records and one batch. A slug new to the database inserts a row, a known slug updates the fields the record names, and rows without a slug are never touched.
- A reference `@type.slug` resolves against the current load first and against the row of an earlier load second, found by its dataset slug, so a subset of a dataset loads on its own whenever its references exist. A clear load must name every record it references, because the clear empties every table first. `App\Dataset\Definition\DatasetRecord` holds one record with typed accessors and the failure messages, `App\Dataset\Import\DatasetResolver` maps references to entities of the current batch and to reference proxies built from the row ids of earlier batches, and `App\Dataset\Definition\DatasetException` reports a failure with the file, the section, and the slug. A record written as `slug: {remove: true}` deletes the row carrying that slug in the update mode only; the insert and the clear mode skip the entry and the load reports the skipped count, and in the update mode `App\Dataset\Import\DatasetRemovalGuard` refuses the removal before any write when rows outside the dataset reference the record: a cascade would delete them or the database would refuse the delete. `App\Dataset\Import\DatasetCleaner` removes the accepted rows and empties every table for a clear load, both in the order the entity metadata derives, so children go before the rows they reference.
- Each importable entity is a dataset type in `App\Dataset\Type\`, registered through the `app.dataset_type` tag the way the upload kinds register: `UserDatasetType`, `AnnouncementDatasetType`, `MapDatasetType`, `MapPointDatasetType`, `MapRouteTypeDatasetType`, and `MapRouteDatasetType`. A type declares its section name, its fields, and the fields a new record must carry; the loader checks the record shape, and the type validates the values it knows: the user type hashes the plain `password` field, the point type validates symbol names by rendering them the way the point form does, the map type requires `imageWidth` and `imageHeight` together and `maxZoom` at or above `minZoom`, and the route type requires at least two vertices inside the map space.
- The six entities store their dataset key in the unique, nullable `dataset_slug` column. `datasets/dev/` ships the development seed, an admin and a member account, one announcement, and one demo map with a point, a route type, and a route; `datasets/prod/` is git-ignored and holds its own workflow in `datasets/prod/README.md`. The design choices are in `docs/DECISIONS.md`.

### Extending the dataset import

Adding a new importable table is the normal extension path and does not require changes to `DatasetLoader`. The usual work is:

1. Add or update the Doctrine entity and its migration/schema. An importable entity needs a unique, nullable `datasetSlug` column and the matching getter/setter, because the loader uses that key for collisions, reference resolution, updates, and removals.
2. Add one class in `src/Dataset/Type/` that implements `DatasetTypeInterface` and carries `#[AutoconfigureTag('app.dataset_type')]`. Declare the section name, the entity class, the allowed fields, and the required fields for a new record. Keep type-specific validation in that class (`DatasetRecord` provides typed accessors and `DatasetResolver` resolves `@type.slug` references).
3. Add YAML records under `datasets/` and cover the case with an integration test and a fixture.

The dataset module is generic and split by role: `src/Dataset/Definition/` holds the record, result, mode, exception, and type interface; `src/Dataset/Import/` holds the parser, planner, resolver, writer, removal guard, and cleaner; `src/Dataset/Type/` holds the types that link to the database. `DatasetLoader` orchestrates the phases. Prefer adding or adjusting a dataset type over changing the module. If a phase must change, add or update an integration test in `tests/Integration/DatasetLoaderTest.php` first.

Not every table belongs in the dataset import. User-created runtime content can stay outside it; for example `SharedUpload` has no `datasetSlug` and no dataset type. For removal entries, remember that `remove: true` is applied only in `--update` mode, and a removal is refused when rows outside the dataset still reference the target.

## Generated reference pages

- `App\Reference\Reference` is the attribute a service declares: a slug, a title, a summary, an optional group, a list of `ReferenceDetail` entries, and a list of related slugs. `ReferenceDetail` holds one labeled fact (a label, a text). The slug rule lives in `Reference::SLUG_PATTERN` and `Reference::SLUG_REQUIREMENT`, the same pattern for the validation and the route.
- `App\Reference\ReferenceCompilerPass`, registered in `Kernel::build()`, collects the pages, validates them, resolves the `%parameter%` citations, and registers `App\Reference\ReferenceRegistry` with the pages as a plain array. The registry rebuilds the page objects and offers `find()` and `grouped()`. See `docs/DECISIONS.md` for the validation rules, the two value channels, and the dot convention of slugs.
- The starter documents its own services: `login-audit-retention` on `App\Maintenance\LoginAuditRetention` and `shared-files` on `App\Uploads\SharedUploadStorage`, which also owns the `MAX_SIZE` constant the upload form enforces.

## Templates

- `templates/base.html.twig` loads the importmap, the JavaScript entrypoint, the `Navbar` component, the `FlashMessages` component, and the content container. The root element carries `lang="{{ app.request.locale }}"` and `data-bs-theme="dark"`.
- `templates/components/` holds the anonymous Twig components: `Navbar` renders the navigation with the links to the announcements, the maps, the documentation, and, for members, the shared section and the actions page, plus the account links on the right. `FlashMessages` renders every flash type as a Bootstrap alert with an icon, a dismiss button, and, for the successes, an automatic close after 5 seconds with a countdown bar, `PostLink` submits a link as a POST form with a CSRF token, `Modal` with its `Header`, `Title`, `Body`, and `Footer` sub-components renders the admin dialogs, `MaintenanceNav` renders the maintenance sub-navigation, and `ActionPopup` renders the action modal around the form fragment with the `action-form` Stimulus controller wired to the preview endpoint. `PostLink` and `Modal` come from the UX Toolkit recipes, and the flash alerts use its `closeable` Stimulus controller. The toolkit's `LogoutLink` recipe is not in use: it forwards its label through a `block()` expression, which the escaper marks unsafe, so a label holding an icon printed as visible text. The three logout links call `PostLink` directly with `logout_path()` and the `logout` CSRF token id, the same pattern the toolkit's own `button` recipe uses for labels with inline content.
- `templates/content/` groups the public content: `announcement/` holds the announcement list and detail pages; `action/` holds the discovery page, the shared `_list.html.twig` that renders the entry rows and their popups, and `_form.html.twig`, the fragment the preview endpoint re-renders: the form, the description, the preview, the cost and balance lines, or the refusal reason in place of the form; `documentation/` holds the documentation pages, named `{page}.{locale}.html.twig` (the route `/docs/{page}` tries the current locale first, then the default locale, so a page or a locale variant is added by dropping the template file; `terms.en.html.twig` is the placeholder terms page the registration checkbox links to); `map/` holds the map list and the map display page with its filter panel and its "Actions on this map" list; `reference/` holds the two generic templates of the generated pages, the grouped index and the detail page; `shared/` holds the members' shared files pages: the paginated list, the upload form, and the detail page that renders the image or the text. `templates/account/` groups the account pages and emails under `account/security/`, `account/registration/`, `account/reset_password/`, and `account/profile/`. `templates/index/` holds the landing page.
- `templates/layouts/admin.html.twig` extends the base template with the admin section navigation. The pages under `templates/admin/` extend it and fill the `admin_body` block. `templates/admin/map/` holds the map pages and the point, route type, and route form pages.
- `templates/admin/login_audit/` holds the audit list. `templates/admin/action_run/` holds the action run list, newest first. `templates/admin/maintenance/` holds the maintenance pages, which share the `MaintenanceNav` sub-navigation from `templates/components/`.
- `templates/form/fields.html.twig` holds the password field form theme.
- `config/packages/ux_pagination.yaml` selects the Bootstrap theme of `symfony/ux-pagination`; the admin lists paginate through it.
- `translations/` holds the app catalogs: `messages.en.yaml` for pages, form labels, and the remaining flash and email texts, `validators.en.yaml` for constraint messages, `security.en.yaml` for the authentication flow, from the `VerifiedUserChecker` login error to the password reset, verification, and email texts, and `actions.en.yaml` for the action framework: the texts of each action under its slug and the shared chrome, including every refusal reason. Templates and controllers render translation keys, not literal text. The generated reference pages are the exception: their metadata is plain text that renders as itself, so adding a catalog entry under the same text is optional. The three dropzone forms pass `app.dropzone.*` keys for the widget's four labels, and the map image choice passes `choice_translation_domain: false` so file names are not translated. `tests/Unit/TranslationCoverageTest.php` also scans the actions domain, and `tests/Controller/TranslatedPagesTest.php` walks the action pages.

## Icons

`ux-icons` renders the icons inline through the `ux_icon()` Twig function. The icons used by the templates are locked into `assets/icons/` with `php bin/console ux:icons:lock`, which scans the templates and imports each icon from iconify. The locked files are committed, so pages and tests render without a network connection. A new icon in a template needs the same command run once. An icon whose name comes from the `Action` attribute never appears in a template, so it needs `php bin/console ux:icons:import <name>` instead; the three demo icons arrived that way.

## Frontend assets

`importmap.php` maps Bootstrap, Leaflet, TomSelect, the Stimulus loader, and the UX controllers. `assets/app.js` loads the Stimulus bootstrap, the Sass entrypoint, and the Bootstrap JavaScript. `assets/controllers.json` registers the UX autocomplete, dropzone, and Leaflet controllers, and `assets/controllers/` holds the app controllers: `image_map_controller.js`, `action_form_controller.js`, `closeable`, `csrf_protection`, and `password_visibility`.

There is no JavaScript router or client-side translator: templates render URLs and translated texts on the server.

## Data storage

Development uses PostgreSQL through `DATABASE_URL`. Tests use SQLite through `.env.test`; the test connection enables DBAL's `EnableForeignKeys` middleware, so the SQLite database enforces the foreign keys PostgreSQL enforces. The committed migration uses PostgreSQL syntax, so it cannot build the SQLite test schema. See `SETUP.md`.

## Authentication and redirects

`config/packages/security.yaml` uses `form_login` on the `main` firewall. The login form posts to `app_login` with CSRF protection. `VerifiedUserChecker` requires `User::isVerified()` to be true, so unverified accounts cannot log in. The firewall offers persistent sessions: `remember_me` with a 7 day cookie lifetime, signed with `%kernel.secret%`, activated by the `_remember_me` checkbox on the login form. When a visitor returns with the cookie and no session, the firewall re-authenticates them from it.

`LoginAuditSubscriber` runs on every successful authentication and records what happened: see the Entities section and `docs/DECISIONS.md`.

Successful registration, email verification, login, and password change redirect to `app_index`. Logout also redirects to `app_index`. Password changes on the profile page redirect to `app_profile`.

`ProfileController` uses `#[IsGranted('ROLE_USER')]`, so anonymous visitors are sent to the login page. The `access_control` list guards `/admin` with `ROLE_ADMIN`, and every admin controller repeats the check with its own role. `config/packages/security.yaml` declares the hierarchy: `ROLE_ADMIN` is the base staff role; `ROLE_PUBLISHER`, `ROLE_CARTOGRAPHER`, and `ROLE_SUPERVISOR` inherit it for announcements, maps, the login audit, and the action runs; `ROLE_MAINTAINER` adds `ROLE_CONTRIBUTOR` to the publisher and cartographer roles for the maintenance pages; and `ROLE_SUPER_ADMIN` adds the supervisor role and opens the user section. `ROLE_CONTRIBUTOR` stays a member role and opens the shared upload form without entering `/admin`. The admin layout and the navbar hide the sections the current account cannot open.

The public auth routes rate-limit by client IP: the firewall throttles the login form through `login_throttling`, and the register, verification, and reset request actions carry the `#[RateLimit]` attribute, which consumes before the action runs and answers 429 with a `Retry-After` header once the per-IP bucket is empty. The limiters and their values live in `config/packages/rate_limiter.yaml`; see `docs/DECISIONS.md` for the choices and `docs/CONFIGURATION.md` for the values. The `action_execution` limiter of the same file serves the action runs: the runner consumes it with the key `<user id>:<action slug>` and answers with a flash refusal, because a run is a form submit that redirects, not a route that can answer 429.
