# Changelog

All notable changes to mod_mlarena are documented here.

## v1.0.0-rc1 (2026-12-03)

Release candidate for the Moodle Plugins directory. No change for teachers or
learners beyond the privacy text; the database upgrade drops one unused column.

* Supports Moodle 4.5 (LTS), 5.1, 5.2 and 5.3 (LTS)
  (`$plugin->supported = [405, 503]`). CI tests each branch at its lowest and
  highest supported PHP, on PostgreSQL 17, and on MariaDB 11.4 for 4.5 and 5.3.
  5.0 is no longer tested: its security support ended on 2026-10-05.
* The upgrade drops the `leaderboardcourseid` column, unused since
  v1.0.0-beta4. Backups no longer carry it; restoring an older backup that
  does still works (the field is ignored).
* Removed the legacy `$plugin->cron` key from `version.php`.
* The privacy metadata says that, in embedded display, the learner's browser
  loads ML-Arena directly, so ML-Arena receives the request data any website
  receives (IP address, user agent).
* When the Moodle server gets no HTTP answer from ML-Arena (no outbound access,
  a timeout, or a host the site's cURL security blocks), the page shows its
  notice without a developer debugging message: that is a supported setup.
  An HTTP error status or an unexpected payload still emits one.
* Behat coverage (`tests/behat/course_link.feature`): a course link shows the
  enrol button, the join code and the "could not be loaded" notice with
  ML-Arena unreachable.
* README: the `public/` web root came with Moodle 5.1, not 5.0.

## v1.0.0-beta4 (2026-12-02)

Since 2026-11-20 every code challenge's board declares an `energy` and a `mass`
metric, formats v1.0.0-beta3 does not know, so v1.0.0-beta3 shows "The
leaderboard could not be loaded" on those boards. Upgrade required.

* Leaderboard values in the `energy` format (Wh) read in mWh / Wh / kWh, and in
  the `mass` format (g) in mg / g / kg: the largest unit the value reaches, one
  unit up when rounding reaches 1000, as on ML-Arena.
* A format the plugin does not know reads as a plain number at its precision
  (its unit in the header) instead of refusing the board. Only an envelope
  without exactly one ranking descriptor, or with missing keys, is refused.
* The platform energy cell also shows the row's CO₂e when the board hides the
  `co2e` descriptor, as on ML-Arena (new `co2ecompanion` string).
* A whole byte size drops its decimals ("100 MB"), as on ML-Arena.
* Removed the *Episodes* column (`n_episodes_total`, 0 on every board but
  reinforcement-learning ones): the metric descriptors carry what a board shows.
  Removed the now unused `episodes` language string.
* The board of a course challenge withholds the names from the plugin
  (`course_context.names_withheld`): the *Participant* and *Submission* columns
  are left out and a note says the names are shown on ML-Arena to members of
  the course. When the course sets a bar, a *Passed* column shows each row's
  `passed`.
* The leaderboard is requested without `course_id`: a course challenge's board
  is always its class, and an open challenge refuses any `course_id` (a 400,
  so the board did not render). The *ML-Arena course id* field is removed from
  the form; the `leaderboardcourseid` column stays in the database, no longer
  read nor written (no upgrade step). Removed the `leaderboardcourseid` and
  `leaderboardcourseid_help` language strings.
* A challenge the API does not show (404: a draft, or a challenge of a private
  or archived course) says so, and points to the *Course (join code)* link,
  instead of the generic notice; its board is not requested. Any other failure
  (network, server error, unexpected payload) shows a "could not be loaded"
  notice. The launch button renders in every case.
* A challenge whose details say it has no leaderboard
  (`capabilities.leaderboard` false: an exercise set) shows no board.
* A course link shows a card read from `GET /api/academic_courses/enroll/{code}`
  above the enrol button: the course name, its organization, dates, lesson
  count, description and challenges. An unknown join code (404) and an ended or
  archived course (410) each say so. New `course` cache (900 s).
* Embedded display: a button above the iframe opens ML-Arena in a new tab to
  sign in and submit (or enrol), since ML-Arena's session cookie is not sent
  inside another site's iframe. The *Display* help says the embed is
  read-only. Removed the `embedfallback` language string.
* An activity that stored an embed height of 0 (saved in landing-page mode)
  draws the site default height, and a new save stores the site default.
* The *Challenge id* help says where an author finds the id (the Studio
  address). Launch links stay on `/viewchallenge/{id}`, which ML-Arena
  redirects to the challenge page for good (a challenge's slug changes on
  rename, its id never does).
* The join code field also takes the enrolment link
  (`https://ml-arena.com/enroll/CODE`): the code is its last path segment.
  beta3 stripped the link's punctuation into one invalid code.
* Fixed `mod_form.php` reading `$CFG` without `global $CFG`.
* The privacy metadata says the challenge id or join code is what is sent.

## v1.0.0-beta3 (2026-10-02)

ML-Arena's score model (2026-10-02) removed the leaderboard keys v1.0.0-beta2
reads, so v1.0.0-beta2 shows "The leaderboard could not be loaded". Upgrade
required.

* The leaderboard columns come from the envelope's `challenge.metrics`
  descriptors: the ranking descriptor (`is_ranking`) first, then every other
  `visible` one, in declaration order. Each column is headed by the
  descriptor's `label` (plus its `unit`, except for currency).
* A row's ranking value is its `score`; any other column reads
  `metrics[key]`. Values are formatted by the descriptor's `format`
  (`number`, `integer`, `percent`, `seconds`, `bytes`, `currency`), `unit`
  and `precision`, as on ML-Arena.
* Removed reads: `challenge.is_elo_score`, `challenge.metric`,
  `challenge.frontend_precision`, row `mean_reward` and `elo_score`. A rated
  (Elo) challenge declares a `rating` descriptor, so it needs no special case.
* An envelope without exactly one ranking descriptor, or with a format the
  plugin cannot display, is refused (the activity shows the "could not be
  loaded" notice).
* Removed the now unused `elo` and `score` language strings.

## v1.0.0-beta2 (2026-09-24)

ML-Arena renamed *competitions* to *challenges* and removed the old API routes,
so v1.0.0-beta can no longer load challenge details or leaderboards. Upgrade
required.

* Challenge details are read from `GET /api/challenges/{id}` (was
  `/api/competitions/{id}`); the thumbnail is now loaded from the ML-Arena site
  instead of the Moodle site.
* The leaderboard is read from `GET /api/leaderboard/challenge/{id}` (was
  `/api/leaderboard/competition/{id}`). The response is one envelope object:
  the metric, Elo flag and precision come from its `challenge` block, the rows
  from `leaders` (snake_case keys).
* The leaderboard shows one row per participant or team (`aggregate=user`, as on
  ML-Arena) and at most 100 rows, with a note when the board is longer.
* The *Agent* column is now *Submission*.
* Launch links point to `/viewchallenge/{id}` (was `/viewcompetition/{id}`).
* UI and help texts say *challenge*; the activity is named *ML-Arena challenge*.
  The database fields and stored values (`competitionid`, `reftype = competition`)
  are unchanged, so existing activities and backups keep working without an
  upgrade step.
* Added the missing cache definition strings; the metadata cache is renamed
  `challenge`.
* PHPUnit coverage of the API client routes and the leaderboard rendering.

## v1.0.0-beta (2026-07-01)

Initial release.

* Activity module that appears in the *Add an activity or resource* chooser.
* Link an ML-Arena competition (by id) or academic course (by join code).
* Landing-page or embedded (iframe) display.
* Optional public leaderboard rendering, with optional ML-Arena course filter.
* Site-level settings for base URL, request timeout and modedit defaults.
* Backup/restore and privacy (external-service metadata) support.
* PHPUnit coverage of the library functions.
