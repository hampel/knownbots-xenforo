# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## What this is, and what is documented elsewhere

The **Known Bots** XenForo add-on (`Hampel/KnownBots`) — its own git repository, checked out at
`src/addons/Hampel/KnownBots` inside a XenForo install.

Read the install root's `AGENTS.md` for everything install-wide: `cmd.php` signatures, the
`_output/` ⇄ database import boundary, the version bump that opens a cycle of new work, the
`xf-dev:export` prohibition, and the `.agents/skills/` files that are not auto-registered. None of
that is repeated here.

- `README.md` is customer-facing: every option, every CLI command with worked examples, and the
  privacy statement covering what the add-on sends to the author's API. Change it when behaviour
  visible to a site owner changes.
- `CHANGELOG.md` is hand-maintained, one section per release.
- `BOTS.md` is **generated**, not written, and since 2026-10-14 is **not shipped in the release
  zip** — `build.json` removes it, so it is documentation for anyone reading the repository and
  nothing more. The *Known Bots markdown* admin tool renders the current bot list as markdown for
  pasting in. That is an admin control panel route
  (`admin.php?tools/hampel-knownbots-md`, `XF\Admin\Controller\Tools::actionHampelKnownBotsMd`),
  not a path in this repository. Do not hand-edit the file. Three traps if you regenerate it: the
  entry count is the number of **distinct robot keys in `maps`**, not any count the payload
  reports; the order is by map needle, not by key; and the header date is the payload's own
  `built`, rendered in the admin's timezone, not the day you ran the tool.

## Commands

```bash
composer install                              # vendor/ is gitignored; required before tests
vendor/bin/phpunit
vendor/bin/phpunit --testsuite Unit           # or Feature
vendor/bin/phpunit --filter RobotTest
composer analyse                              # PHPStan, level 8; clean as of 6.3.2a1
vendor/bin/xenforo-phpstan generate --check  # read-only: is the forum's generated set current?
composer generate                             # after a XenForo upgrade or a class extension changes
```

**`composer generate` writes the forum's shared set** under `internal_data/phpstan/`, which every
add-on on the install that uses the package reads. Run it only for the two reasons above, and only
from a package version at least as new as the one that wrote the set: an older one writes an older
format back over it and breaks every adopter that has moved on.

PHPStan comes from `hampel/xenforo-phpstan`. Run it from this directory with this add-on's own
`vendor/bin/phpstan`; from anywhere else the test framework's symbols load from the wrong tree and
the count means nothing. `crates.neon` makes entity columns, options and route parameters magic,
which silences a mistyped column as readily as a correct one. Each `ignoreErrors` entry carries its
reason: the XenForo 2.2 SwiftMailer branch, which goes when the 2.2 floor does, and a test that
guards a constant against future edits. **The analysis needs
`Hampel/Seeder` 1.0.0b13 or later installed beside this add-on**, because `scanFiles` names
Seeder's Faker class for `Seed/` and `Factory/` and `stubFiles` names Seeder's Faker stub, and a
file that is missing stops the run. b12's stub must not be used: its untyped arrays are
non-ignorable errors at level 6 and above. **A new container key goes into the `xenforo:` map in `phpstan.neon`** in the same commit as
its closure: the map is a claim PHPStan cannot check, and a key left out reads as `mixed`. Level 8 is deliberate; the reason is beside `level:` in `phpstan.neon`.

**Types in shipped code are PHPDoc, never native declarations**, by Simon's decision of 2026-10-21.
The add-on supports PHP 7.4 and XenForo 2.2, and a native parameter type on an override of an
untyped core method is fatal. A docblock costs nothing at runtime and a wrong native type is an
error on a customer's forum. The tests run only on PHP 8.3 or later, so they use native types.
The add-on's own repository and services are named by `::class`; its entity is not, because
2.2's `finder()` rejects an entity class name.

`cmd.php` resolves the install from its own location rather than the working directory, so XF
commands run unchanged from the add-on root — four levels down from the install root, the same
relative path `build.json` uses:

```bash
php ../../../../cmd.php xf-dev:import --addon=Hampel/KnownBots
php ../../../../cmd.php known-bots:test "Mozilla/5.0 (compatible; AhrefsBot/7.0; +http://ahrefs.com/robot/)"
```

