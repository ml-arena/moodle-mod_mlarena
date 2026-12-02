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

namespace mod_mlarena\local;

/**
 * Thin read-only client for the public ML-Arena REST API.
 *
 * Only unauthenticated GET endpoints are used, so no token or personal data
 * ever leaves the Moodle site through this client. Responses are cached in a
 * short-lived application cache to avoid hammering the API when many learners
 * open the same activity at once.
 *
 * Each fetch returns a result: `['status' => one of the STATUS_* constants,
 * 'data' => the decoded payload, or null unless the status is STATUS_OK]`.
 *
 * @package    mod_mlarena
 * @copyright  2026 ML-Arena <contact@ml-arena.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class client {
    /** @var string The API answered with the expected payload, in the result's `data`. */
    public const STATUS_OK = 'ok';

    /**
     * @var string The route answered 404: the challenge does not exist, or an anonymous
     * caller may not see it (a draft, or a challenge of a private or archived course).
     */
    public const STATUS_NOTFOUND = 'notfound';

    /** @var string The route answered 410: the ML-Arena course has ended or is archived (course join code). */
    public const STATUS_GONE = 'gone';

    /** @var string Any other failure: network, another non-2xx status, an undecodable or unexpected payload. */
    public const STATUS_ERROR = 'error';

    /** @var int Leaderboard rows requested from the API (the envelope's `total` still counts every row). */
    public const LEADERBOARD_LIMIT = 100;

    /** @var string Base URL of the ML-Arena site, without a trailing slash. */
    protected $baseurl;

    /** @var int Request timeout in seconds. */
    protected $timeout;

    /**
     * Constructor.
     *
     * @param string|null $baseurl Base URL override. Falls back to the plugin setting.
     */
    public function __construct(?string $baseurl = null) {
        global $CFG;
        require_once($CFG->dirroot . '/mod/mlarena/locallib.php');

        $this->baseurl = $baseurl !== null ? rtrim($baseurl, '/') : mlarena_get_base_url();
        $timeout = (int)get_config('mod_mlarena', 'requesttimeout');
        $this->timeout = $timeout > 0 ? $timeout : 10;
    }

    /**
     * Fetch challenge metadata: GET /api/challenges/{id}.
     *
     * The response is the backend's `ChallengeDetailOut`; this plugin reads
     * `name`, `description`, `miniature` (a path on the ML-Arena site) and
     * `capabilities.leaderboard` (see has_leaderboard()).
     *
     * @param int $challengeid The ML-Arena challenge id.
     * @return array The result (see the class comment); `data` is the challenge.
     */
    public function get_challenge(int $challengeid): array {
        if ($challengeid <= 0) {
            return self::result(self::STATUS_ERROR);
        }

        $cache = \cache::make('mod_mlarena', 'challenge');
        $cached = $cache->get($challengeid);
        if ($cached !== false) {
            return $cached;
        }

        $path = '/api/challenges/' . $challengeid;
        $result = $this->get_json($path);
        if ($result['status'] === self::STATUS_OK && (!isset($result['data']['name']) || !is_string($result['data']['name']))) {
            debugging('mod_mlarena: unexpected payload from ' . $path . '.', DEBUG_DEVELOPER);
            $result = self::result(self::STATUS_ERROR);
        }
        // A failure is cached too, to avoid repeated failing calls.
        $cache->set($challengeid, $result);
        return $result;
    }

    /**
     * Fetch a challenge leaderboard: GET /api/leaderboard/challenge/{id}.
     *
     * The response is the backend's `LeaderboardEnvelope`, one JSON object:
     * `challenge` (what every row shares: `metrics`, the ordered list of
     * metric descriptors, exactly one of them `is_ranking`, and
     * `window_days`), `total` (every ranked row), `leaders` (the first rows:
     * `rank`, `username`, `team_name`, `submission_name`, `score` = the
     * ranking descriptor's value, `metrics` = every declared key's value,
     * ...), `me`, `around`, `matches` and, on a course challenge's board
     * only, `course_context` (`course_id`, `pass_threshold`,
     * `names_withheld`).
     *
     * The board is requested with `aggregate=user` (one row per participant
     * or team, as the ML-Arena console shows it) and `limit`, and with no
     * `course_id`: a course challenge's board is always its class, and an
     * open challenge refuses any `course_id`.
     *
     * @param int $challengeid The ML-Arena challenge id.
     * @return array The result (see the class comment); `data` is the envelope.
     */
    public function get_leaderboard(int $challengeid): array {
        if ($challengeid <= 0) {
            return self::result(self::STATUS_ERROR);
        }

        $cache = \cache::make('mod_mlarena', 'leaderboard');
        $cached = $cache->get($challengeid);
        if ($cached !== false) {
            return $cached;
        }

        $params = [
            'aggregate' => 'user',
            'limit' => self::LEADERBOARD_LIMIT,
        ];
        $path = '/api/leaderboard/challenge/' . $challengeid . '?' . http_build_query($params, '', '&');
        $result = $this->get_json($path);
        if ($result['status'] === self::STATUS_OK && !self::is_leaderboard_envelope($result['data'])) {
            debugging('mod_mlarena: unexpected payload from ' . $path . '.', DEBUG_DEVELOPER);
            $result = self::result(self::STATUS_ERROR);
        }
        $cache->set($challengeid, $result);
        return $result;
    }

    /**
     * Whether a decoded response has the leaderboard envelope's shape.
     *
     * Besides the envelope keys, every metric descriptor must carry the keys
     * the renderer reads, and exactly one must be the ranking descriptor.
     * The format is not checked: one this plugin does not know reads as a
     * plain number (metric_format), so a new format never refuses a board.
     *
     * @param array $data Decoded response.
     * @return bool
     */
    protected static function is_leaderboard_envelope(array $data): bool {
        $isenvelope = isset($data['challenge']['metrics']) && is_array($data['challenge']['metrics'])
            && isset($data['leaders']) && is_array($data['leaders'])
            && isset($data['total']) && is_int($data['total']);
        if (!$isenvelope) {
            return false;
        }
        $rankings = 0;
        foreach ($data['challenge']['metrics'] as $spec) {
            if (!is_array($spec)) {
                return false;
            }
            foreach (['key', 'label', 'format', 'unit', 'precision', 'is_ranking', 'visible'] as $key) {
                if (!array_key_exists($key, $spec)) {
                    return false;
                }
            }
            if ($spec['is_ranking'] === true) {
                $rankings++;
            }
        }
        foreach ($data['leaders'] as $row) {
            if (!is_array($row) || !array_key_exists('rank', $row) || !array_key_exists('score', $row)) {
                return false;
            }
        }
        return $rankings === 1;
    }

    /**
     * The ranking descriptor of a validated envelope: the one whose value is each row's `score`.
     *
     * @param array $envelope A leaderboard envelope returned by get_leaderboard().
     * @return array The metric descriptor.
     */
    public static function ranking_spec(array $envelope): array {
        foreach ($envelope['challenge']['metrics'] as $spec) {
            if ($spec['is_ranking'] === true) {
                return $spec;
            }
        }
        throw new \coding_exception('mod_mlarena: leaderboard envelope without a ranking descriptor.');
    }

    /**
     * Whether a validated envelope withholds the participants' names.
     *
     * `course_context` is `{course_id, pass_threshold, names_withheld}` on a
     * course challenge's board and null (or absent) on an open challenge's.
     * Read by someone who is not a member of the course (this plugin never
     * is), `names_withheld` is true and every row's `username`, `team_name`
     * and `submission_name` is null.
     *
     * @param array $envelope A leaderboard envelope returned by get_leaderboard().
     * @return bool
     */
    public static function names_withheld(array $envelope): bool {
        $context = $envelope['course_context'] ?? null;
        return is_array($context) && ($context['names_withheld'] ?? null) === true;
    }

    /**
     * Whether a challenge has a leaderboard: `capabilities.leaderboard` of its details.
     *
     * It is false for an exercise set, whose board is a 404 to anyone outside
     * its staff. Only an explicit false says no: details without the key (or
     * with `capabilities` null) keep the board.
     *
     * @param array $challenge The challenge details returned by get_challenge().
     * @return bool
     */
    public static function has_leaderboard(array $challenge): bool {
        $capabilities = $challenge['capabilities'] ?? null;
        return !(is_array($capabilities) && ($capabilities['leaderboard'] ?? null) === false);
    }

    /**
     * Fetch the public preview of an ML-Arena course: GET /api/academic_courses/enroll/{joincode}.
     *
     * The response is the backend's `EnrollmentInfoOut`; this plugin reads
     * `course` (`name`, `description`, `organization.name`, `start_date`,
     * `end_date`), `lesson_count` and `challenge_names`. The route answers
     * 404 for an unknown join code (STATUS_NOTFOUND) and 410 for a course
     * that has ended or is archived (STATUS_GONE).
     *
     * @param string $joincode The course join code.
     * @return array The result (see the class comment); `data` is the preview.
     */
    public function get_course_enrollment(string $joincode): array {
        if ($joincode === '') {
            return self::result(self::STATUS_ERROR);
        }

        $cache = \cache::make('mod_mlarena', 'course');
        $cached = $cache->get($joincode);
        if ($cached !== false) {
            return $cached;
        }

        $path = '/api/academic_courses/enroll/' . rawurlencode($joincode);
        $result = $this->get_json($path);
        $name = $result['data']['course']['name'] ?? null;
        if ($result['status'] === self::STATUS_OK && !is_string($name)) {
            debugging('mod_mlarena: unexpected payload from ' . $path . '.', DEBUG_DEVELOPER);
            $result = self::result(self::STATUS_ERROR);
        }
        $cache->set($joincode, $result);
        return $result;
    }

    /**
     * Build a fetch result.
     *
     * @param string $status One of the STATUS_* constants.
     * @param array|null $data The decoded payload (STATUS_OK only).
     * @return array
     */
    protected static function result(string $status, ?array $data = null): array {
        return ['status' => $status, 'data' => $data];
    }

    /**
     * Perform a GET request and decode the JSON body.
     *
     * Network and decoding errors are not thrown: they are reported in the
     * result so the activity page degrades gracefully (the launch button
     * needs no server access). An HTTP error status or an undecodable body
     * emits a debugging message for developers. No HTTP answer at all (the
     * site has no outbound access, the request timed out, or the site's
     * cURL security blocks the host) emits none: that is a supported setup,
     * and the page already shows its notice.
     *
     * @param string $path Path beginning with a slash, appended to the base URL.
     * @return array The result (see the class comment).
     */
    protected function get_json(string $path): array {
        [$errno, $httpcode, $body] = $this->http_get($path);

        if ($errno === 0 && $httpcode === 404) {
            return self::result(self::STATUS_NOTFOUND);
        }
        if ($errno === 0 && $httpcode === 410) {
            return self::result(self::STATUS_GONE);
        }
        if ($errno !== 0 || $httpcode === 0) {
            return self::result(self::STATUS_ERROR);
        }
        if ($httpcode < 200 || $httpcode >= 300) {
            debugging('mod_mlarena: request to ' . $path . ' failed (http ' . $httpcode . ').', DEBUG_DEVELOPER);
            return self::result(self::STATUS_ERROR);
        }

        $decoded = json_decode($body, true);
        if (!is_array($decoded)) {
            debugging('mod_mlarena: could not decode response from ' . $path . '.', DEBUG_DEVELOPER);
            return self::result(self::STATUS_ERROR);
        }

        return self::result(self::STATUS_OK, $decoded);
    }

    /**
     * The HTTP layer: GET the path on the ML-Arena site.
     *
     * @param string $path Path beginning with a slash, appended to the base URL.
     * @return array [int curl error number (0 = none), int HTTP status (0 = none), string body].
     */
    protected function http_get(string $path): array {
        global $CFG;
        require_once($CFG->libdir . '/filelib.php');

        $curl = new \curl();
        $body = $curl->get($this->baseurl . $path, [], [
            'CURLOPT_TIMEOUT' => $this->timeout,
            'CURLOPT_CONNECTTIMEOUT' => $this->timeout,
            'CURLOPT_FOLLOWLOCATION' => 0,
        ]);

        $info = $curl->get_info();
        $httpcode = isset($info['http_code']) ? (int)$info['http_code'] : 0;
        return [(int)$curl->get_errno(), $httpcode, is_string($body) ? $body : ''];
    }
}
