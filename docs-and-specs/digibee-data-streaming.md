# Digibee Data Streaming — reading executions and logs without a person's session

Status: **draft for decision; the format is measured, the scope is not decided** · revision 1 · 2026-12-03

Every read iSol makes of Digibee's executions and logs today goes through
"Sessão Digibee": a person's 24-hour web session that an admin sends from their
own browser through a bookmarklet, about once a day. "Logs Digibee"
(`/digibee-logs`), the iSol `/mcp` log tools and the Split Fiscal sync all stop
when it lapses, and while it is held the server reads with that person's whole
role, production deletes included.

There is no read-only credential to replace it. Re-checked on 2026-12-03:

- a **digibeectl token** cannot be granted `LOG:READ`, `MESSAGE:READ` or
  `EXPORT:READ`, the three permissions the Monitor routes need (the token
  screen lists only `CONFIGURATION`, `DEPLOYMENT`, `LICENSE`, `METRIC`,
  `PIPELINE`, `PROJECT` and `USER`), and digibeectl has no logs verb;
- the **Digibee APIs** credential (beta) covers the Pipeline Metrics API only:
  Prometheus counters, no executions and no log lines;
- no public API reads executions. Digibee's own documentation assistant says so,
  after first claiming a token can carry `LOG:READ`, which the token screen
  contradicts.

What does exist is **Data Streaming** (Settings → Data streaming,
`data-streaming-manager` role), which PUSHES logs and completed executions to
Datadog, Splunk or New Relic. Its Splunk option takes a full Endpoint URL and a
token we choose, so it can point at iSol. Nothing about what it sends is
documented, so a capture was run first (§1). This spec is written from what it
measured.

---

## 1. What the capture measured

The capture (`POST /services/collector`, `CaptureDigibeeStreamBatch`, see
`.claude/rules/digibee-knowledge-base.md`) ran on 2026-12-03 from 18:52 to
19:46 UTC, a weekday afternoon. It wrote 1,330 batches (112,411 records,
events from 18:49 to 18:54) before reaching its 200 MB cap at about 18:54, then
kept acknowledging without writing. nginx counted every request, so the rate is
known for the whole run.

### 1.1 The protocol

| | measured |
|---|---|
| sender | `OpenTelemetry Collector Contrib/0.129.0` (the Splunk HEC exporter) |
| source addresses | `35.247.227.78`, `35.247.216.7`, `34.95.174.16` (Google Cloud, São Paulo). Three collector replicas; whether the addresses are fixed is not documented |
| request | `POST <Endpoint URL>` exactly as configured (no `/event` or `/raw` suffix), `Authorization: Splunk <token>`, `Content-Type: application/json`, `Content-Encoding: gzip` |
| body | HEC events back to back (`{…}{…}`), never an array. Each one has `time` (epoch seconds, float), `host` (`"digibee"`), `event` (the record) and `fields` (`service.name`, `otel.log.severity.text`, `otel.log.severity.number`) |
| batch | p50 24 records, p90 231, max 1,435. Gzipped p50 6.9 KB, max 87 KB; inflated p50 73 KB, max 1.3 MB |
| mixing | a batch may hold one kind or both: 575 executions only, 500 logs only, 255 both |
| order | not ordered by time within a batch (4,218 inversions) |
| delivery delay | from event time to arrival, p50 23 s, p90 78 s, max 238 s (the first minutes include a backlog from before the stream existed) |
| duplicates | none seen (0 repeated log `uuid`, 0 repeated execution `pipelineKey`). The exporter retries 5xx and 429, so duplicates must still be expected |
| health check | none. No `GET` ever arrived |
| a refusal | a `401` is not retried: those batches are lost |

### 1.2 Two kinds of record, told apart by `fields."service.name"`

**`completed-executions`**: one record per finished execution, with both
payloads.

| key | example / note |
|---|---|
| `pipelineKey` | the execution's id (uuid), the same key the Monitor and the log lines use |
| `pipelineName`, `pipeline_version` | `evt-send-preco-vtex`, `1.1`: the name WITHOUT a version |
| `environment_name` | `prod` or `test` (10,635 and 2) |
| `pipeline_source` | `event`, `http`, `rest`, `scheduler` |
| `messageType`, `error_code`, `status` | `response` or `error`; `error_code` 0; `status` always empty. 1 error in 10,637 |
| `elapsed_time`, `request_timestamp`, `response_timestamp`, `messageTimestamp` | milliseconds and epoch milliseconds |
| `request`, `response` | the payloads as parsed JSON, not strings. HTTP-triggered executions carry the caller's whole request: headers (`Authorization`, `X-Consumer-*`), `absoluteURI` with its query string, and body |
| `request_size_bytes`, `response_size_bytes` | p50 156 / 27, p99 ~6 KB, max 749 KB / 202 KB |
| truncation | 34 executions carry `"@@DGB_TRUNCATED@@"` in place of a payload; the smallest was ~33 KB. Above roughly 32 KB the payload is not sent whole |
| `jwt`, `jwt_user`, `pipeline_debug`, `pipeline_replica_name`, `image_tag` | always empty |

