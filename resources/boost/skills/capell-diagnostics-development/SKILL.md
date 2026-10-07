---
name: capell-diagnostics-development
description: Operational diagnostics for cache, config, migrations, packages, queues, permissions, and setup health. Use when editing Capell Diagnostics diagnostics, health checks, or dashboard reports.
---

# Capell Diagnostics

Operational diagnostics for cache, config, migrations, packages, queues, permissions, and setup health.

## Look

- `packages/diagnostics/src`
- `packages/diagnostics/docs`
- `packages/diagnostics/README.md`

## Rules

- Diagnostics should observe and report; avoid hidden mutations.
- Keep health builders in Actions/Data for easy testing.
- Permission and setup dashboard reports must be explicit about risk level.
- Verify customisations in the consuming application's test suite.
