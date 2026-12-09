# Decision

Status: approved after D-012. Round 1: gate green, no findings; the only question (request-persist) was answered "keep" (D-012) and recorded in standards-feedback.md, so no rebuild was needed.

## Nits
- History::allows() resolves HistoryRules, the config Repository and Permissions through app() instead of constructor injection.
- Keen now has constructor dependencies; `new Keen()` by hand fails (resolve it from the container).
