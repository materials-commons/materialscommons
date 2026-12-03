# MaterialsCommons

A data sharing, storage and collaboration application.

## Local AI project summaries

Project summaries are disabled by default. To enable them, run Ollama within the deployment environment, pull an appropriate model, and configure 
the application environment:

```dotenv
PROJECT_SUMMARY_ENABLED=true
PROJECT_SUMMARY_ENDPOINT=http://ollama:11434/api/generate
PROJECT_SUMMARY_MODEL=your-local-model
```

Set the endpoint to the Ollama server reachable from the application (use a private, trusted network); neither the endpoint nor model has a default. 
Only enable this for an endpoint under your control: project metadata is sent to it. File contents are never sent. After changing environment settings, 
refresh the Laravel configuration cache if used.

Optional settings are `PROJECT_SUMMARY_TIMEOUT` (seconds, default 30), `PROJECT_SUMMARY_MAX_INPUT_BYTES` (65536), `PROJECT_SUMMARY_MAX_OUTPUT_BYTES` (8192), 
and `PROJECT_SUMMARY_MAX_OUTPUT_TOKENS` (512). Metadata examples are also limited per section and text field; the interface reports truncation. The 
latest successful summary is stored per project until successfully regenerated. Model output may be incomplete or inaccurate.

Run the database migrations and use an asynchronous queue connection (for example `QUEUE_CONNECTION=database`, not `sync`). Start and supervise a queue worker 
for the default queue, for example:

```bash
php artisan migrate
php artisan queue:work --timeout=180
```

Set the worker timeout above `PROJECT_SUMMARY_TIMEOUT` with room for metadata collection, and the queue connection's `retry_after` above the worker timeout. 
Restart workers after configuration or code changes. If a worker stops unexpectedly, an abandoned generation can be retried after its recovery period 
(at least one hour); the previous summary remains available.

For an optional smoke test, open an accessible representative project, request a summary, check the source links and limitations, and observe latency and 
timeout behavior. No running model is required for the automated HTTP-fake tests.
