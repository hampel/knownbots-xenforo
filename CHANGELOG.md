CHANGELOG
=========

6.3.3 (2026-11-29)
------------------

* a failure to reach the KnownBots API that can pass by itself - the API down, or the forum's server unable to connect to it, time out or look it up - is now logged as a warning and retried on the next run, and is written to the server error log only once fetching or sending has failed for three days in a row. A failure that cannot pass by itself, such as the API refusing the request or a certificate problem, is still written there at once. `known-bots:validate` shows how long each has been failing
* bugfix: the "Fetch new bots", "Send user agents", "Purge old user agents" and "Clear all user agents" buttons in the admin control panel acted as soon as they were clicked, with no confirmation and without XenForo's protection against a request made from another site. Each now shows a confirmation page first, and only confirming it does the work
* bugfix: "Clear all user agents" always reported that it had cleared 0 user agents, whatever the number removed. It now reports how many there were
* bugfix: when something other than the KnownBots API answered in its place - a proxy, a captive portal or a firewall page - fetching new bots reported that no updates were available, every time, and nothing was logged. It is now written to the server error log, as it is when sending user agents or checking the API token, which until now failed with an unexplained error

6.3.2 (2026-11-20)
------------------

* `known-bots:validate`'s checks are now declared to any addon that runs a forum's self-checks over an API, so they can be read without a shell on the server. Only each check's outcome is returned, and the API token check, which reaches the KnownBots API, is listed as skipped
* an API that is temporarily unavailable is no longer written to the server error log when sending user agents, checking the API token or running `known-bots:fetch` - it is logged as a warning and retried on the next run, as fetching bots already was. `known-bots:validate` now warns rather than fails when the API is unavailable, since nothing on the forum is wrong
* bugfix: `known-bots:import` stopped reading at the first blank line in its input, so every user agent after it was silently skipped and the count it reported covered only the lines before the gap. Blank lines are now skipped and the whole file is read
* bugfix: `known-bots:parse` had the same fault - a blank line in a log file or on stdin ended the run early, and nothing in the output said so. It now reads to the end of the input, or until `--limit` is reached
* bugfix: the fetch cron could exhaust PHP's memory limit on a forum with a large number of stored user agents, because reprocessing them after new bot definitions arrived loaded every one at once. They are now reprocessed in batches, and memory use no longer grows with the number stored. The send cron reads them more cheaply too
* bugfix: when the API sent bot data that failed validation, the "update bots" admin tool and `known-bots:fetch` crashed with an error instead of reporting it. Both now say the data was refused and that the server error log has the details, and the command exits with a failure
* bugfix: a user agent long enough to make a browser pattern fail to run was taken for a real browser, so it was never stored and reprocessing deleted it. It is now treated as unrecognised
* bugfix: a user agent stored while the send cron was sending to the API was marked as sent without being included, so it was never sent. Only the user agents actually sent are marked now

6.3.1 (2026-10-16)
------------------

* bugfix: on a forum upgraded from XenForo 1 rather than freshly installed, the addon never loaded its bot definitions until the fetch cron next ran. Detection fell back to the much smaller list XenForo ships with, and because the browser and ignored rules were empty too, every ordinary visitor was stored as an unidentified user agent. The bundled definitions are now loaded on that upgrade path, as they always were on a fresh install
* if your forum was upgraded from XenForo 1 while running 6.3.0 or earlier, the ordinary visitors stored as unidentified user agents are still in the database after this upgrade - run `known-bots:reprocess` from the command line once to clear them and identify any real bots among them. There is no admin control panel equivalent; left alone, the stored entries age out under the user agent retention period
* the server error log now records when there is no bot list to load, instead of passing over it silently
* the list of known bots is no longer included in the download as `BOTS.md` - use the "Show list of Known Bots" tool in the admin control panel, which lists the definitions currently on your forum rather than those current when the release was built

6.3.0 (2026-10-13)
------------------

