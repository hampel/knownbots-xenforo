Known Bots for XenForo 2.x
==========================

This XenForo 2.x addon adds additional definitions for bot detection in sessions.

By [Simon Hampel](https://xenforo.com/community/members/sim.4264/).

* [Addon: Known Bots](https://xenforo.com/community/resources/known-bots.6489/)
* [Discussion and support: Known Bots](https://xenforo.com/community/threads/known-bots.148723/)


### Requirements

This addon requires XenForo 2.2.0 or higher, and PHP 7.4 or higher.

XenForo 2.2 itself runs on PHP 7.0, so a 2.2 forum on an older PHP cannot install this version;
6.2.0 is the last release that runs there. PHP 7.3 has been end of life since December 2021, so
upgrading PHP is worth doing on its own account.

### Usage

When you look at Current Visitors, you'll see additional robots identified - also look at the "Robots" list on that page
 https://www.example.com/community/online/?type=robot

A count of robots online is added to the Members online and Online statistics widgets. This can be disabled using the
options.

There are several tools provided in the admin area Tools section to help manage the data for this addon:

 * __List detected bots__ will show the most recent 100 bots detected on your site, plus any additional user agents that
   have not yet been identified. This tool requires the "Store user agents in database" option to be enabled.
 * __Test bot detection__ allows you to enter a user agent string and have the system check whether it detects it as a bot
   against the current known definitions
 * __Show list of Known Bots__ lists all the bots included in the definition file with links to more information where 
   available

### How detection works

A user agent is checked first against the known bot definitions with a fast plain-text match, then against a set of
regular expressions for bot strings too complex for a plain match. Logged-in members are assumed to be human once
those two checks have run.

For guests, if neither check finds a bot, the user agent is checked against a list of valid browser patterns. With
"Store user agents in database" enabled, a user agent not recognised as a real browser is stored for further
analysis, and with "Send user agents via API" enabled it is sent to the addon author, so that new bots can be
identified - including bots that do not identify themselves with the traditional keywords such as bot, crawl or
spider.

### Options

#### Show robot statistics

Enable to show robot statistics in the sidebar widgets

#### Fetch new bots

Enable to automatically fetch new bot identifiers from the [KnownBots API](https://knownbots.hampel.io/api/v3/bots) 
maintained by the addon author. If you disable this option, you must set up your own system to update the known bots 
definitions - see the Command Line Interface section for options to assist here.

#### Store user agents in database and purge after

Enable to store unknown and bot user agents in the database for further analysis. This should be used in conjunction
with the "Send user agents via API" option, which sends unknown user agents back to the addon author for further
analysis and identification of new bots. You may also manually send user agent information to the addon author via the
addon discussion thread - use the "List detected bots" tool to show unknown user agents.

With this option enabled, you may choose how long to retain user agent records before they are automatically
purged from the database. This uses a "last seen" mechanism to maintain the list of recently seen bots - only bots not
recently seen will be purged. For busy sites, consider lowering this value from the default 90 days, to reduce the size
of data stored. Set days to zero to never purge user agent data (not recommended).

#### Send user agents via API

Enabling this option will send unidentified user agents back to the addon author for further analysis
and identification of new bots.

To configure the API, enter the License validation token for your site, found in the 
[XenForo customer](https://xenforo.com/customers/) interface. The validation token will be sent to the 
[XenForo customer validation API](https://xenforo.com/customer-api/) and if valid, a KnownBots API token will be 
generated and returned back for subsequent authentication purposes.

With a validated license, the authentication process is automatic. API tokens are regenerated every 28 days and are
re-authenticated automatically. Customer details are automatically purged from the KnownBots database after 30 days of 
inactivity (see privacy details below). Regenerating your license validation token will automatically cause API 
revalidation to fail and customer details to be purged - unless you re-configure the addon options with the new license
validation token.

#### Email user agents

Enable to periodically email the stored user agents to one or more addresses of your choosing - separate several with
commas - for your own monitoring of newly detected user agents. An entry that is not a valid address is skipped and
reported in the error log. This option only has effect if the "Store user agents in database" option is also enabled.
Leave the address blank to use the board's contact email address. User agents reach the addon author through the API -
see "Send user agents via API" above - not by email.

### Logging

Install the [Monolog Logging Service](https://xenforo.com/community/resources/monolog-logging-service.6080/)
addon to log what this addon does. Without it, nothing is logged.

At the `info` level, which is what a forum would normally run, each unit of work is recorded with its
counts: bots fetched from the API, user agents sent to the API, emailed or marked as sent, and old user
agents purged. A failure is recorded at `error`. A failure that can pass by itself - the API down, or your
server unable to reach it for a while - is recorded at `warning`, and the next run tries again, so a
temporary outage is not reported as a fault.

**A failure that cannot pass by itself is written to XenForo's server error log at once**: the API refusing
the request, a certificate problem, or something other than the API answering in its place. **One that
can pass is written there too once it has lasted three days**, because by then it is not passing - the
usual causes are a firewall, a proxy or DNS on your server. `known-bots:validate` shows how long fetching
and sending have been failing, as `fetch contact` and `send contact`.

**At the `debug` level this addon records an entry for every user agent it stores, including the user agent
itself.** Two things follow from that. On a busy forum it is one entry for every page view by a visitor
whose browser is not recognised, which is a large number. And a user agent is information about a visitor,
as are the IP address and URL that the logging addon adds to every entry - so `debug` is for answering a
particular question about detection, rather than a level to leave switched on.

No entry at any level contains a credential: neither the License validation token you enter nor the
KnownBots API token issued back to your site appears in the log.

### Command Line Interface

There are CLI tools provided which may be helpful for certain use-cases.

#### Show the configuration

Print every setting this addon uses, with where each one comes from - the options page or
`config.php` - and the state that is not on any one screen in the admin control panel: the bot
definitions on the filesystem, the code cache detection reads, the stored user agent counts and
the three cron entries. It reads and prints only; it changes nothing and sends nothing.

```bash
$ php cmd.php known-bots:config
```

Settings that hold a credential are reported as set or not set, never printed, so the output is
safe to paste into a support thread.

#### Validate

Check that bot detection actually works on this forum: the definitions are present and current,
the code cache was built from them, a known bot is recognised and a real browser is not, the cron
entries that keep all of it up to date exist and are active, the email addresses are valid, and
the API token is accepted.

```bash
$ php cmd.php known-bots:validate
```

Each check reports one of four outcomes. `[ ok ]` was proved. `[warn]` works now and will bite
later. `[fail]` cannot do what it is configured to. A blank `[    ]` did not apply - which is
never the same as a pass.

The API token check reaches the KnownBots API with your forum's token, because only the API's
answer proves that the token works. Use the `--unattended` option to skip it, for a deployment or
cron gate with nobody watching; every other check still runs. It never revalidates: writing a new
token into your options is a change, and this command does not make changes. Use
`known-bots:check-token --revalidate` for that. If the API cannot be reached, the check warns rather
than fails: the token could not be checked, but nothing on your forum is wrong.

The exit code is the part a script reads:

| | all fine | warnings only | any failure |
|---|---|---|---|
| `known-bots:validate` | 0 | 0 | 1 |
| `known-bots:validate --strict` | 0 | 2 | 1 |

A warning exits 0 by default, so `known-bots:validate && next-step` carries on past one. Use
`--strict` for a monitor that should hear about a warning. Note that this is **not** the
monitoring plugin convention, where 1 means warning and 2 means critical: here 1 always means a
check failed, with the option and without it.

The same checks are declared to any addon that runs a forum's self-checks over an API, so they can
be read without a shell on the server. That way only each check's outcome is returned, never what
it found. Every check runs except the API token check, which is listed as skipped, as it is under
`--unattended`.

#### Fetch Bots

Fetch new bots via the API. Use this to run your own cron - does the same task that the supplied XenForo Cron job does.

```bash
$ php cmd.php known-bots:fetch
```
Use the `-f` option to force updates, bypassing the "last updated" flag and re-fetching the latest bot definitions.

If using this command via your own cron - be sure to disable the supplied XenForo Cron job 
titled "Known Bots: Fetch New Bots from API".

#### Load Bots

Load bots data from the `knownbots.json` file already on the filesystem.

```bash
$ php cmd.php known-bots:load
```

The addon looks for the file `internal_data/knownbots.json` - if you download it manually and place the updated version
in this location, you may then execute the above command to load the data without calling the API.

#### Reprocess User Agents

Cycle through user agents stored in the database and update the definitions based on the latest bot detection data.

```bash
$ php cmd.php known-bots:reprocess
```
By default, only "unknown" user agents are reprocessed. Use the `-a` option to reprocess all known and unknown user 
agents - useful if a bot was misidentified but has been updated in the latest API data.

#### Test Bots

Test the supplied user agent string and identify whether it is detected as a bot.

```bash
$ php cmd.php known-bots:test {user-agent}
```
Don't forget to quote user agent strings that contain spaces. For example:

```bash
$ php cmd.php known-bots:test "Mozilla/5.0 (compatible; AhrefsBot/7.0; +http://ahrefs.com/robot/)"
Found robot: [ahrefs]
Title: AhrefsBot
```

Use the `-s` option to save your user agent strings to the database for further processing.

#### Check API Token
Test if the KnownBots API token is valid. 

```bash
$ php cmd.php known-bots:check-token
```
Use the `-r` or `--revalidate` option to automatically attempt to revalidate and generate a new API token if 
authentication fails.

#### Send agents
Send newly detected user agents to the KnownBots API. Does the same thing the cron job does - but can be run externally
via a system cron or manually for testing purposes.

```bash
$ php cmd.php known-bots:send
```

#### Email agents
Email the stored user agents that have not yet been sent to one or more addresses, separated by commas: those given on
the command line (quote a list), or else the "Email user agents" option's, or else the board's contact email address.
Storing user agents must be enabled. Unlike the cron job it does not mark them as sent, so it can be run repeatedly for
testing.

```bash
$ php cmd.php known-bots:email [address]
```

#### Parse Log Files

Reads web server log file information and lists all detected bots.

```bash
$ php cmd.php known-bots:parse {file}
```

Use the `-a` or `--agents` option to simply list all user agents found in the supplied log file - no bot detection occurs

Use the `-l` or `--limit` option to stop after a given number of results. The command remembers every distinct user agent it has already reported so it can skip repeats, and on a large log file that list is what consumes memory - the limit caps it. It counts what is actually printed, so with `--agents` that is distinct user agents and otherwise it is distinct user agents identified as bots. Reaching the limit stops reading, so you get results from the start of the file rather than a sample spread across all of it.

Command will also accept data from stdin if you specify a hyphen as the file name.

Note that this tool assumes you are using standard "Apache" log file format, which is used by most web servers.

Usage examples:

List all user agents. Invalid (or no) data will be returned if you are not using standard Apache log file format.
```bash
$ php cmd.php known-bots:parse --agents /var/log/nginx/xenforo/xenforo.access.log
Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/91.0.4472.77 Safari/537.36
Mozilla/5.0 (iPhone; CPU iPhone OS 13_2_3 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/13.0.3 Mobile/15E148 Safari/604.1
Mozilla/5.0 (Linux; Android 8.0; Pixel 2 Build/OPD3.170816.012) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/93.0.4577.82 Mobile Safari/537.36
Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/94.0.4606.61 Safari/537.36 Edg/94.0.992.37
...
```

List bots:
```bash
$ php cmd.php known-bots:parse /var/log/nginx/xenforo/xenforo.access.log
[postman                  ] PostmanRuntime/7.28.4
[guzzlehttp               ] GuzzleHttp/7
[postman                  ] PostmanRuntime/7.29.0
[curl                     ] curl/7.68.0
...
```

Stop after the first 5 bots found:
```bash
$ php cmd.php known-bots:parse --limit 5 /var/log/nginx/xenforo/xenforo.access.log
[postman                  ] PostmanRuntime/7.28.4
[guzzlehttp               ] GuzzleHttp/7
[postman                  ] PostmanRuntime/7.29.0
[curl                     ] curl/7.68.0
[ahrefs                   ] Mozilla/5.0 (compatible; AhrefsBot/7.0; +http://ahrefs.com/robot/)
```

Examples of reading data from stdin:
```bash
$ cat /var/log/nginx/xenforo/xenforo.access.log | php cmd.php known-bots:parse -
...

$ php cmd.php known-bots:parse - < /var/log/nginx/xenforo/xenforo.access.log
...

$ tail -f /var/log/nginx/xenforo/xenforo.access.log | php cmd.php known-bots:parse -
```

#### Import User Agents

Reads user agents from a text file or stdin

```bash
$ php cmd.php known-bots:import {file}
```
User agents should be listed one per line.

Command will accept data from stdin if you specify a hyphen as the file name.

### Privacy

#### Privacy Summary

Depending on the options enabled, there is some information collected about sites using this 
addon by the addon author - but it is only ever used for anonymous analytics and for troubleshooting purposes and never 
disclosed to third parties, nor is it ever used for marketing or any purposes other than for the operation of this 
addon.

Options are provided to disable or bypass certain functionality if you remain uncomfortable about using the systems as 
designed.

#### Details

With the **"Fetch new bots"** option enabled, the addon will automatically, send a request to the [KnownBots API](https://knownbots.hampel.io/api/v3/bots),
downloading an updated list of bot definitions. You may query that API directly at any time to see what is contained in
the data returned.

API calls by the addon are made using the standard "untrusted" HTTP client built into XenForo, which means they are 
forwarded through a proxy server if you have one configured. Standard web server log files on the API server will 
contain information about requests made, including the IP address of your server (or proxy if used), and your forum 
name as supplied in the user agent of the XenForo HTTP client. For example:

```
2400:8907:e001:xx::xxx - - [15/Aug/2023:00:00:07 +0000] "GET /api/bots?since=1691729327 HTTP/1.1" 200 119647 "-" "XenForo/2.x (https://www.example.com)"
```

HTTP server log information is used solely for analytics and troubleshooting purposes and is never made available to 
third parties.

Enabling the **"Send user agents via API"** setting requires the submission of a XenForo license validation token, 
retrieved from your customer account on the XenForo website. This token is intended to be supplied to 3rd party addon
authors for the purposes of validating XenForo licenses. In this case, it is being utilised as a simple authentication
mechanism. You may regenerate your license validation token at any time via the XenForo customer interface, which will
automatically cause authentication against the KnownBots API to fail once the existing API token expires.

API tokens expire every 28 days and are automatically regenerated, provided the XenForo license validation token remains
valid. Customer details retrieved from the [XenForo license validation API](https://xenforo.com/customer-api/) are 
automatically purged from the database after 30 days of inactivity.

When validating licenses, only the license validation token and forum URL are sent to the KnownBots API. Once validation
is complete, only the generated API token and a list of new user agents are sent to the server. Web server logs similar
to those described above are generated for all API calls.

No information is sent to the addon author by email.
