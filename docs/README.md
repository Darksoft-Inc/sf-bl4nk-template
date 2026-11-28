# Project documentation

These files hold project-specific notes for developers and agents. `AGENTS.md` remains the general rulebook for this repository. Do not duplicate its rules here.

## Start here

- `PURPOSE.md`: project scope and the reference for package decisions.
- `SETUP.md`: install the app from a fresh checkout.
- `TESTING.md`: run tests and understand the current test setup.
- `CONFIGURATION.md`: environment variables, secrets, and deployment values.
- `ARCHITECTURE.md`: routes, controllers, entities, forms, and current flows.
- `AGENT_WORKFLOW.md`: checks and limits for automated work.
- `DECISIONS.md`: current choices and open questions.
- `sessions/2026-11-23-action-framework.md`: the work log of the action framework build on the branch `feature/action-framework`, kept as a session record. The decisions it cites live in `DECISIONS.md`.

## Current status

The app has registration, email verification, login, logout, password reset, and profile pages. Every login and every restore of a persistent session lands in the login audit with the IP, and the profile page shows the last connection metadata. The profile page changes the password and uploads an avatar. The public auth routes rate-limit by client IP: the login form throttles through the firewall, and the register, verification, and reset request routes carry the `#[RateLimit]` attribute with a 429 response and a `Retry-After` header past the limit. The announcement blog shows announcements in a list and on a detail page with an autocomplete search, and the content renders through markdown. The base template renders through Twig components with locked icons. The documentation route serves pages from per-locale templates, with a welcome page and a placeholder terms page in English; the registration checkbox links to the terms page, and an application writes its real terms there. The annotated maps display publicly at `/maps` with pins, symbols, and filtered routes. An admin section behind `ROLE_ADMIN` manages users, announcements, and maps with paginated lists and autocomplete searches, and its maintenance pages list every upload, search the login audit, and run the audit cleanup by hand. The daily cleanup runs through the scheduler and records every run. The dataset import loads YAML datasets in development and production through `app:dataset:load`, keyed by a stored slug, with a development seed and a git-ignored production directory. A members-only section at `/shared` lets every member upload an image or a plain-text file, lists the files newest first, and only the uploader removes one. The generated reference section at `/reference` builds its pages from metadata declared on services, collected and validated at build time: the starter pages document the login audit retention, the shared file rules, and the three demo actions. The generic action system is built on the branch `feature/action-framework`: actions are services declared through a `#[Action]` attribute, discovered by role on `/actions` and in the context of their subject, judged by an AND composition of shared rules, charged through a cost source interface, executed synchronously with every run recorded in `action_run` and listed at `/admin/action-runs`, and texted from the `actions` translation domain. Three demo actions carry the proof and a derived application replaces them; see `docs/DECISIONS.md`. Every target feature from `PURPOSE.md` is built; the remaining items in `TODO.md` are the production values, the stable Symfony release, and the review of the action system branch. The landing page is a neutral start page.

`TODO.md` at the repository root lists the work found during the state review. Pick items from that file.