* new: `known-bots:config` prints every setting this addon uses and where each one comes from, including the state that is not on any one screen in the admin control panel - the bot definitions on disk, the code cache detection reads, the stored user agent counts and the three cron entries. Settings which hold a credential are reported as set or not set, never printed
* new: `known-bots:validate` checks that bot detection actually works on this forum - the definitions are present and current, the code cache was built from them, a known bot is recognised and a real browser is not, the cron entries exist and are active, the email addresses are valid, and the API token is accepted. It changes nothing, and `--unattended` skips the one check which reaches the API. See the README for the four outcomes and the exit codes
* support change: now requires PHP 7.4 or higher. XenForo 2.2 itself runs on PHP 7.0 or higher, so a 2.2 forum on an older PHP can no longer install this addon - 6.2.0 remains the last version which runs there
* entries this addon writes to the XenForo server error log now begin with the addon's name, so they can be told apart from every other addon's
* log entries now carry a constant message with the counts, the user agent and the exception details in the entry's context rather than written into the message text, so a log store can group and count them - if you match on log message text, those patterns will need updating. Reprocessing user agents now logs one summary entry with its counts at `info` and the per-agent detail at `debug`, and a refused API response no longer logs the whole response body (only applies if you have the Monolog addon installed - otherwise nothing is logged)
* this addon now declares which of its settings hold a credential, so that an addon which reports the forum's configuration can show the rest of them rather than withholding every one; the License validation token and the API token are still withheld

6.2.0 (2026-10-01)
------------------

* support change: runs on XenForo 2.2 again, and states 2.2.0 as its minimum. 6.1.1 broke the command line tools on XenForo 2.2 by moving them onto a class XenForo only added in 2.3, and 6.1.2 then raised the stated minimum to 2.3 - so on a XenForo 2.2 forum, 6.1.0 was the last version that worked, and anything since either refused to install or had broken command line tools
* if you run XenForo 2.2 and installed 6.1.1, upgrade through the admin control panel rather than the command line: on 2.2 that version's command line tools cannot load, which stops every command line tool on the forum from running - including the one that performs the upgrade - until this version's files are in place. Your forum itself is unaffected
* installing, upgrading, emailing user agents and all nine command line tools are now exercised on XenForo 2.2 as well as 2.3

6.1.3 (2026-09-30)
------------------

* bugfix: the "Email user agents" option and `known-bots:email` now accept several email addresses separated by commas - each address gets its own email, and an entry which is not a valid email address is skipped and reported in the error log; previously nothing was sent at all
* bugfix: with the user agent retention period set to zero, the "Purge user agents" tool reported an error instead of reporting that purging is disabled
* `known-bots:email` now reports how many addresses it sent to, and fails if it reached none of them
* `known-bots:test` is now listed by `cmd.php list` under its own name rather than with its usage text

6.1.2 (2026-09-11)
------------------

* now requires XenForo 2.3.0 or higher (6.1.1 already did, without declaring it)
* no longer declares a PHP requirement of its own; XenForo 2.3's applies (PHP 7.2 or higher)
* security: the XenForo license validation token is no longer written to the log (only applies if you have the Monolog addon installed - otherwise nothing is logged) - lines already logged are not removed, so if your logs are shared or retained, consider regenerating the token
* bugfix: purging old user agents deleted nothing - the purge cron and the admin purge action now remove agents older than the configured retention, and the first purge after upgrading may remove a large number at once
* bugfix: a corrupt or empty `internal_data/knownbots.json` no longer causes a fatal error during an upgrade or in `known-bots:load`
* bugfix: a malformed response from the KnownBots API no longer causes a fatal error in the fetch cron
* bugfix: on a forum running in development mode, installing or upgrading no longer creates an `_output` directory inside the add-on, which made the next upgrade delete the purge cron - if `src/addons/Hampel/KnownBots/_output` exists on such a forum, delete it before upgrading
* bugfix: user agents are always sent to the API as a list

6.1.1 (2025-12-05)
------------------

* call enqueuePostUpgradeCleanUp() in Setup
* cleanup: CLI commands should be extending AbstractCommand - also use return constants instead of 0, 1, 2
* cleanup: don't use \XF::db() when we can use $this->db()
* bugfix: don't try and decode json if we aren't sure we have a 200 status code - it might not be valid json and so might fail

6.1.0 (2024-10-16)
------------------

* now requires Manage known bots admin permission to see admin tools

6.0.5 (2024-07-20)
------------------

* bugfix - XF2.3 compatibility for sending new bots via an email attachment

6.0.4 (2024-07-12)
------------------

* improve compatibility with XF v2.3

6.0.3 (2024-02-04)
------------------

