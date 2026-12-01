# Nested segment rules implementation plan

Design: `docs/superpowers/specs/2026-11-27-nested-segment-rules-design.md`.

1. Add failing feature tests for nested truth tables, negative operators, invalid trees, limits, suppression and existing flat versions.
2. Implement a strict, bounded tree validator and a fixed-field/operator Query Builder compiler with a legacy normalizer.
3. Update segment controller payload/version persistence and the recursive Vue rule editor, with inline errors and depth/node limits.
4. Verify new and legacy recipient queries through segment preview and newsletter preflight.
5. Run the full backend/frontend checks, document exact results and remaining master specification gaps.
