# Project documentation

These files hold project-specific notes for developers and AI agents. `AGENTS.md` at the repository root holds the general rules. Do not duplicate its rules here.

## Start here

- `PURPOSE.md`: project scope and the reference for package decisions.
- `SETUP.md`: install the app from a fresh checkout.
- `TESTING.md`: run tests and understand the test setup.
- `CONFIGURATION.md`: environment variables, secrets, and deployment values.
- `ARCHITECTURE.md`: routes, controllers, entities, forms, services, and templates.
- `AGENT_WORKFLOW.md`: checks and limits for automated work.
- `DECISIONS.md`: current choices, the reasons, and open questions.
- `sessions/2026-11-23-action-framework.md`: the work log of the action framework build on the branch `feature/action-framework`, kept as a session record. The decisions it cites live in `DECISIONS.md`.

## Status

The baseline features are built: accounts, login audit, announcements, documentation pages, annotated maps, shared uploads, role-guarded admin sections, scheduled maintenance, generated reference pages, and the dataset import. The generic action system adds a members-facing `/actions` page, actions attached to a subject, a popup with a form and a live preview, synchronous execution with a recorded run and an admin list, and a shared rule and cost source interface. `README.md` lists the features and the quick start; `TODO.md` lists the remaining work.
