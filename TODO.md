# TODO

Open work on the application. Pick one item at a time and mark it done only after the change is verified.

Completed items are removed from this file. Their record lives in the git history and in the docs: decisions and evidence in `docs/DECISIONS.md`, the test suite in `docs/TESTING.md`, setup in `docs/SETUP.md`, configuration values in `docs/CONFIGURATION.md`.

## P1: Configure production values

- [ ] Configure production values.
  - Set `APP_SECRET` in `.env.local` or the vault. `.env:19` is empty.
  - Configure a real `MAILER_DSN`. `.env:30` uses `null://null`.
  - Replace the default database password in `.env:52`.
  - Configure trusted hosts and proxies if the app runs behind a reverse proxy.
- [ ] Write the real terms on the `/docs/terms` page: the registration checkbox links there, and `templates/documentation/terms.en.html.twig` holds a placeholder.
- [ ] Create the production dataset values, starting with the first admin account: `datasets/prod/` is git-ignored and its README documents the workflow.

## P2: Keep the docs current

- [ ] Update the docs when authentication, setup commands, or configuration values change.

## Deferred decisions

- [ ] Route `App\Message\LoginAuditCleanup` to an async transport when a background job needs one. The handler runs inline today, as `docs/DECISIONS.md` records.
- [ ] Decide the two UX packages that still have no consumer. `symfony/ux-router` and `symfony/ux-translator` ship entry files, but no page imports them. Wire the first route or translation, or remove the package entries under the rule in `docs/PURPOSE.md`. The translator importmap entries point at `intl-messageformat` 12.2.1 while the vendor package declares `^10.5.11`, so align them when the translator is wired.
