# ML-Arena challenge activity for Moodle (mod_mlarena)

Bring [ML-Arena](https://ml-arena.com) machine-learning challenges and academic
courses straight into your Moodle course. Once installed, teachers get a new
**ML-Arena challenge** entry in *Add an activity or resource*, alongside Quiz,
Assignment and the rest.

## What it does

* Adds an **activity module** so a teacher can attach an ML-Arena challenge or
  academic course to any course section.
* Students open the challenge from inside Moodle — either as a **landing page**
  with a launch button, or **embedded** in an iframe.
* For course links, a card shows the course (name, organization, dates,
  lessons, challenges) and the ML-Arena **join code** so students can
  self-enrol.
* Optionally renders the challenge's **live leaderboard** on the activity page
  (one row per participant or team, top 100), read from the public ML-Arena API.

It only reads **public**, unauthenticated ML-Arena endpoints
(`GET /api/challenges/{id}`, `GET /api/leaderboard/challenge/{id}` and
`GET /api/academic_courses/enroll/{code}`), so no API token or Moodle personal
data is sent to ML-Arena by the server. Version v1.0.0-beta4 or later is
required: v1.0.0-beta3 refuses every board that declares the `energy` or `mass`
metric formats (every code challenge's board), and older releases call routes
and keys ML-Arena removed.

## Requirements

* Moodle 4.5 (LTS) or later. Tested on 4.5, 5.1, 5.2 and 5.3, with
  PostgreSQL and MariaDB.
* Outbound HTTPS access from the Moodle server to your ML-Arena base URL
  (default `https://ml-arena.com`) for the optional metadata/leaderboard
  features. The launch button and embed work without server-side access.

## Installation

1. Copy this repository into `mod/mlarena` of your Moodle site
   (`public/mod/mlarena` on Moodle 5.1+, which moved the web root under
   `public/`):

   ```bash
   git clone https://github.com/ml-arena/moodle-mod_mlarena.git mod/mlarena
   ```

   …or download the ZIP and install it via
   *Site administration → Plugins → Install plugins*.
2. Visit *Site administration → Notifications* to run the database upgrade.
3. (Optional) Set the ML-Arena base URL and defaults under
   *Site administration → Plugins → Activity modules → ML-Arena challenge*.

## Usage

1. In a course, turn editing on and choose **Add an activity or resource →
   ML-Arena challenge**.
2. Pick **Challenge** and enter the numeric challenge id (its authors find it
   in the Studio address, the `42` in
   `https://ml-arena.com/studio/challenges/42/overview`), **or** pick **Course**
   and enter the course join code.
3. Choose whether to show it as a landing page or embedded, and whether to show
   the leaderboard.
4. Save. Students now see the activity in the course.

## Known limitations

* **Embedded display is read-only.** ML-Arena's sign-in cookie is not sent inside
  an iframe on another site, so learners browse the embedded page signed out. A
  button above the embed opens ML-Arena in a new tab to sign in and submit; use
  the landing page whenever learners must sign in to submit or join a team.
* **Only public challenges show details and a leaderboard.** An open challenge
  must be public; a course challenge shows only while its ML-Arena course is
  public. A challenge of a private course (the usual class) shows "This
  challenge is not public on ML-Arena": link its course with a **Course (join
  code)** activity instead, which works for every course.
* **A course challenge's board shows no names.** The plugin reads ML-Arena
  anonymously, never as a member of the course, so the board shows ranks and
  scores (and *Passed* when the course sets a bar) without participants. The
  names are on ML-Arena, for members of the course.
* **No grade or identity link.** Learners use their own ML-Arena account. Moodle
  completion tracks views only, and no score is sent to the gradebook. A cohort
  board is the board of a challenge of the cohort's ML-Arena course.
* **A course link opens the ML-Arena enrolment page.** The lessons stay on
  ML-Arena.
* The plugin ships English strings only; translations come through AMOS once
  the plugin is in the Moodle Plugins directory.

## Privacy

The plugin stores only the teacher's configuration in Moodle. It does not store
personal data and does not automatically transmit Moodle personal data to
ML-Arena. See `classes/privacy/provider.php` for the declared external-service
metadata.

## Contributing / issues

* Source: <https://github.com/ml-arena/moodle-mod_mlarena>
* Issues: <https://github.com/ml-arena/moodle-mod_mlarena/issues>

Please report bugs and feature requests via the issue tracker above.

## License

2026 ML-Arena.

This program is free software: you can redistribute it and/or modify it under
the terms of the GNU General Public License as published by the Free Software
Foundation, either version 3 of the License, or (at your option) any later
version. See [LICENSE](LICENSE) for details.
