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

namespace mod_mlarena\output;

use mod_mlarena\local\client;
use mod_mlarena\local\metric_format;
use html_writer;
use moodle_url;

/**
 * Renderer for the mod_mlarena plugin.
 *
 * Whatever the ML-Arena API answers, the launch button (or the embed) renders:
 * it needs no server-side access.
 *
 * @package    mod_mlarena
 * @copyright  2026 ML-Arena <contact@ml-arena.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class renderer extends \plugin_renderer_base {
    /** @var int Challenge names listed on a course card; the rest are counted. */
    protected const COURSE_CHALLENGES_SHOWN = 5;

    /**
     * The API client.
     *
     * @return client
     */
    protected function get_client(): client {
        return new client();
    }

    /**
     * Render the whole activity page body.
     *
     * @param \stdClass  $mlarena   The instance record.
     * @param \stdClass  $cm        The course module record.
     * @param moodle_url $targeturl The public ML-Arena URL for this instance.
     * @return string HTML.
     */
    public function render_activity($mlarena, $cm, moodle_url $targeturl): string {
        global $CFG;
        require_once($CFG->dirroot . '/mod/mlarena/locallib.php');

        $out = '';

        $intro = mlarena_get_intro($mlarena, $cm);
        if ($intro !== '') {
            $out .= html_writer::div($intro, 'mod-mlarena-intro');
        }

        // Challenge or course details read from the API, and whether the board can be shown.
        $showleaderboard = false;
        if ($mlarena->reftype === MLARENA_REF_COURSE) {
            if (!empty($mlarena->joincode)) {
                $out .= $this->render_course_card((string)$mlarena->joincode);
            }
        } else if (!empty($mlarena->competitionid)) {
            $result = $this->get_client()->get_challenge((int)$mlarena->competitionid);
            $out .= $this->render_challenge_card($result);
            $showleaderboard = !empty($mlarena->showleaderboard)
                && $result['status'] !== client::STATUS_NOTFOUND
                && ($result['status'] !== client::STATUS_OK || client::has_leaderboard($result['data']));
        }

        // Launch button or embedded iframe.
        if ((int)$mlarena->display === MLARENA_DISPLAY_EMBED) {
            $out .= $this->render_embed($mlarena, $targeturl);
        } else {
            $out .= $this->render_launch($mlarena, $targeturl);
        }

        if ($showleaderboard) {
            $out .= $this->render_leaderboard((int)$mlarena->competitionid);
        }

        return html_writer::div($out, 'mod-mlarena');
    }

    /**
     * Render the launch call to action.
     *
     * @param \stdClass  $mlarena
     * @param moodle_url $targeturl
     * @return string HTML.
     */
    protected function render_launch($mlarena, moodle_url $targeturl): string {
        $label = $mlarena->reftype === MLARENA_REF_COURSE
            ? get_string('opencourse', 'mlarena')
            : get_string('openchallenge', 'mlarena');

        $button = html_writer::link($targeturl, $label, [
            'class' => 'btn btn-primary btn-lg',
            'target' => '_blank',
            'rel' => 'noopener noreferrer',
        ]);

        $body = html_writer::div($button, 'mod-mlarena-launch mt-2 mb-2');

        // For a course reference, surface the join code so learners can self-enrol.
        if ($mlarena->reftype === MLARENA_REF_COURSE && !empty($mlarena->joincode)) {
            $code = html_writer::tag('code', s($mlarena->joincode), ['class' => 'mod-mlarena-joincode']);
            $body .= html_writer::div(
                get_string('joincodehint', 'mlarena', $code),
                'mod-mlarena-joincode-hint text-muted'
            );
        }

        return $body;
    }

    /**
     * Render the embedded iframe, under a button that opens ML-Arena in a new tab.
     *
     * ML-Arena's session cookie is not sent inside an iframe on another site,
     * so the embed is read-only: signing in, submitting or enrolling happens
     * in the new tab.
     *
     * @param \stdClass  $mlarena
     * @param moodle_url $targeturl
     * @return string HTML.
     */
    protected function render_embed($mlarena, moodle_url $targeturl): string {
        $label = $mlarena->reftype === MLARENA_REF_COURSE
            ? get_string('embedopencourse', 'mlarena')
            : get_string('embedopenchallenge', 'mlarena');
        $button = html_writer::link($targeturl, $label, [
            'class' => 'btn btn-primary',
            'target' => '_blank',
            'rel' => 'noopener noreferrer',
        ]);

        $iframe = html_writer::tag('iframe', '', [
            'src' => $targeturl->out(false),
            'width' => '100%',
            'height' => mlarena_get_iframeheight($mlarena),
            'class' => 'mod-mlarena-iframe',
            'title' => format_string($mlarena->name),
            'allowfullscreen' => 'allowfullscreen',
            'loading' => 'lazy',
        ]);

        return html_writer::div(
            html_writer::div($button, 'mod-mlarena-embed-open mb-2') . $iframe,
            'mod-mlarena-embed'
        );
    }

    /**
     * Render a small metadata card for a challenge, or why it cannot be shown.
     *
     * @param array $result The client's get_challenge() result.
     * @return string HTML.
     */
    protected function render_challenge_card(array $result): string {
        if ($result['status'] === client::STATUS_NOTFOUND) {
            return $this->output->notification(get_string('challengenotpublic', 'mlarena'), 'warning');
        }
        if ($result['status'] !== client::STATUS_OK) {
            return $this->output->notification(get_string('detailsunavailable', 'mlarena'), 'warning');
        }
        $challenge = $result['data'];
        if ($challenge['name'] === '') {
            return '';
        }

        $title = html_writer::tag('h3', s($challenge['name']), ['class' => 'mod-mlarena-comp-title']);

        $body = '';
        if (!empty($challenge['miniature']) && is_string($challenge['miniature'])) {
            // The API serves `miniature` as a path on the ML-Arena site, not on this Moodle site.
            $img = html_writer::empty_tag('img', [
                'src' => (new moodle_url(mlarena_get_base_url() . $challenge['miniature']))->out(false),
                'alt' => s($challenge['name']),
                'class' => 'mod-mlarena-comp-thumb',
            ]);
            $body .= html_writer::div($img, 'mod-mlarena-comp-thumb-wrap');
        }
        if (!empty($challenge['description']) && is_string($challenge['description'])) {
            // Description is plain text from the API; escape and preserve line breaks.
            $body .= html_writer::div(nl2br(s($challenge['description'])), 'mod-mlarena-comp-desc');
        }

        return html_writer::div($title . $body, 'mod-mlarena-comp-card card p-3 mb-3');
    }

    /**
     * Render a card for an ML-Arena course, from its join code's public preview, or why it cannot be shown.
     *
     * @param string $joincode The course join code.
     * @return string HTML.
     */
    protected function render_course_card(string $joincode): string {
        $result = $this->get_client()->get_course_enrollment($joincode);
        switch ($result['status']) {
            case client::STATUS_NOTFOUND:
                return $this->output->notification(get_string('coursenotfound', 'mlarena'), 'warning');
            case client::STATUS_GONE:
                return $this->output->notification(get_string('courseended', 'mlarena'), 'warning');
            case client::STATUS_OK:
                break;
            default:
                return $this->output->notification(get_string('detailsunavailable', 'mlarena'), 'warning');
        }
        $info = $result['data'];
        $course = $info['course'];

        $body = html_writer::tag('h3', s($course['name']), ['class' => 'mod-mlarena-comp-title']);

        $facts = [];
        if (!empty($course['organization']['name']) && is_string($course['organization']['name'])) {
            $facts[] = get_string('courseorganization', 'mlarena', s($course['organization']['name']));
        }
        $start = self::date_text($course['start_date'] ?? null);
        $end = self::date_text($course['end_date'] ?? null);
        if ($start !== null && $end !== null) {
            $facts[] = get_string('coursedates', 'mlarena', (object)['start' => $start, 'end' => $end]);
        } else if ($start !== null) {
            $facts[] = get_string('coursestarts', 'mlarena', $start);
        } else if ($end !== null) {
            $facts[] = get_string('courseends', 'mlarena', $end);
        }
        if (isset($info['lesson_count']) && is_int($info['lesson_count'])) {
            $facts[] = get_string('courselessons', 'mlarena', $info['lesson_count']);
        }
        if ($facts) {
            $body .= html_writer::div(implode(' · ', $facts), 'mod-mlarena-course-facts text-muted mb-2');
        }

        if (!empty($course['description']) && is_string($course['description'])) {
            // Description is plain text from the API; escape and preserve line breaks.
            $body .= html_writer::div(nl2br(s($course['description'])), 'mod-mlarena-comp-desc');
        }

        $names = isset($info['challenge_names']) && is_array($info['challenge_names'])
            ? array_values(array_filter($info['challenge_names'], 'is_string'))
            : [];
        if ($names) {
            $items = array_map('s', array_slice($names, 0, self::COURSE_CHALLENGES_SHOWN));
            $more = count($names) - count($items);
            if ($more > 0) {
                $items[] = get_string('coursechallengesmore', 'mlarena', $more);
            }
            $body .= html_writer::div(get_string('coursechallenges', 'mlarena'), 'mod-mlarena-course-challenges-title mt-2')
                . html_writer::alist($items, ['class' => 'mod-mlarena-course-challenges']);
        }

        return html_writer::div($body, 'mod-mlarena-comp-card card p-3 mb-3');
    }

    /**
     * A calendar date from the API (`YYYY-MM-DD`) in the user's language, or null.
     *
     * @param mixed $date The served date, or null.
     * @return string|null
     */
    protected static function date_text($date): ?string {
        if (!is_string($date)) {
            return null;
        }
        // A calendar date, not an instant: read and shown in UTC so it never shifts a day.
        $parsed = \DateTimeImmutable::createFromFormat('!Y-m-d', $date, new \DateTimeZone('UTC'));
        if ($parsed === false || $parsed->format('Y-m-d') !== $date) {
            return null;
        }
        return userdate($parsed->getTimestamp(), get_string('strftimedate', 'langconfig'), 'UTC');
    }

    /**
     * Render the challenge leaderboard as a table.
     *
     * Reads the backend's leaderboard envelope: the columns from its
     * `challenge.metrics` descriptors (the ranking descriptor first, then
     * every other `visible` one, in declaration order), the rows from
     * `leaders`. A row's ranking value is its `score`, any other value is
     * `metrics[key]`; each is formatted by its descriptor. On a course
     * challenge's board, the names are withheld from this plugin (the
     * Participant and Submission columns are left out, with a note), and a
     * row carries `passed` when the course sets a bar (a Passed column).
     *
     * @param int $challengeid
     * @return string HTML.
     */
    protected function render_leaderboard(int $challengeid): string {
        $result = $this->get_client()->get_leaderboard($challengeid);

        $heading = html_writer::tag('h3', get_string('leaderboard', 'mlarena'), ['class' => 'mod-mlarena-lb-title mt-3']);

        if ($result['status'] === client::STATUS_NOTFOUND) {
            return $heading . $this->output->notification(get_string('challengenotpublic', 'mlarena'), 'warning');
        }
        if ($result['status'] !== client::STATUS_OK) {
            return $heading . $this->output->notification(get_string('leaderboardunavailable', 'mlarena'), 'warning');
        }
        $envelope = $result['data'];
        $rows = $envelope['leaders'];
        if (count($rows) === 0) {
            return $heading . html_writer::div(get_string('leaderboardempty', 'mlarena'), 'text-muted');
        }

        $withheld = client::names_withheld($envelope);
        $haspassed = false;
        foreach ($rows as $row) {
            if (isset($row['passed']) && is_bool($row['passed'])) {
                $haspassed = true;
                break;
            }
        }
        $ranking = client::ranking_spec($envelope);
        $others = array_values(array_filter($envelope['challenge']['metrics'], function (array $spec): bool {
            return $spec['visible'] === true && $spec['is_ranking'] !== true;
        }));

        $table = new \html_table();
        $table->head = [get_string('rank', 'mlarena')];
        if (!$withheld) {
            $table->head[] = get_string('participant', 'mlarena');
            $table->head[] = get_string('submission', 'mlarena');
        }
        $table->head[] = s(metric_format::header($ranking));
        foreach ($others as $spec) {
            $table->head[] = s(metric_format::header($spec));
        }
        if ($haspassed) {
            $table->head[] = get_string('passed', 'mlarena');
        }
        $table->attributes['class'] = 'generaltable mod-mlarena-leaderboard';

        foreach ($rows as $row) {
            $cells = [(int)$row['rank']];
            if (!$withheld) {
                $cells[] = !empty($row['team_name']) ? s($row['team_name']) : s($row['username'] ?? '');
                $cells[] = s($row['submission_name'] ?? '');
            }
            $cells[] = s(metric_format::format($row['score'], $ranking));
            foreach ($others as $spec) {
                $value = isset($row['metrics']) && is_array($row['metrics']) && array_key_exists($spec['key'], $row['metrics'])
                    ? $row['metrics'][$spec['key']]
                    : null;
                $text = metric_format::format($value, $spec);
                $companion = metric_format::footprint_companion($envelope['challenge']['metrics'], $spec);
                $extra = $companion !== null ? ($row['metrics'][$companion['key']] ?? null) : null;
                if ($extra !== null) {
                    $text .= ' ' . get_string('co2ecompanion', 'mlarena', metric_format::format($extra, $companion));
                }
                $cells[] = s($text);
            }
            if ($haspassed) {
                $passed = $row['passed'] ?? null;
                $cells[] = is_bool($passed) ? get_string($passed ? 'yes' : 'no') : '-';
            }
            $table->data[] = $cells;
        }

        $out = $heading . html_writer::table($table);
        if ($withheld) {
            $out .= html_writer::div(get_string('leaderboardnameswithheld', 'mlarena'), 'mod-mlarena-lb-withheld text-muted');
        }
        if ($envelope['total'] > count($rows)) {
            $out .= html_writer::div(
                get_string('leaderboardtruncated', 'mlarena', (object)['shown' => count($rows), 'total' => $envelope['total']]),
                'mod-mlarena-lb-truncated text-muted'
            );
        }
        return $out;
    }
}