Classes in `Cli/Command/` are discovered automatically by XF; all are named `known-bots:*`
(`fetch`, `load`, `reprocess`, `test`, `check-token`, `send`, `email`, `parse`, `import`, and the
self-check pair `config` and `validate`). All but the last two duplicate the logic of a cron method
or admin action so it can be run by hand or from a system cron — a change to one usually needs the
same change in the other. See `README.md` for options.

## Self-checks, and why they set the PHP floor

`known-bots:config` prints every setting and where it comes from; `known-bots:validate` exercises
the real thing. The `xenforo-addon-validate` skill is the authority on the pattern, the exit
contract and how to test it, and `README.md` documents both commands for a site owner. What is
specific to this add-on:

- **It earns the pair on all three of the skill's counts.** Two opaque credentials (the licence
  validation token a customer enters and the API token the add-on writes back), three cron entries
  doing unattended work, and state spread across the options page, `config.php`,
  `internal_data/knownbots.json` and the code cache. Nothing in the admin control panel puts that
  on one screen.
- **`Cli/RendersReport.php` is `Hampel/Monolog`'s file, verbatim apart from the namespace.** Do not
  improve the copy here - fix Monolog's and take it again, which is the whole reason it is copied
  rather than written. `tests/Feature/CommandsTest.php` is the test its own comments refer to.
- **That copy is why `addon.json` requires PHP 7.4**, which is above XenForo 2.2's own floor of
  7.0. The trait uses a typed static property and eight `void` return types. Decided by Simon on
  2026-10-13, following `Hampel/Monolog`, which declares exactly XenForo 2.2.0+ with PHP 7.4+ and
  is the add-on that supplies this one's logging. The cost is real and was accepted knowingly: a
  2.2 forum on PHP 7.3 or older can no longer install the add-on, and 6.2.0 - the release that
  restored 2.2 support eleven days earlier - stays as the last one that runs there.
- **`Config::CRON_ENTRIES` is a hard-coded list of the three entries**, because both commands
  report an entry that has gone missing and a list read from the forum cannot say that something is
  absent. `tests/Unit/CronEntriesTest.php` keeps it in step with `_output/cron_entries/`.
- **The checks live in `Check/HealthCheck.php`, and `validate` only renders them.** Each public
  method returns `[outcome, label, detail]` rows. `Listener::adminApiValidate()` declares them to
  the Admin API's validate endpoint, which runs the ones marked `api` and returns outcomes only.
  All are marked except `apiToken()`, which reaches the API and can write to the error log. A new
  check is declared in the same commit that adds it; `tests/Unit/ValidateDeclarationTest.php`
  fails until it is.
- **`validate` checks the API token without revalidating.** Revalidation writes a new token into
  the option value, and a command that reports on the configuration must not change it.
  `known-bots:check-token --revalidate` is the command that repairs a token.
- **The definitions-are-stale warning is set at two years, deliberately generously.** The API
  publishes a new payload rarely - production's payload was built in October 2025 and was still
  the newest a year later - so a threshold of weeks or months would warn on every healthy forum,
  and an alert that always fires is one nobody reads.

## Architecture

### Bot data: three stages, and detection reads only the last

1. **The API** (`https://knownbots.hampel.io/api/v3/bots`) — `Api/KnownBots.php`, conditional on
   `If-Modified-Since` from the `last-checked` simple-cache value unless forced.
2. **`internal_data/knownbots.json`** — the canonical payload written to the abstracted filesystem
   (`internal-data://knownbots.json`).
3. **`internal_data/code_cache/known_bots/{maps,bots,complex,ignored,browsers}.php`** — the JSON
   exploded into five `var_export`ed PHP files, read back with `include` so opcache holds them.
   `Cache/CodeCache.php` bypasses Flysystem on read for exactly that reason.

**Editing the JSON changes nothing on its own.** `known-bots:load` (or `SubContainer\Api::updateBots()`)
must rebuild the code cache before detection sees it.

The payload shape is pinned: `SubContainer\Api::isValid()` requires `version === 3` and the six keys,
and type-checks every element. Any change to what the API returns is a change here and a version bump
in the payload.

### Detection: `XF/Data/Robot.php`

Extends core `XF:Robot` and runs on **every guest page view**, which is why the ordering in
`userAgentMatchesRobot()` is deliberate and cheap-first:

