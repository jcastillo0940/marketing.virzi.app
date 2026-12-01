# Contact attributes implementation plan

Design: `docs/superpowers/specs/2026-11-27-contact-attributes-design.md`.

1. Add failing migration/CRUD/CSV/segment tests for the new nullable contact attributes.
2. Add reversible nullable columns and model/controller validation; make exact segment filters safe for text and dates.
3. Extend CSV parsing, resumable import writes, contact directory props/form, and import preview.
4. Verify consent remains unchanged, existing CSV formats/rules still work, and new fields reach segment counts/preflight.
5. Run all backend/frontend gates; apply MySQL migration, rebuild Compose, record evidence and remaining fields in the implementation status.
