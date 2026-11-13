# Queues

## Background exports and imports

Exports and imports run right away, in the request, unless `$config->async($thresholdRows)` says otherwise: then an export of that many rows or more, or an import of a file that big, goes to the queue, and a smaller one still runs at once. Without `async()` nothing needs a queue worker. "Export selected" always runs in the request: a selection is at most `max_selection` rows.

Async exports and imports run in a queued job as the user who started them (the one logged in with the guard the request uses, or else with any other guard of `auth.guards`), so `->authorize()` and a query scoped to `auth()->user()` behave the same in the worker as in the request. The job builds the table again from the component: list the component properties its query needs with `->withMountState([...])` (see [Export and import](export-import.md#setting-it-up)). When one fails because the file can't be read or the user lost the permission, the modal says so; any other failure shows a generic message (the exception goes to the log).

The queued jobs run on the connection, queue and timeout set under `export.queue`/`import.queue` in the config.

While a background export or import runs, its modal shows how many rows it has done and has two buttons, both closing the modal: **Cancel** stops the job at its next chunk, or as it finishes (an export leaves no file; an import keeps the rows it already saved, unless it is `atomic()`), and **Close** only stops waiting for it. Each table has its own background export and import, so starting one in a second table doesn't lose the first. Reopened later, the modal shows the job as it is then: a file that expired or was pruned meanwhile is said so, instead of a download that fails.

## What the queue needs

What runs in the background needs what the page and the queue worker can both reach:

- **A shared cache** for the job status (`export.job_status.cache_store`/`import.job_status.cache_store`, the app's default cache otherwise). With the `array` driver the worker writes the status into its own memory and the page waits forever; a warning is logged when that setup is seen.
- **A shared disk** (`export.disk`/`import.disk`) when the app runs on more than one server: on the `local` disk, an export file stays on the server whose worker made it, and an uploaded import file on the one that received it.
- **A `retry_after` longer than the job's timeout** on the queue connection (`export.queue.timeout` is 600 seconds, `import.queue.timeout` 900). Laravel's own `config/queue.php` sets `retry_after` to 90, and a database, redis or beanstalkd connection without it hands a job out again after 60: either way a longer job is then handed to a second worker while the first still runs. A warning is logged when a job is queued on such a connection.

The second delivery leaves the first run's status and files alone while that run still reports progress; once it hasn't for longer than `retry_after` (its worker was killed, ran out of memory...), the job is marked as failed. With the recommended setup (a `retry_after` longer than the timeout) and the `pcntl` extension that enforces the timeout, a job whose worker died is marked as failed when it is delivered again; a failed job stays failed even if its first run goes on. A job that runs out of its own timeout fails like any other, and its files are removed; one that had already finished (a slow finished-event listener ran into the timeout) stays finished and keeps its file. A job whose status already expired writes a new one when it goes on.

## Cleaning up files

Files nobody downloaded are deleted by `php artisan datatable:prune-files`, once they're older than the `job_status.ttl` of their export/import — except a file whose job still has a status (being written, waiting in the queue, or still offered for download). It prints how many files it deleted. A queued job's status, and a cancel of it, lives for `job_status.queued_ttl` (a day) until the job starts, so an upload waiting in a busy queue is kept that long, and a job cancelled meanwhile still stops. It runs hourly through the app's scheduler on its own; set `prune_files.schedule` to `false` in the config to schedule it yourself.
