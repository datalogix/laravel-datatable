# Queues

When exports and imports leave the request for a queue worker, what the worker needs, and how the files they write are cleaned up.

## When an export or import is queued

Exports and imports run right away, in the request, unless they are given a threshold. An export of that many rows or more, or an import of a file with that many rows or more, then goes to the queue, and a smaller one still runs at once:

```php
$builder
    ->exportable(fn ($config) => $config->async(5000))
    ->importable(fn ($config) => $config->async(1000));
```

| Where | Threshold |
| --- | --- |
| One table | `$config->async($thresholdRows)` in `exportable()`/`importable()` |
| Every table | `export.async_threshold`/`import.async_threshold` in the config |
| Keep one table in the request | `$config->async(null)`, whatever the config says |

Without a threshold, nothing needs a queue worker. "Export selected" always runs in the request: a selection is at most `max_selection` rows.

Small files stay in the request because the user gets them at once, with no worker involved; big ones go to the queue so the request doesn't run into PHP's or the web server's time limit.

## Running a queue worker

A queued export or import waits until a queue worker picks it up: with none running, it never starts. Run one as Laravel's [queue documentation](https://laravel.com/docs/queues#running-the-queue-worker) describes:

```bash
php artisan queue:work
```

The jobs run on the connection, queue and timeout set under `export.queue`/`import.queue` in the config:

| Key | Default | What it is |
| --- | --- | --- |
| `*.queue.connection` | `null` | The queue connection; `null`: the app's default one |
| `*.queue.name` | `null` | The queue; `null`: that connection's default queue |
| `*.queue.timeout` | `600` (export) / `900` (import) | Seconds a job may run |

A job sent to a queue of its own (`'name' => 'exports'`) needs a worker that listens on it: `php artisan queue:work --queue=exports,default`.

## Who the job runs as

Queued exports and imports run as the user who started them, so `->authorize()` and a query scoped to `auth()->user()` behave the same in the worker as in the request. That user is the one logged in with the guard the request uses, or else with any other guard of `auth.guards`.

The job builds the table again from the component, without the properties the page set on it: list the component properties its query needs with `->withMountState([...])` (see [Component properties in a queued job](export.md#component-properties-in-a-queued-job)).

## Following a job from the modal

While a background export or import runs, its modal shows how many rows it has done and has two buttons, both closing the modal:

- **Cancel** stops the job at its next chunk, or as it finishes. An export leaves no file; an import keeps the rows it already saved, unless it is `atomic()`.
- **Close** only stops waiting for it: the job goes on.

Each table has its own background export and import, so starting one in a second table doesn't lose the first. Reopened later, the modal shows the job as it is then; a file that expired or was pruned meanwhile is said so, instead of a download that fails.

When a job fails because the file can't be read or the user lost the permission, the modal says so; any other failure shows a generic message, and the exception goes to the log.

## What the queue needs

What runs in the background needs what the page and the queue worker can both reach.

### A shared cache

The job's status (its progress, result and whether it was cancelled) is kept in the cache: the worker writes it, and the page reads it. Set the store with `export.job_status.cache_store`/`import.job_status.cache_store`, the app's default cache otherwise.

With the `array` driver, the worker writes the status into its own memory and the page waits forever; a warning is logged when that setup is seen. With several servers, use a store they all share (redis, database...).

### A shared disk

Export files, uploaded import files and error reports are kept on a disk (`export.disk`/`import.disk`, `local` by default). When the app runs on more than one server, use one they all share: on the `local` disk, an export file stays on the server whose worker made it, and an uploaded import file on the one that received it.

### A retry window longer than the timeout

A queue connection hands a job to another worker once it has run for its `retry_after` seconds, assuming the first worker died. Set it, on the connection in `config/queue.php`, longer than the job's timeout (`export.queue.timeout` is 600 seconds, `import.queue.timeout` 900):

```php
'redis' => [
    'driver' => 'redis',
    // ...
    'retry_after' => 960,
],
```

Laravel's own `config/queue.php` sets `retry_after` to 90, and a database, redis or beanstalkd connection without it hands a job out again after 60: either way a longer job is then handed to a second worker while the first still runs. A warning is logged when a job is queued on such a connection.

### When a job is handed out twice

The second delivery leaves the first run's status and files alone while that run still reports progress. Once it hasn't for longer than `retry_after` (its worker was killed, ran out of memory...), the job is marked as failed.

With the recommended setup (a `retry_after` longer than the timeout) and the `pcntl` extension that enforces the timeout, a job whose worker died is marked as failed when it is delivered again. A failed job stays failed even if its first run goes on.

A job that runs out of its own timeout fails like any other, and its files are removed; one that had already finished (a slow finished-event listener ran into the timeout) stays finished and keeps its file. A job whose status already expired writes a new one when it goes on.

## Cleaning up files

An export or an error report is deleted once it's downloaded, and an import's upload once the import is done with it. Files left behind (an export or a report nobody downloaded, an upload whose job never ran) are deleted by `php artisan datatable:prune-files`, once they're older than the `job_status.ttl` of their export/import (3600 seconds). A file whose job still has a status is kept, however old: being written, waiting in the queue, or still offered for download. The command prints how many files it deleted.

A queued job's status, and a cancel of it, lives for `job_status.queued_ttl` (86400 seconds, a day) until the job starts, so an upload waiting in a busy queue is kept that long, and a job cancelled meanwhile still stops.

The command runs hourly through the app's scheduler on its own, as long as the scheduler runs (`php artisan schedule:run` every minute, as Laravel's [scheduling documentation](https://laravel.com/docs/scheduling#running-the-scheduler) describes). Set `prune_files.schedule` to `false` in the config to schedule it yourself.
