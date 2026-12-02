<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * English strings for the mod_mlarena plugin.
 *
 * @package    mod_mlarena
 * @copyright  2026 ML-Arena <contact@ml-arena.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['cachedef_challenge'] = 'Challenge details fetched from the ML-Arena API';
$string['cachedef_course'] = 'ML-Arena course previews fetched from the ML-Arena API';
$string['cachedef_leaderboard'] = 'Challenge leaderboards fetched from the ML-Arena API';
$string['challengeid'] = 'Challenge id';
$string['challengeid_help'] = 'The numeric id of the ML-Arena challenge. Its authors find it in the Studio address of the challenge on ML-Arena: in https://ml-arena.com/studio/challenges/42/overview the id is 42.

Only a public challenge shows its details and leaderboard here: an open challenge, or a challenge of a public ML-Arena course. For a challenge of a private course, add a **Course (join code)** activity instead.';
$string['challengenotpublic'] = 'This challenge is not public on ML-Arena. A challenge of a private course cannot be shown here: link its course with a Course (join code) activity instead.';
$string['co2ecompanion'] = '{$a} CO₂e';
$string['coursechallenges'] = 'Challenges';
$string['coursechallengesmore'] = 'and {$a} more';
$string['coursedates'] = 'From {$a->start} to {$a->end}';
$string['courseended'] = 'This ML-Arena course has ended or is archived.';
$string['courseends'] = 'Ends on {$a}';
$string['courselessons'] = 'Lessons: {$a}';
$string['coursenotfound'] = 'This join code is not known on ML-Arena.';
$string['courseorganization'] = 'Run by {$a}';
$string['coursestarts'] = 'Starts on {$a}';
$string['detailsunavailable'] = 'The details could not be loaded from ML-Arena right now. Please try again later.';
$string['display_embed'] = 'Embedded in the page';
$string['display_page'] = 'Landing page with launch button';
$string['displayselect'] = 'Display';
$string['displayselect_help'] = 'How the challenge or course is shown:

* **Landing page** - a page in Moodle with a button that opens ML-Arena in a new tab.
* **Embedded** - the ML-Arena page is shown read-only inside the activity page. ML-Arena does not keep learners signed in inside another site\'s page, so learners open ML-Arena in a new tab (a button above the embed) to sign in, submit or enrol.';
$string['embedopenchallenge'] = 'Open in ML-Arena (new tab) to sign in and submit';
$string['embedopencourse'] = 'Open in ML-Arena (new tab) to sign in and enrol';
$string['error_challengeid_required'] = 'Enter a valid numeric challenge id.';
$string['error_iframeheight'] = 'Enter an embed height of at least 200 pixels.';
$string['error_joincode_required'] = 'Enter the course join code.';
$string['iframeheight'] = 'Embed height (pixels)';
$string['iframeheight_help'] = 'Height in pixels of the embedded iframe when the display type is set to embedded.';
$string['joincode'] = 'Course join code';
$string['joincode_help'] = 'The join code of the ML-Arena course, or its enrolment link (the code is taken from it). Students visiting the activity are sent to the ML-Arena enrolment page for this code.';
$string['joincodehint'] = 'Use the join code {$a} to enrol on ML-Arena.';
$string['leaderboard'] = 'Leaderboard';
$string['leaderboardempty'] = 'No entries on the leaderboard yet.';
$string['leaderboardheader'] = 'Leaderboard';
$string['leaderboardnameswithheld'] = 'Names are shown on ML-Arena to members of the course.';
$string['leaderboardtruncated'] = 'Showing the top {$a->shown} of {$a->total} entries. The full leaderboard is on ML-Arena.';
$string['leaderboardunavailable'] = 'The leaderboard could not be loaded right now. Please try again later.';
$string['mlarena:addinstance'] = 'Add a new ML-Arena activity';
$string['mlarena:view'] = 'View an ML-Arena activity';
$string['modulename'] = 'ML-Arena challenge';
$string['modulename_help'] = 'The ML-Arena activity lets you embed a machine learning challenge or academic course hosted on ML-Arena directly in your course.

Add the activity, choose whether you are linking a challenge or a course, and enter the challenge id or course join code from ML-Arena. Students then open (or view embedded) the challenge from within Moodle, and you can optionally show the live leaderboard on the activity page.';
$string['modulename_link'] = 'mod/mlarena/view';
$string['modulenameplural'] = 'ML-Arena challenges';
$string['noinstances'] = 'There are no ML-Arena activities in this course.';
$string['notconfigured'] = 'This ML-Arena activity has not been fully configured yet. A teacher needs to edit it and set the challenge id or course join code.';
$string['openchallenge'] = 'Open challenge on ML-Arena';
$string['opencourse'] = 'Open course on ML-Arena';
$string['participant'] = 'Participant';
$string['passed'] = 'Passed';
$string['pluginadministration'] = 'ML-Arena activity administration';
$string['pluginname'] = 'ML-Arena challenge';
$string['privacy:metadata:mlarena_platform'] = 'This activity links to the external ML-Arena platform. The Moodle server sends no personal data to ML-Arena: it only reads public challenge, leaderboard and course information from the ML-Arena API. In embedded display, the activity page loads ML-Arena in an iframe, so the learner\'s browser requests ML-Arena directly and ML-Arena receives what any website receives from a visitor, such as the IP address and the browser\'s user agent. When a learner opens a challenge or course on ML-Arena, they use ML-Arena directly, and any account they use there is governed by ML-Arena\'s own privacy policy.';
$string['privacy:metadata:mlarena_platform:querystring'] = 'The ML-Arena challenge id or course join code entered by the teacher (not any Moodle user data) is sent to the public ML-Arena API to show the challenge, its leaderboard or the course.';
$string['rank'] = 'Rank';
$string['reftype'] = 'Link type';
$string['reftype_challenge'] = 'Challenge';
$string['reftype_course'] = 'Course (join code)';
$string['reftype_help'] = 'Choose what this activity points to:

* **Challenge** - a single ML-Arena challenge, identified by its numeric id.
* **Course** - an ML-Arena academic course that students self-enrol into with a join code.';
$string['setting_baseurl'] = 'ML-Arena base URL';
$string['setting_baseurl_desc'] = 'Base URL of the ML-Arena platform used to build links and to call the public API. The default is https://ml-arena.com.';
$string['setting_requesttimeout'] = 'API request timeout (seconds)';
$string['setting_requesttimeout_desc'] = 'Maximum time in seconds to wait for the ML-Arena API when fetching challenge details or the leaderboard.';
$string['showleaderboard'] = 'Show leaderboard on the activity page';
$string['showleaderboard_help'] = 'When enabled, the ML-Arena leaderboard for the challenge is fetched and displayed on the activity page, one row per participant or team. Only available for challenge links. On a challenge of an ML-Arena course, the names are shown on ML-Arena only, to members of the course: the activity page shows the ranks and scores.';
$string['submission'] = 'Submission';