* new tool for importing user agents from a text file
* ignore invalid  UTF-8 strings, to prevent json_encode from choking on them

6.0.2 (2024-01-31)
------------------

* change UserAgentMailer to send bots as an attached text file rather than in body of email
* new CLI tool to send bots via email directly

6.0.1 (2023-10-16)
------------------

* bugfix - cron and tools task were still invoking old class
* bugfix - didn't finish converting userAgentMatchesValidBrowser to return a boolean value
* rebuild SendAgents function and finish new email sending functionality
* performance enhancement: don't do browser or ignored checks if the user is logged in - we'll assume they are using a 
  valid browser

6.0.0 (2023-10-12)
------------------

* major rewrite - now uses v3 API for fetching bots, which includes regex ignored bots
* significantly improved error handling
* instead of emailing new user agents to addon author, agents are sent via API with authentication facilitated using
  XenForo license validation system
* user agents may still optionally be emailed to user, but knownbots@hampel.io email address is deprecated and will be 
  removed
* new CLI tool: `known-bots:check-token` to validate the API token successfully authenticates - and optionally have the
  system regenerate a new API token if it has expired.
* new CLI tool: `known-bots:send` to send newly detected user agents to the KnownBots API for analysis

5.1.0 (2023-09-21)
------------------

* new CLI tool: `known-bots:parse` to parse web server log files and display detected bots

5.0.0 (2023-09-19)
------------------

* major rewrite - no longer use "bot|spider|crawl" search strings and false-positive lists to identify possible bots, 
  rely instead on search strings supplied by API to identify valid browsers and store them directly in the database 
  rather than the SimpleCache, ready for emailing
* more complete agent reprocessing - check for valid browsers and ignored agents
* change userAgentMatchesRobot to use strpos instead of preg_match, it's much faster and won't fall over with extremely 
  high numbers of bot match strings
* allow BotFetcher to be manually configured to bypass untrusted http agent - used for testing when API source is on a 
  .local domain
* change email cron to daily send
* using new v2 API from KnownBots
* replace generic bots with complex (regex) based searches
* add "Fetch new bots" button to Known Bots List in admin UI
* automatically reprocess user agents after loading new bot data
* new Cli tool: `known-bots:reprocess` for reprocessing user agents
* improvements to user agent test in admin ui to be more descriptive
* bcc additional email address to keep them private
* bugfix: don't linkify known bot list when no links supplied

4.0.1 (2023-09-01)
------------------

* more detailed checks for valid API data to avoid breaking sites

4.0.0 (2023-08-14)
------------------

* randomize cron time when installing to prevent API server being flooded
* bugfix: don't write initial knownbots.json directly to internal-data - we'll get file integrity errors when we update 
  it; just put it in the addon root and we'll copy it to internal-data during setup
* show knownbots.json build date in meaningful string format in CLI tools

4.0.0 beta 1 (2022-01-08)
-------------------------

* completely new build - bots are no longer hard coded, but updated via API calls and uses the XF code cache to store
  bot data
* raw bot data downloaded from API is stored in internal_data/knownbots.json  
* new CLI tool for manually fetching bots from API (Cron task is also provided)
* new CLI tool for manually loading bots from knownbots.json
* new CLI tool for testing user agent matches

3.20.0 (2021-07-01)
-------------------

