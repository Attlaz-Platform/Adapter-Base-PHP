# Changelog

All notable changes to `attlaz/adapter-base` are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [1.20.0] - 2026-06-26

> **Minimum PHP is now 8.4** (was 8.1). Installs on older PHP are no longer offered this
> release; all first-party consumers already run 8.4.

### Changed

- **Raised the minimum PHP version to 8.4**, aligning with `adapter-magento2` and `project-base`
  (already on 8.4) and dropping end-of-life PHP versions. Third-party dependencies were upgraded
  alongside the bump.
- **`SqlChangeDetector::readSnapshot()` now fails loudly on a missing or invalid snapshot.**
  It checks `file_get_contents()` and validates the contents with `json_validate()`, throwing a
  clear error instead of silently decoding to `null` and building an empty-data snapshot.

### Removed

- **Unreachable code in `ElasticsearchRemoteService::fetchCollection()`.** The method already
  returned early via `fetchCollectionWithScroll()`; the dead non-scroll search path below that
  `return` was removed. No behavior change.

## [1.19.0] - 2026-06-26

### Changed

- **`SSH2RemoteService::execute()` now returns an `SSHCommandResult` instead of a bare `string`.**
  The previous signature discarded the command's exit status entirely, so a command that exited
  non-zero but still printed output was indistinguishable from success. `execute()` now returns a
  `Attlaz\Adapter\Base\Model\Ssh\SSHCommandResult` value object carrying `->output` (the aggregated
  output, as before), `->exitStatus` (`int|null`; `null` when unavailable, e.g. PTY mode) and a
  `->successful()` helper. It is `Stringable`, so string concatenation/casts keep working.
  *Migration:* callers that used the return value as a string must read `->output` (or cast).
  Streaming is unchanged — live output is still delivered via the `$outputCallback`; the exit
  status is only known once the command finishes and therefore is not streamable.
- **Moved `SSHTunnelConnection` into the new `Model\Ssh` sub-namespace.**
  `Attlaz\Adapter\Base\Model\SSHTunnelConnection` → `Attlaz\Adapter\Base\Model\Ssh\SSHTunnelConnection`,
  matching the existing `Model\Sql` / `Model\Connection` convention. *Migration:* update `use`
  statements (no first-party consumers were found referencing the old path).

### Added

- **`Attlaz\Adapter\Base\Model\Ssh\SSHCommandResult`** — value object returned by
  `SSH2RemoteService::execute()` (`output`, `exitStatus`, `successful()`, `Stringable`).

### Fixed

- **`execute()` no longer corrupts non-ASCII or structured command output.** `cleanLine()`
  escaped `@`, `!` and every byte `>= 0x80` (via `addcslashes`) and rewrote literal `\n`, which
  mangled JSON payloads, e-mail addresses and UTF-8 / accented text passing through SSH. It now
  strips only ANSI colour/escape (CSI) sequences and C0 control characters (keeping
  tab/newline/carriage return), leaving printable ASCII and all UTF-8 bytes intact.

## [1.18.2] - 2026-06-09

### Added

- **Separate, higher retry ceiling for deadlocks.** `SqlRemoteService::setMaxDeadlockRetries(int)`
  (default 5) now governs deadlock / lock-wait-timeout retries independently from the
  connection-loss ceiling (`setMaxQueryRetries`, default 2). Deadlocks are cheap and common
  to retry, so they get more attempts.

### Changed

- **Deadlock retry now uses Equal Jitter backoff instead of near-instant linear waits.**
  The old backoff was `50ms × attempt + random(0,50ms)` — barely escalating and able to wait
  *less* on a later attempt. It is now an exponentially growing floor plus a random half on top
  (`min(2s, 50ms·2^attempt)` split into floor + jitter), capped at 2s, so each retry waits at
  least as long as the previous one while still de-syncing colliding transactions. The chosen
  wait is now included in the "Deadlock detected, retrying" log as `wait_ms`.

## [1.18.1] - 2026-06-05

### Fixed

- **SFTP staleness guard now covers more operations.** The idle-reconnect check ran
  only on `realpath`/`mkdir`/`filesize`/`filemtime`/`get`/`put`; `file_exists`,
  `is_dir`, `is_link` and `delete` bypassed it and could fail on a stale connection
  instead of reconnecting. They now run through the same guard.