1. simple substring match against `maps` (lowercased needles) → bot
2. regex match against `complex` → bot
3. logged-in visitor → stop (members are not bots, and this is the hot path)
4. "store user agents" option off → stop (nothing downstream would use the answer)
5. matches an `ignored` regex → stop, do not store
6. matches a `browsers` regex → a real browser, stop
7. otherwise unknown — store it for later analysis and sending

Step 6 works by subtraction: every browser regex is stripped from the string and what remains must be
empty. `getRobotUserAgents()` and `getRobotList()` fall back to the core lists when the cache is empty,
so a broken cache degrades to stock XenForo rather than detecting nothing.

`reprocessUserAgents()` re-runs stored agents against fresh definitions, promoting unknowns to bots and
deleting anything now recognised as ignored or a browser.

### Sub-containers

`Listener::appSetup` (on the `app_setup` event) registers three, reachable as `$this->app['knownbots.api']`
or `\XF::app()->container('knownbots.cache')`:

| Key | Class | Notes |
|---|---|---|
| `knownbots.log` | `SubContainer/Log.php` | PSR-3 shim over the optional Monolog Logging Service add-on, asking it for a channel through `channel()` (its 5.x) or `newChannel()` (4.x), whichever it has. **Silently a no-op when that add-on is absent** — it resolves to a `NullLogger`, so callers never null-check and must never rely on it for user-visible feedback. |
| `knownbots.cache` | `SubContainer/Cache.php` | Wraps `CodeCache` (bot data) and `SimpleCache` (`last-checked`). |
| `knownbots.api` | `SubContainer/Api.php` | The orchestration layer: fetch → validate → store → rebuild cache → reprocess. |

`SubContainer\Api` also honours two `src/config.php` overrides, commented out there by default:
`$config['knownBotsApi']` points at a local API **and flips the HTTP client from untrusted to
trusted** so localhost is reachable; `$config['knownBotsDomain']` fakes the board URL for license
validation. Neither belongs in production.

### Errors: a failure that can pass waits three days, and one that cannot is reported at once

`Exception/KnownBotsException` → `Request` / `Server` / `Customer` / `Response` → `Unauthorized` (a
subclass of `Customer`). `Api/KnownBots.php` throws; every caller catches.

**`isTransient()` on the exception says whether the failure can pass by itself.** True for a 5xx,
a 429, cURL errors 6, 7, 28, 52 and 56 (DNS, connect, timeout, empty reply, reset), and the
untrusted reader's `not requestable (dns)`. False for everything else: any other 4xx, a TLS or
certificate failure, a private address, and a `ResponseException`, which is a 200 whose body is not
JSON - a proxy or captive page answering for the API. Until 6.3.3 that read as "no updates" on
every fetch, indefinitely.

**`Api\Failures` records when each path started failing**, `fetch` and `send` apart, in the simple
cache beside `last-checked`. `SubContainer\Api::contacting()` starts the clock on a failure and
stops it on any answer, a 304 included. `shouldReport()` is true for a failure that is not
transient, or for one whose path has been failing for `GRACE_DAYS` (3, by Simon's decision of
2026-11-29: three daily runs in a row). Simon's rule is that a fault which will not resolve by
itself fails loudly.

- **The fetch cron, `known-bots:fetch` and `UserAgentSender::error()`** log a warning when
  `shouldReport()` is false, and otherwise log an error and `\XF::logException()`, prefixed with
  `note()` when a transient failure is reported only because it lasted.
- **`ApiTokenChecker` never writes the error log for a transient failure**, because a person or
  the Admin API reads its answer; `apiWasUnavailable()` says so, and `validate` warns rather than
  suggesting a revalidation that cannot help. A lasting send failure is reported by the send cron.
- **`known-bots:validate` reports both clocks** as `fetch contact` and `send contact`: warn while
  failing, fail once past `GRACE_DAYS`. Read from the cache, so nothing is sent.
- **`UnauthorizedException` (401) means revalidate.** `Service/ApiTokenChecker` and
  `Service/UserAgentSender` implement the same three-step dance: try, revalidate on 401, retry once;
  on the second failure everything is an error.

Revalidation writes the new API token back into the option value via `SubContainer\Api::updateApiToken()`
→ `Option\SendUserAgents::set()`. **The API token lives inside the `knownbotsSendUserAgents` option**,
alongside the license validation token the customer entered.