**`pipeline-logs`**: one record per log line.

| key | example / note |
|---|---|
| `uuid` | the line's own id |
| `pipelineKey` | the execution it belongs to; empty on platform lines |
| `pipeline_name` | `evt-send-preco-vtex`, the clean name (also `pipeline.name`). `pipelineName` carries the version (`evt-send-preco-vtex-v1.1`) |
| `logmessage`, `level`, `@timestamp` | the text, `INFO`/`WARN`/`ERROR`, an ISO time |
| `application` | `pipeline-engine` (75%) or `pipeline-trigger` (25%) |
| environment | **absent**. A log line says nothing about `prod` or `test`; only its execution does |

What the lines are, by count and by bytes:

| class | lines | bytes |
|---|---|---|
| Log connector lines a pipeline author wrote (`LogConnector: …`) | 26% | 46% |
| the trigger's `Event hop [hash = …]` lines (no pipeline, no key) | 25% | 19% |
| engine boilerplate (`Invoking pipeline…`, `Processing pipeline. messageType=…`) | 25% | 17% |
| engine HTTP call lines (`Calling URL …`, `URL …`) | 24% | 19% |

### 1.3 Volume

At a weekday afternoon's rate, sustained over the 54 minutes nginx counted
(~400 batches a minute throughout):

| | per minute | per day, if sustained |
|---|---|---|
| executions | ~3,760 | ~5.4 M |
| log lines | ~32,000 | ~46 M |
| inflated JSON | ~35–50 MB | ~50–70 GB |
| on the wire (gzip) | ~3 MB | ~4 GB |

Two pipelines are 55% of all executions: `evt-send-preco-vtex` (~1,340 a
minute) and `evt-send-estoque-vtex` (~740). Nights and weekends are surely
lower, but nothing measured how much. **Storing everything is out of the
question** on a droplet shared with two other apps. What is kept has to be
decided at ingestion (§3).

The five Split Fiscal pipelines had no executions in the captured minutes.
They are rare, which makes them cheap to keep whole.

### 1.4 What went wrong, and what it teaches

- **A credential in a URL got past the redactor.** One consumer's `?apikey=…`
  was echoed in `absoluteURI` by two pipelines (`api-consulta-cliente-vtext-bq`,
  `webhook-pedido-vtex`), and `LogRedactor` only matched credentials behind a
  JSON key. Fixed the same day, for every reader that uses it: reports, `/mcp`,
  Split Fiscal, with a migration that re-redacts the stored Split Fiscal rows.
  The capture files hold that key and must be deleted on the server.
- **The token stopped matching at 19:28 UTC, from Digibee's side.** For about a
  minute some batches were accepted and some refused. That is what a new
  configuration reaching three replicas one by one looks like; a change on our
  side would have flipped every request at once. Pasting the token again did
  not bring it back. Until it is understood, the ingestion must notice SILENCE,
  not only refusals (§3.6), and a refusal must log a fingerprint of what it
  received (§3.1).
- **The stream's status stayed `down` throughout**, including while every batch
  was answered 200. It cannot be trusted as a health signal for a self-hosted
  receiver.

---

## 2. What this changes in the plan

The stream can feed iSol with **no person's session and no admin's daily
click**, and with a credential that can only send data to us. But it is a
firehose of ~5 M executions a day, the ingestion is forward-only (no backfill),
and the compatibility is undocumented: Digibee documents "Splunk", not "any HEC
receiver".

So it should **replace the session where the reads are known in advance**
(Split Fiscal, pipelines someone chose to watch, errors anywhere, counts
everywhere). It should not replace ad-hoc search across every pipeline, which
would mean storing the firehose. That stays on the session until a decision
(§5) says otherwise.

---

## 3. Design

### 3.1 The endpoint (the capture, hardened)

- Same route and HEC answers as the capture: `POST /services/collector`, outside
  the `web` group, `{"text":"Success","code":0}`, `401 {"code":4}`. It stays off
  until the token is set (an encrypted env variable).
- **A refusal logs a fingerprint**: the length and the first 8 hex characters of
  the SHA-256 of the received token and of the expected one. That is enough to
  tell "wrong token", "trailing space" or "masked value" apart without logging a
  secret. It logs at most once a minute: the 19:28 incident produced ~400
  warning lines a minute.
- nginx may restrict the route to the three source addresses once Digibee
  confirms they are fixed.
- The request answers after the batch is filtered, redacted and inserted
  (§3.2–3.4). At ~7 requests a second, with filtering happening BEFORE
  redaction (so most records are discarded unread), that fits in php-fpm.
  If it ever does not, the fallback is to append the inflated batch to a spool
  file and ingest it from a queued job. A queued job must not carry the payload
  itself, because the `jobs` table would then hold unredacted data.

### 3.2 What is kept: configuration, decided per record

`config/digibee_stream.php`, read for each record in this order:

