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

Optional settings are `PROJECT_SUMMARY_CONNECT_TIMEOUT` (seconds, default 30), `PROJECT_SUMMARY_MAX_INPUT_BYTES` (65536), `PROJECT_SUMMARY_MAX_OUTPUT_BYTES` (8192), 
and `PROJECT_SUMMARY_MAX_OUTPUT_TOKENS` (512). Metadata examples are also limited per section and text field; the interface reports truncation. The 
latest successful summary is stored per project until successfully regenerated. Model output may be incomplete or inaccurate.

Run the database migrations and use an asynchronous queue connection (for example `QUEUE_CONNECTION=database`, not `sync`). Start and supervise a queue worker
for the `globus` queue, for example:

```bash
php artisan migrate
php artisan queue:work --queue=globus --timeout=0
```

The summary job has no execution or total HTTP response deadline; the connection timeout only limits establishing a connection. Streaming reads have a one-year idle limit. Other infrastructure (proxies, queue visibility or service restarts) may still interrupt work. Configure the queue connection's `retry_after` (or SQS visibility timeout) longer than the expected generation time to avoid premature redelivery; Laravel queue visibility is finite and cannot guarantee unlimited reservation. Restart workers after configuration or code changes.

The page shows the current stage and, once the model sends output, the latest output time and byte count. A long pause does not prove the job has stopped. If a worker dies or a queue message expires, an authorized user can explicitly retry; the prior job may continue consuming resources, but its result cannot replace the retry. The previous successful summary remains available.

For an optional smoke test, open an accessible representative project, request a summary, check the source links and limitations, and observe latency and 
progress updates. No running model is required for the automated HTTP-fake tests.