- **SSH/SFTP auto-reconnect replays all credentials.** `login()` only stored its first
  argument, so an automatic reconnect after an idle gap could drop additional
  credentials. The full argument list is now stored and replayed.

### Removed

- Dropped the unused `$isConnected` property from `ConnectionInactiveTrait` (it was
  written on `disconnect()` but never read; connection state is derived by
  `isConnected()`).

## [1.18.0] - 2026-06-05

Connection reliability overhaul for SSH tunnels and SQL connections. This makes
high-concurrency workloads (many parallel consumers each opening short-lived
SSH/SQL connections) stop exhausting connections, and lets long-running jobs
recover transparently from dropped connections and deadlocks.

### Fixed

- **SSH tunnels are now actually closed.** `SSHTunnel::close()` was an empty stub
  while `open()` launched `ssh -f` (backgrounded, pid lost), so every opened tunnel
  leaked a live `ssh` process holding a MySQL connection. Under parallel load this
  exhausted SSH/MySQL connections and could make new connections fail entirely.
  Tunnels are now launched via `proc_open` (no `-f`, process handle retained) and
  terminated (SIGTERM → SIGKILL) on close, plus a `__destruct` safety net.
- **Idle reconnects no longer orphan the SSH tunnel.** The reconnect path closed the
  database connection but left the old tunnel running while opening a new one.
- **Connection loss is detected correctly under doctrine/dbal 4.** The previous retry
  only matched the literal message `MySQL server has gone away`, which DBAL 4 never
  produces (it throws `ConnectionLost`). As a result `fetchAll`/`fetchOne` never
  retried. Detection now keys on the DBAL exception types (and a message fallback).

### Added

- **Transparent self-healing for SQL operations.** `fetchAll`, `fetchOne`, `query`,
  `executeQuery`, `delete`, `insert`, `update`, `remove` and `quoteValue(s)` now
  reconnect and retry automatically when the connection was lost (e.g. a long-running
  job whose connection dropped while idle), backing off between attempts. If a healthy
  connection cannot be re-established, the original error is raised (no infinite retry).
  `getLastInsertId()` is intentionally **not** retried (it is per-connection and would
  return a wrong value after a reconnect).
- **Deadlock / lock-wait-timeout retry.** `DeadlockException` and
  `LockWaitTimeoutException` are retried with a short jittered backoff **without**
  reconnecting (the connection is healthy; MySQL rolled back the losing transaction).
  Note: this is safe for self-contained statements only — callers that wrap multiple
  statements in their own transaction must retry at that level.
- **Configurable idle-reconnect threshold.** `SqlRemoteService::setReconnectAfterInactivitySeconds(int)`
  controls how long a connection may sit idle before being proactively reconnected.
- **SSH tunnel resilience options.** The tunnel now waits until the local port is
  actually listening before returning, and runs with `ExitOnForwardFailure=yes` and
  `ServerAliveInterval`/`ServerAliveCountMax` so a dead remote makes `ssh` exit
  (freeing the port) instead of leaving a half-open tunnel.

### Changed

- **The SSH tunnel is kept persistent across database reconnects.** A proactive idle
  reconnect now reconnects only the MySQL connection and reuses the existing tunnel
  (reopening it only if its local port is no longer listening). This drastically
  reduces the number of `ssh` processes / SSH handshakes under load, which previously
  triggered firewall connection-rate limiting.
- **Default idle-reconnect threshold raised from 20s to 600s.** The old value was an
  unconfigurable 20 seconds, far too aggressive for long-running jobs; the reactive
  connection-loss retry remains the safety net for longer gaps.

[1.20.0]: https://bitbucket.org/attlaz/adapter-base/branches/compare/1.20.0%0D1.19.0
[1.19.0]: https://bitbucket.org/attlaz/adapter-base/branches/compare/1.19.0%0D1.18.2
[1.18.2]: https://bitbucket.org/attlaz/adapter-base/branches/compare/1.18.2%0D1.18.1
[1.18.1]: https://bitbucket.org/attlaz/adapter-base/branches/compare/1.18.1%0D1.18.0
[1.18.0]: https://bitbucket.org/attlaz/adapter-base/branches/compare/1.18.0%0D1.17.2