1. **Watched pipelines** (a list; Split Fiscal's five to start): the execution
   with both payloads, and its log lines.
2. **Errors in any pipeline**: an execution with `messageType` = `error` or
   `error_code` ≠ 0, with its payloads, and the WARN/ERROR lines of any
   pipeline.
3. **Every other execution**: nothing stored, only counted (§3.4).
4. Log lines of an unwatched pipeline: dropped, unless rule 2 keeps them.
   Within a watched pipeline, the trigger's `Event hop` lines and the engine
   boilerplate are dropped always. That is half of all lines, and they carry
   nothing a reader can act on.
5. `environment_name` = `test`: kept only for watched pipelines.

### 3.3 Tables

Both are **partitioned by day** on their time column, so that retention is
dropping a partition, not deleting millions of rows. Partitioning needs
`DB::statement` in the migration; that is the one raw SQL this spec asks for,
and the reason is written in the migration.

`digibee_stream_executions`:
`pipeline_key` (uuid), `pipeline`, `pipeline_version`, `environment`, `source`,
`message_type`, `error_code`, `elapsed_ms`, `started_at`, `finished_at`,
`request_bytes`, `response_bytes`, `request` (jsonb, redacted, nullable),
`response` (jsonb, redacted, nullable), `truncated` (bool), `received_at`.
Unique (`pipeline_key`, `started_at`) for idempotent inserts. A partitioned
table's unique key must include the partition column.

`digibee_stream_log_lines`:
`uuid`, `pipeline_key` (nullable), `pipeline`, `level`, `message` (text,
redacted), `logged_at`, `received_at`. Unique (`uuid`, `logged_at`).

Inserts are `insertOrIgnore` in one statement per batch and table, which
absorbs a retried batch.

### 3.4 Counts for everything

`digibee_stream_minutes`: (`minute`, `pipeline`, `environment`) → executions,
errors, the sum and the maximum of `elapsed_ms`, upserted per batch with
increments. About 50 pipelines × 1,440 minutes is ~72 k rows a day, which is
cheap. That gives a volume and error chart for every pipeline with no session,
and the "is the stream alive" signal (§3.6).

### 3.5 Search

Postgres full-text search with the built-in `simple` configuration, with no
extension (`pgvector` already turned out to be missing on this server, and
`pg_trgm` is unverified). An order id, SKU or CNPJ is one token, which is
exactly what `simple` matches: one `tsvector` column per table, over `message`,
and over the payloads' text for executions, with a GIN index. Substring search
(`LIKE '%…%'`) is out of scope unless `pg_trgm` is confirmed on the droplet.

### 3.6 Noticing silence

Each batch updates "last batch received at". A scheduled check (every 5
minutes) e-mails the admins, at most once per outage, through the same
`session_alert_to` setting as today, when no batch arrived for 15 minutes
between 07:00 and 22:00, or when every request in the last 5 minutes was
refused. The stream fails by going quiet (a 401 is dropped, never retried), so
silence is the failure that has to be visible.

### 3.7 Retention

A daily command creates the next days' partitions and drops those older than
`retention_days` (10, Digibee's own production retention, unless decided
otherwise). It is scheduled AND run after `up` in the deploy, like
`documentation:search-warm`, so a fresh deploy never lacks today's partition.

### 3.8 Consumers

- **Split Fiscal** reads `digibee_stream_executions` instead of calling the
  Monitor. `ExecutionReading` stays the one derivation. Only the source of
  `request`/`response` changes: here they arrive as parsed JSON, where the
  Monitor sent strings. With that, Split Fiscal no longer needs the session.
- **"Logs Digibee"** gains a source: for a watched pipeline, or for an error,
  the answer comes from the tables, with no session. For anything else, the
  screen keeps today's session search and says so.
- **The `/mcp` log tools** follow the same split.

---

## 4. Rollout

1. Delete the capture files on the server (they hold a consumer's API key), and
   ask Digibee support about two things: why the token stopped matching at
   19:28 UTC on 2026-12-03, and whether the three source addresses are fixed.
2. Endpoint with the fingerprint, the filter, the tables, the minutes, the
   silence alert and retention. Run it for one week with Split Fiscal's five
   pipelines watched and errors kept, and compare its counts with the Monitor's.
3. Move Split Fiscal to the tables. After that, the session is needed only for
   ad-hoc search.

## 5. Decisions needed

1. **Scope.** Keep what §3.2 proposes (watched pipelines + errors + counts,
   session kept for ad-hoc search), or store every execution's metadata without
   payloads (~5 M rows a day, roughly 1–1.5 GB a day before indexes) so that
   any pipeline can be listed without the session.
2. **Retention.** 10 days, as Digibee keeps, or longer for the watched
   pipelines. Longer is the one thing the stream can offer that the Monitor
   cannot.
3. **Which pipelines are watched** beyond Split Fiscal's five.

## 6. Not in scope

Backfill (the stream only sends what happens after it is created), re-executing
an execution (that is a Monitor action), and the metrics stream (Pipeline
Metrics API, a different product).