### Options

Never read `\XF::options()` directly — each option has a static wrapper in `Option/` (`isEnabled()`,
`daysUntilPurge()`, `apiToken()`, …) and those are what the rest of the code calls. The API setup
option uses a custom template flow: `XF/Admin/Controller/Option.php` adds `knownbotsApiSetup` /
`knownbotsApiConfigure` actions, gated by `assertKnownbotsApiOption()` checking
`edit_format_params === 'option_template_knownBotsApiToken'`.

### Storage

`xf_knownbots_agent`, primary key `user_agent` as `varbinary(512)`. `Repository/Agent::addUserAgent()`
is hand-written SQL, not the entity, and returns **0 = skipped, 1 = inserted, 2 = updated** — callers
branch on that number. `last_updated` is always truncated to `mktime(0, 0, 0)`, so a user agent seen a
thousand times in a day causes one write; the same truncation is enforced in `Entity/Agent::_preSave()`.
Agents are marked `sent = 1` at the end of `Cron\SendAgents::send()`, and of the send command and
admin tool; a failed API send aborts before that point, while an e-mail failure is not checked.
**`markUserAgentsSent()` takes the list that was sent and marks those rows by key**, never every
unsent row: an agent stored while the request was in flight is unsent and was not in it. Until
6.3.2 it was one blanket update, and such an agent was marked sent and never went.

### Cron

Three entries in `_output/cron_entries/`, two of which (`FetchBots`, `SendAgents::send`) have their
run times **randomised by `Setup.php` on every install and upgrade** — so customer sites do not all hit
the API in the same minute. Do not "fix" the times in the JSON; they are seeds.

## Seeding stored user agents

**`Seed/AgentSeeder.php` fills `xf_knownbots_agent` through `Hampel/Seeder`, at whatever scale a
check needs** — the reprocessing after a fetch, the purge cron and the send cron all scale with
the table, and the memory fault fixed in 6.3.2 needed hundreds of thousands of rows to show. Its
docblock lists the parameters; the `xenforo-addon-seeding` skill says where to run it.

```bash
php ../../../../cmd.php seeder:run Hampel/KnownBots:Agent --batch=knownbots-scale \
    -p unidentified=100000 -p browsers=5000 -p days=120
```

- **Every row is marked sent unless `unsent` is given**, because unsent rows are what the send
  cron posts to the KnownBots API. Seed unsent rows only in a sandbox with `knownBotsApi` pinned
  to an address nothing answers on.
- **No agent is longer than Seeder can record its key in**, read from its schema. Seeder
  1.0.0b12 records 1024 bytes, more than the 512 an agent can be, so the check only bites on an
  older Seeder, which recorded a longer key truncated so that `seeder:clean` left the row behind:
  on 2026-11-19 a probe on the development forum left 10 of 60 rows, removed by hand against a
  checksum of the table, and the fault was fixed in Seeder.
- **Seeder batches recorded before its upgrade to 1.0.0b12 keep their truncated keys**, so
  cleaning one can still leave rows; delete those by hand once, or reseed after upgrading.
- `build.json` removes `Seed/` and `Factory/` from the release, before the `*.md` move.

## Traps

- **`build.json` downloads the bot payload from the production API** straight into the build, so a
  release build needs production reachable. It deliberately does not go through `known-bots:fetch`: the
  add-on's client honours a `knownBotsApi` override, so a build on a development install pointed at
  another API server would bundle that server's payload - and if that payload is dated after
  production's, a fresh install never refreshes it, because the fetch cron's `If-Modified-Since` gets a
  `304`. `Setup::postInstall()` loads the bundled snapshot when present, and falls back to fetching
  when installing from `_output/` instead of a zip.
- **The e-mail path is deprecated** (superseded by the API in v6) but still live: `Cron\SendAgents::sendEmail`,
  `Service/UserAgentMailer`, `Option\EmailUserAgents`, `known-bots:email`. It is kept for site owners
  mailing themselves; do not extend it.
- Detection changes need `known-bots:test` against real strings and the `RobotTest` suite; the test
  framework (`hampel/xenforo-test-framework`) mocks the sub-container directly —
  `$this->mock('knownbots.cache', Cache::class)`, `$this->mockRepository(...)`, `$this->fakesSimpleCache()`.
