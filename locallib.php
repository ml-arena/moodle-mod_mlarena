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
 * Internal helpers for the mod_mlarena plugin.
 *
 * @package    mod_mlarena
 * @copyright  2026 ML-Arena <contact@ml-arena.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/** Display the activity as a Moodle landing page with a launch button. */
define('MLARENA_DISPLAY_PAGE', 0);

/** Display the ML-Arena page embedded in an iframe. */
define('MLARENA_DISPLAY_EMBED', 1);

/**
 * Reference type: an ML-Arena challenge.
 *
 * The stored value (and the `competitionid` field that goes with it) keeps the
 * name ML-Arena used before it renamed competitions to challenges, so existing
 * activities and backups stay valid without an upgrade step.
 */
define('MLARENA_REF_COMPETITION', 'competition');

/** Reference type: an ML-Arena academic course (join code). */
define('MLARENA_REF_COURSE', 'course');

/**
 * Return the configured ML-Arena base URL (no trailing slash).
 *
 * @return string
 */
function mlarena_get_base_url() {
    $baseurl = get_config('mod_mlarena', 'baseurl');
    if (empty($baseurl)) {
        // Sensible default so the plugin works out of the box against production.
        $baseurl = 'https://ml-arena.com';
    }
    return rtrim($baseurl, '/');
}

/** Embed height in pixels when neither the activity nor the site sets one. */
define('MLARENA_DEFAULT_IFRAMEHEIGHT', 720);

/**
 * Build the public ML-Arena URL a learner should be sent to for this instance.
 *
 * A course link opens the course's enrolment page, `/enroll/{joincode}`. A
 * challenge link opens `/viewchallenge/{id}`, which ML-Arena redirects for
 * good to the challenge page, `/challenges/{slug}`. The slug is not used
 * here: ML-Arena re-mints it on every rename, the id never changes.
 *
 * @param stdClass $mlarena The mlarena instance record.
 * @return moodle_url|null   The target URL, or null if the instance is not fully configured.
 */
function mlarena_get_target_url($mlarena) {
    $base = mlarena_get_base_url();

    if ($mlarena->reftype === MLARENA_REF_COURSE) {
        if (empty($mlarena->joincode)) {
            return null;
        }
        return new moodle_url($base . '/enroll/' . rawurlencode($mlarena->joincode));
    }

    if (empty($mlarena->competitionid)) {
        return null;
    }
    return new moodle_url($base . '/viewchallenge/' . (int)$mlarena->competitionid);
}

/**
 * The site default embed height: the `iframeheight` setting, or 720 pixels when it is unset or not positive.
 *
 * @return int Pixels.
 */
function mlarena_get_default_iframeheight() {
    $height = (int)get_config('mod_mlarena', 'iframeheight');
    return $height > 0 ? $height : MLARENA_DEFAULT_IFRAMEHEIGHT;
}

/**
 * The embed height of an instance: its own when positive, else the site default.
 *
 * An activity saved in landing-page mode may have stored 0, so a later switch
 * to embedded display must not draw a 0 px iframe.
 *
 * @param stdClass $mlarena The mlarena instance record.
 * @return int Pixels.
 */
function mlarena_get_iframeheight($mlarena) {
    $height = (int)($mlarena->iframeheight ?? 0);
    return $height > 0 ? $height : mlarena_get_default_iframeheight();
}

/**
 * Return the activity intro rendered as HTML, or the empty string.
 *
 * @param stdClass $mlarena The mlarena instance record.
 * @param stdClass $cm      The course module record.
 * @return string
 */
function mlarena_get_intro($mlarena, $cm) {
    if (empty($mlarena->intro)) {
        return '';
    }
    return format_module_intro('mlarena', $mlarena, $cm->id);
}

/**
 * The join code in what a teacher pasted: a bare code, or an enrolment link such as
 * `https://ml-arena.com/enroll/ABC123` (its last path segment).
 *
 * @param string $input The submitted value.
 * @return string The code (letters, digits, `-` and `_`), or '' when there is none.
 */
function mlarena_parse_joincode(string $input): string {
    $input = trim($input);
    $path = parse_url($input, PHP_URL_PATH);
    if (is_string($path) && strpos($input, '/') !== false) {
        $segments = array_values(array_filter(explode('/', $path), 'strlen'));
        $input = $segments ? end($segments) : '';
    }
    return clean_param($input, PARAM_ALPHANUMEXT);
}