* new bots:
    * btbot: [BT Bot](http://www.btbot.com/btbot.html)
    * catchbot: [Catchbot](http://www.catchbot.com)
    * comodospider: [Comodo SSL Spider](https://ssl.comodo.com/)
    * deepnoc: [deepnoc bot (network optimized crawling)](https://deepnoc.com/bot)
    * dispenserbot: [Dispenser Dab Solver Checklinks Bot](http://dispenser.info.tm/~dispenser/view/checklinks)
    * epicbot: [Epictions EpicBot](http://www.epictions.com/epicbot)
    * esperanzabot: [EsperanzaBot](http://www.esperanza.to/bot/)
    * fast enterprise crawler: [Fast enterprise crawler 6 used by Schibsted](mailto:webcrawl@schibstedsok.no)
    * fleabot: [Mercadopar Fleabot](https://mercadopar.com/fleabot)
    * fuseonbot: [Fuseon Link Affinity Bot](http://linkaffinity.io)
    * google/bot: [google/bot]()
    * greenflare seo crawler: [Greenflare SEO Crawler](https://greenflare.io/)
    * gsitecrawler: [GSiteCrawler](http://gsitecrawler.com/)
    * holmes: [Morfeo Holmes Bot](http://morfeo.centrum.cz/bot)
    * infotigerbot: [InfoTiger Search Engine Bot](https://infotiger.com/bot)
    * internet security survey bot: [Internet Security Survey Bot]()
    * jetpack-bot: [JetPack Bot]()
    * mojoo robot: [Mojoo Bot](http://www.mojoo.com/)
    * nicecrawler: [NiceCrawler](http://www.nicecrawler.com/)
    * prem.moe crawler: [Prem.moe Crawler](https://prem.moe/)
    * sayindexbot: [SayIndex Bot]()
    * sbl-bot: [SoftByte Labs Bot](http://sbl.net)
    * siteliner: [Siteliner Bot](http://www.siteliner.com/bot)
    * swjschecketbot: [Swjschecketbot]()
    * trade desk ads.txt & sellers.json crawler: [Trade Desk ads.txt & sellers.json crawler]()
    * vortex: [Marty Anstey Vortex Bot](http://marty.anstey.ca/robots/vortex/)
    * www.hlabs.co.ke: [hLabs Bot](https://www.hlabs.co.ke/bot.html)
    * zspider: [Red Kolibri ZSpider](http://feedback.redkolibri.com/)

3.19.0 (2021-05-31)
-------------------

* new false positives:
    * spider v9 build/mra58k
    
* new bots:
    * 80legs.com: [80legs Crawler](https://80legs.com/)
    * adssellerscrawler: [Ads Sellers Crawler](https://www.protected.media/)
    * apesearch crawler: [ApeSearch Crawler](mailto:xiongrob@umich.edu)
    * aportcatalogrobot: [AportCatalogRobot]()
    * bot dns-cache.fr: [bot dns-cache.fr]()
    * crusty broad web crawler: [Crusty Broad Web Crawler](https://lib.rs/crates/crusty)
    * docomo: [NTT Docomo Goo Bot](http://help.goo.ne.jp/door/crawler.html)
    * dubbotbot: [DubBot Bot](https://dubbot.com/)
    * electricmonk: [DueDil Electric Monk Crawler](https://www.duedil.com/our-crawler/)
    * finbot: [Finbot]()
    * flok's crawler: [Flok's Crawler](https://flok.codes)
    * goodbot: [GoodBot]()
    * grover: [Grover web crawler]()
    * joc web spider: [JOC Web Spider](http://www.jocsoft.com/jws/)
    * linkarchiver twitter bot: [LinkArchiver Twitter Bot](https://github.com/thisisparker/linkarchiver)
    * linkscrawler: [LinksCrawler]()
    * neevabot: [Neevabot Search Engine Bot](https://neeva.com/neevabot)
    * newsharecounts.com: [Newshare Counts](http://newsharecounts.com/crawler)
    * newslitbot: [Newslit Bot](https://www.newslit.co)
    * opensearch@mpdl: [OpenSearch@MPDL](https://www.mpdl.mpg.de/opensearch_crawler_faq.html)
    * orbbot: [orbbot]()
    * pajbot1: [Pajbot](https://pajbot.com/)
    * richaudience brandsafety bot: [Rich Audience Brandsafety Bot](https://richaudience.com/en/advertisers/)
    * semjibot: [SemjiBot](http://semji.com)
    * simplecrawler/0.1: [SimpleCrawler]()
    * snap url preview service: [Snap URL Preview Service](https://developer.snapchat.com/robots)
    * spider_bot/3.0: [Spider_bot]()
    * spotibobot: [Spotibo bot](http://spotibo.com)
    * synologychatbot: [Synology Chat Bot](https://www.synology.com/en-global/knowledgebase/DSM/help/Chat/chat_integration)
    * terrawizbot: [TerrawizBot]()
    * top100.rambler.ru crawler: [Top-100 Rambler Crawler](https://top100.rambler.ru/)
    * webshopchecker bot: [Webshop Checker Bot](https://webshopchecker.nl)
    * wi job roboter spider: [Web Integration Job Robot](https://www.webintegration.at)
    * woobot: [WooBot]()
    * woriobot: [Zite.com WorioBot](http://zite.com)
    * wp fastest cache preload bot: [WP Fastest Cache Preload Bot](https://www.wpfastestcache.com/features/preload-settings/)
    * xenforo: [XenForo](https://xenforo.com/)
    * your bot: [Your Bot]()
    * yunsecuritybot: [YunSecurityBot]()
    * yurichevbot: [Yurichev Bot](http://yurichev.com/bot.html)
                 

3.18.0 (2021-04-24)
-------------------

* new false positives: 
    * cubot; j5
    * baiduboxapp

* new bots:
    * 200pleasebot
    * a8bot
    * abilogicbot
    * acoonbot
    * adform robot
    * arhpostbot
    * atomseobot
    * awariorendererbot
    * badoobot
    * bl.uk_ldfc_bot
    * brobot
    * charityengine bot
    * charlotte
    * cosmos
    * coveobot
    * crawlbot/1.0.0
    * cxensebot
    * facebot
    * fandomopengraphbot
    * freshpingbot
    * fuelbot
    * geedobot
    * getlocalbot
    * google-safety
    * gpcsupbot
    * grub-client
    * gynxbot
    * healrworld crawler
    * hgfalphaxcrawl
    * hoodle crawler
    * idmarch automatic
    * imrbot
    * jambot
    * justlocal.nl
    * kantarsifomediaauditbot
    * keobsbot
    * keybasebot
    * koepabot
    * lanaibot
    * landsbokasafn
    * lapozzbot
    * linkpulse metacrawler
    * linksmanager.com_bot
    * lxrbot
    * mbot v
    * moreoverbot
    * netpeakspiderbot
    * www.niraiya.com
    * node/simplecrawler
    * nu.marginalia.wmsa.edge-crawler
    * nutchcvs
    * oer commons bot
    * omniexplorer_bot
    * onefuncbot
    * oozbot
    * pickybot
    * piepmatz bot
    * plukkie
    * pu_in crawler
    * punkspider
    * pwa-crawler
    * reasonalbot
    * revuebot
    * runet-research-crawler
    * screenerbot crawler
    * searchenginecrawler
    * sebot-wa
    * seekbot
    * shopwiki
    * showyoubot
    * siteauditbot
    * sitescorebot
    * spinn3r
    * squirrobot
    * ssl-crawler
    * thinkbot
    * tsmbot
    * tweetedtimes bot
    * ucrawl
    * umichbot
    * urlappendbot
    * verticalleap-sitestatusbot
    * webgraph
    * weblinkchecker
    * websquash.com
    * wellknownbot
    * wizenozebot

3.17.0 (2021-01-25)
-------------------

* new false positives: 
    * cubot r11
    * spider v7 build/lmy47i
    * spider v7 (MyCell Spider v7 from Bangladesh)

* weekly new bots:
    * adbot/1.0
    * ahrefssiteaudit
    * amazonadbot
    * amg-bot
    * ampxfbot
    * anybot
    * aranea web-crawled corpora project
    * backlinkcrawler
    * botelaire
    * chirpyhubbot
    * cookiebot
    * crawl/1.0
    * dataforseobot
    * diffeobot
    * digitalshadowsbot
    * discoverbot
    * dmasslinksafetybot
    * domcopbot
    * echocrawl
    * emeraldshield.com webbot
    * historyspider
    * iplogger crawler
    * mohawk crawler
    * mtrobot
    * mxbot
    * netresearchserver
    * openindexspider
    * pinllc search robot
    * rustbot
    * sellers.guide crawler by primis
    * snaplocalbot
    * test-deep-cocrawler
    * vdo.ai bot
    * wesee:search
    * whizebot
    * xaldon_webspider
    * xovibot
    * yaanibot
    * yelpbot           

3.16.0 (2020-12-29)
-------------------

* weekly new bots:
    * boitho.com-dc
    * msc crawl project radboud university
    * niocbot
    * open web analytics bot
    * quetextbot
    * rc-crawler
    * tokenspider
    * womlpefactory
    * yeti/1.0

3.15.0 (2020-12-21)
-------------------

* new Dinobot Android TV false positives:
    * dinobot 4k plus

* weekly new bots:
    * cis455crawler
    * crystalsemanticsbot
    * discoverspider
    * envolk[its]spider
    * geograph linkcheck bot
    * gg peekbot
    * iccrawler
    * mybot
    * psbot
    * suggybot
    * testbot

3.14.0 (2020-12-07)
-------------------

* weekly new bots:
    * antbot/1.0
    * becomebot
    * castlebot
    * custom-crawler
    * feedsearch bot
    * gulper web bot
    * istellabot
    * lmspider
    * marketingminer bot
    * my nutch spider
    * networking4all bot
    * nfwebcrawler
    * tombapublicwebcrawler
    * uptimebot
    * vuhuvbot
    * webcrawl.net
    * webspider 1.0

3.13.0 (2020-12-02)
-------------------

* new Cubot phone false positives:
	* cubot a5
	* cubot j3 pro
	
* weekly new bots:
    * addsugarspiderbot
    * annuairefrancais.fr
    * coibotparser
    * criteobot
    * discobot
    * domainspider-bot
    * dropboxpreviewbot
    * dumbot
    * gnowitnewsbot
    * hoaxybot
    * ichiro
    * lamarkbot
    * media-bot
    * nusearch spider
    * radian6_default_
    * xovionpagecrawler
    * zyborg              

3.12.0 (2020-11-17)
-------------------

* weekly new bots:
    * experiancrawluk
    * impact radius compliance bot
    * kauaibot
    * leuchtfeuer crawler
    * redirectbot
    * simpleanalyticsbot
    * skimbot
    * sogou pic spider
    * testcrawler

3.11.0 (2020-11-09)
-------------------

* weekly new bots:
    * girafabot
    * googebot malware scanning
    * i-market-bot
    * intelx.io_bot
    * ninjabot
    * pywebcopybot
    * serpstatbot
    * supremesearch.net
    * todoexpertosbot
    * webmoney megastock robot
    * wordchampbot
    * xaldon webspider
    * yesslebot

3.10.0 (2020-11-02)
-------------------

* weekly new bots:
    * aasa-bot
    * amazon-advertising-ad-standards-bot
    * crawler/0.0.1
    * danibot
    * dragonbot
    * irlbot
    * jooblebot
    * ldspider
    * linkisbot
    * mohawk-crawler
    * newsgator
    * ottobot
    * pigafetta
    * pingdom.com_bot
    * planckspider
    * rss bot
    * speedy spider
    * summalybot
    * virusdie crawler                   
    
3.9.0 (2020-10-26)
------------------

* weekly new bots:
    * earwigbot
    * fess
    * metadata-downloader-bot
    * page audit bot
    * plurkbot
    * r6_commentreader
    * r6_feedfetcher
    * sc_bot
    * tkbot
    * willie irc bot        

3.8.0 (2020-10-20)
------------------

* weekly new bots:
    * ag_dm_spider
    * aihitbot
    * avocetcrawler
    * b2b bot
    * checkbot
    * em-crawler
    * feedsearch-crawler
    * fullstorybot
    * krzana-rss-bot
    * mediacloud bot for open academic research
    * mlbot
    * niuebot
    * ocarinabot
    * prft-bot
    * qwantbot
    * rasabot         
    * riverbot
    * rytebot
    * sabsimbot
    * scribbr-citation-bot
    * seodiver
    * snapbot
    * solomonobot
    * temeliobot-keyword-scrapper    
    * vsusearchspider
    * your-search-bot 

3.7.0 (2020-10-06)
------------------

* new Cubot phone false positives:
	* cubot dinosaur
* new GLX phone false positives:
	* GLX Spideri
* weekly new bots:
	* ant.com beta
	* bha2r_bot
	* browserspybot
	* c-t bot
	* cms crawler
	* ioncrawl
	* js-crawler
	* k7mlwcbot
	* quora-bot
	* qwarrycrawler
	* sidetrade indexer bot
	* webzip       

3.6.0 (2020-09-28)
------------------

* new Cubot phone false positives:
	* cubot cheetah 2
* weekly new bots:
	* better uptime bot 
	* btcrawler 
	* crawler_eb_germany_2.0 
	* dle_spider.exe 
	* dyno mapper crawler 
	* flockbrain robot 
	* infoobot 
	* microadbot 
	* nesotebot 
	* reachabilitycheckbot 
	* se ranking gentle bot 
	* seobilitybot 
	* siteguru linkchecker 
	* statonlinerubot 
	* tombot 
	* viulinkcrawler 
	* webgains-bot'
	* _zbot                                                                                                                                                                                                 

3.5.0 (2020-09-21)
------------------

* new Cubot phone false positives:
	* cubot magic
	* cubot_manito
	* cubot_power
* simplify seokicks-robot match to just seokicks to catch new bot user agent
* weekly new bots:
	* applenewsbot
	* bl.uk_lddc_bot
	* dcrawl
	* dy robot
	* ezlynx
	* fast-webcrawler
	* gdark-spider
	* gethpinfo.com-bot
	* gowikibot
	* image size by siteimprove.com
	* linkcheck by siteimprove.com
	* loaderio;verification-bot
	* pingdompagespeed
	* pmoz.info odp link checker
	* refindbot
	* seebot.org
	* siteanalyzerbot
	* sitecheck-sitecrawl
	* sottopop
	* superbot
	* tineye-bot
	* webliobot	            
                                                                                                                                                                        	

3.4.0 (2020-09-14)
------------------

* update: email subject line now includes addon version
* feature: now optionally uses Monolog Logging Service addon for logging info about sent emails
* fixed missing mailto: in some email links
* new Cubot phone false positives:
	* cubot h3
	* cubot_note_s build/lmy47i
* weekly new bots:
	* 3dd trunk
	* 3w24bot
	* auto spider
	* aylien
	* bidswitchbot
	* bnf.fr_bot
	* bublupbot
	* checkmarknetwork
	* chimebot
	* cloudservermarketspider
	* curious george
	* diffbot
    * everyfeed-spider	
	* ffzbot
	* finditanswersbot
	* fyrebot
	* gigabot 
	* graydon bot
	* hrankbot
	* huaweiwebcatbot
	* hypestat
	* hyscore 
	* implisensebot
	* jasper's lil' bot'
	* jetslide
	* jpg-newsbot
	* konturbot
	* letsearchbot
	* looid.com crawler
	* magibot
	* mauibot            
	* mindupbot
	* miralinks robot                                                                                                          
	* onalyticabot
	* online-webceo-bot
	* queryseekerspider
	* randomsurfer
	* rankurbot
	* researchbot                                                                                                           
	* safednsbot
	* serptimizerbot
	* sitecheckerbotcrawler
	* somdsearchbot
	* ssblog rsscrawler
	* sserobots
	* statdom.ru
	* synthesio crawler
	* toutiaospider
	* turnitinbot
	* website-audit.be crawler
	* who.is bot
	* wikido
	* wlc pywikibot
	* x28-job-bot
	* xyz spider
	* y!j-asr
	* yetibot
	* zombiebot

3.3.0 (2020-09-07)
------------------

* added a phrase for email subject instead of hardcoding the string
* removed some unused phrases
* removed Dalvik from list of bots - it's an Android browser
* fixed missing user agent string for rssingbot
* new Cubot phone false positives
	* cubot echo
	* cubot_j3
	* cubot king kong
	* cubot max
	* cubot note plus
	* cubot_note_s
	* cubot_note_s build/mra58k
	* cubot_nova
	* cubot r9
	* cubot_x18_plus	
* lots of new bots
	* adstxtlab.com
	* anderspinkbot
	* arquivo-web-crawler
	* barkrowler
	* botw spider
	* buzzbot
	* centro ads.txt crawler
	* cispa webcrawler
	* claritybot
	* cognitiveseo.com
	* crowdtanglebot
	* dingtalkbot-linkservice
	* elmer, the thinglink imagebot
	* elisabot
	* grfzbot
	* hubspot crawler
	* hubspot url validation check
	* icc-crawler
	* jobboersebot
	* kingbot
	* knot group
	* lawinsiderbot
	* makemoneyteamworkbot
	* mastodon
	* maxpointcrawler
	* mediapartners-google
	* mediumbot-metatagfetcher
	* metajobbot
	* msiecrawler
	* neticle crawler
	* netseer crawler
	* nextcloud server crawler
	* ninjbot
	* pagething.com
	* pagepeeker
	* pandalytics
	* parsijoobot
	* pimeyes.com
	* popscreen bot
	* pulno
	* pulsepoint-ads.txt-crawler
	* ravencrawler
	* redditbot
	* rely bot
	* rssmicro.com
	* sbooksnet
	* scanmine newsspider
	* seo-audit-check-bot
	* seoclaritycrawl
	* sitelockspider
	* slack-imgproxy
	* slackbot-linkexpanding
	* snappreviewbot
	* spiderling
	* squidbot
	* stormcrawler
	* superfeedr bot
	* superpagesbot
	* tmmbot
	* trendkite-akashic-crawler
	* ucmore crawler app
	* vebidoobot
	* yellowbrandprotectionbot
	* vkrobot
	* voilabot
	* wiederfreibot
	* yacybot
	* zumbot                                                                                                                                                                                                                                                                                                                           	
	
3.2.0 (2020-09-01)
-------------------

* lots of new bots:
	* 360spider
	* adsbot
	* adstxtcrawler
	* awariorssbot
	* bitlybot
	* boardreader
	* ccbot
	* cincraw
	* clickagy intelligence bot
	* crawlson
	* crsspxlbot
	* datagnionbot
	* deskyobot
	* df bot
	* dnsresearchbot
	* duckduckgo favicons bot
	* eyeotabot
	* feedlybot
	* foocrawlerbot
	* germcrawler
	* google adwords instant
	* gumgum bot
	* hatena
	* hetrixtools
	* hubpages
	* ias_crawler
	* internet structure research project bot
	* jugendschutzprogramm-crawler
	* krzana bot
	* lightspeedsystemcrawler
	* linespider
	* livelapbot
	* lufsbot
	* moatbot
	* netestate ne crawler
	* netpeakchekerbot
	* netvibes
	* nimbostratus bot
	* nixstatsbot
	* obot
	* odklbot
	* paperlibot
	* pilicanbot
	* pleskbot
	* politecrawl
	* pubmatic crawler bot
	* rogerbot
	* scooperbot
	* screaming frog seo spider
	* semantic-visions.com
	* semanticbot
	* seolizer
	* sirdatabot
	* surdotlybot
	* tapatalk cloudsearch platform
	* tpradstxtcrawler
	* velenpublicwebcrawler
	* yisouspider
	* wp.com feedbot
	* zoombot
* added cubot smartphones to false positive list

3.1.0 (2020-08-27)
-------------------

* new bots (already!): amazonbot; petalbot; slackbot

3.0.0 (2020-08-27)
-------------------

* major update: generic bot detection
* caches list of new bots detected
* option to email list weekly
* minimum PHP version now 7.0.0
* new bots: AccompanyBot; PostmanRuntime

2.7.0 (2020-05-17)
-------------------

* lots of new bots:
	* bots from Google: https://support.google.com/webmasters/answer/1061943?hl=en
	* UptimeBot
* renamed a few ids and phrase strings
* new tool to detect bots in user agent strings

2.6.0 (2020-04-12)
-------------------

* new bots: AspiegelBot; internetnz; microsoft office; winhttp
* TelegramBot (thanks alsogamer_)

2.5.0 (2020-03-02)
-------------------

* added an option to disable the display of robot statistics in the sidebar widgets 

2.4.0 (2020-03-02)
-------------------

* new bots: 7siters; adscanner; brandverity; duckduckbot; e.ventures; exabot; httrack; just-crawling; pinterestbot; 
re-re studio; semanticscholarbot; symfony browserkit; tracemyfile; um-ln; v-bot; wget

2.3.0 (2019-11-18)
-------------------

* added curl as a robot
* show robots online in Members online and Online statistics widgets 

2.2.0 (2019-09-30)
-------------------

* merge new bot array with core array rather than clobbering it

2.1.0 (2019-09-30)
-------------------

* new bots added: ArchiveTeam; ArchiveBot; BrandVerity  
* added tool to admin area to show list of bots

2.0.0a (2018-08-12)
-------------------

* re-release with new addon_id

2.0.0 (2018-06-11)
------------------

* migrate to XF2

1.0.1 (2018-02-21)
------------------

* new bots
* new bots
* lots of new bots
* added function so we can get robot map for display in admin tools
* keys need to be lower case
* added crawler4j; linguee; linkpadbot; mixrankbot; nlnz_iaharvester; ouclicksbot; semrushbot; seokicks-robot; 
  sitesucker; statuscase/virusscanner; vegi bot; wotbox
* added BingLocalSearch
* added LTX71

1.0.0 (2016-07-11)
------------------

* first working version
