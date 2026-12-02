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
 * Unit tests for the ML-Arena API client: the routes it calls, the statuses it tells apart and the payloads it accepts.
 *
 * @package    mod_mlarena
 * @category   test
 * @copyright  2026 ML-Arena <contact@ml-arena.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_mlarena\local\client
 */
final class client_test extends \advanced_testcase {
    /**
     * A client whose HTTP layer records the requested paths and answers every request the same way.
     *
     * @param array|null $response The decoded body the API "returns" (null: an empty body).
     * @param int $httpcode The HTTP status.
     * @param int $errno The curl error number (0: none).
     * @return client
     */
    private function recording_client(?array $response, int $httpcode = 200, int $errno = 0): client {
        return new class ($response, $httpcode, $errno) extends client {
            /** @var string[] Paths requested, in order. */
            public $paths = [];

            /** @var array The canned [errno, http status, body]. */
            private $answer;

            /**
             * Constructor.
             *
             * @param array|null $response Decoded body.
             * @param int $httpcode HTTP status.
             * @param int $errno Curl error number.
             */
            public function __construct(?array $response, int $httpcode, int $errno) {
                parent::__construct('https://ml-arena.example');
                $this->answer = [$errno, $httpcode, $response === null ? '' : json_encode($response)];
            }

            /**
             * Record the path instead of making a request.
             *
             * @param string $path Path beginning with a slash.
             * @return array
             */
            protected function http_get(string $path): array {
                $this->paths[] = $path;
                return $this->answer;
            }
        };
    }

    /**
     * A fixture as the backend serves it.
     *
     * @param string $name File name under tests/fixtures.
     * @return array
     */
    private function fixture(string $name): array {
        global $CFG;
        return json_decode(file_get_contents($CFG->dirroot . '/mod/mlarena/tests/fixtures/' . $name), true);
    }

    /**
     * Challenge details come from GET /api/challenges/{id}.
     */
    public function test_get_challenge_route(): void {
        $this->resetAfterTest();

        $client = $this->recording_client(['id' => 42, 'name' => 'Lunar Lander', 'miniature' => '/api/x']);
        $result = $client->get_challenge(42);
        $this->assertSame(client::STATUS_OK, $result['status']);
        $this->assertSame('Lunar Lander', $result['data']['name']);
        $this->assertSame(['/api/challenges/42'], $client->paths);

        // A payload without the challenge name is refused.
        $client = $this->recording_client(['error' => 'nope']);
        $this->assertSame(['status' => client::STATUS_ERROR, 'data' => null], $client->get_challenge(43));
        $this->assertDebuggingCalled();
    }

    /**
     * A 404 (a challenge an anonymous caller may not see) is told apart from any other failure.
     */
    public function test_get_challenge_statuses(): void {
        $this->resetAfterTest();

        $client = $this->recording_client(['error' => 'Challenge not found'], 404);
        $this->assertSame(['status' => client::STATUS_NOTFOUND, 'data' => null], $client->get_challenge(42));
        // The 404 is cached: a second read makes no request.
        $client->get_challenge(42);
        $this->assertSame(['/api/challenges/42'], $client->paths);

        $this->assertSame(client::STATUS_ERROR, $this->recording_client(['error' => 'boom'], 500)->get_challenge(43)['status']);
        $this->assertDebuggingCalled();

        // A network failure (no HTTP status): a supported setup, so no debugging message.
        $this->assertSame(client::STATUS_ERROR, $this->recording_client(null, 0, 28)->get_challenge(44)['status']);
        $this->assertDebuggingNotCalled();

        // A 200 whose body is not JSON.
        $client = new class ('https://ml-arena.example') extends client {
            /**
             * Answer a 200 with an HTML body.
             *
             * @param string $path Path beginning with a slash.
             * @return array
             */
            protected function http_get(string $path): array {
                return [0, 200, '<html></html>'];
            }
        };
        $this->assertSame(client::STATUS_ERROR, $client->get_challenge(45)['status']);
        $this->assertDebuggingCalled();
    }

    /**
     * Only an explicit `capabilities.leaderboard` false (an exercise set) hides the board.
     */
    public function test_has_leaderboard(): void {
        $this->assertFalse(client::has_leaderboard(['name' => 'Set', 'capabilities' => ['leaderboard' => false]]));
        $this->assertTrue(client::has_leaderboard(['name' => 'Board', 'capabilities' => ['leaderboard' => true]]));
        $this->assertTrue(client::has_leaderboard(['name' => 'No configuration', 'capabilities' => null]));
        $this->assertTrue(client::has_leaderboard(['name' => 'Older platform']));
        $this->assertTrue(client::has_leaderboard(['name' => 'Other shape', 'capabilities' => ['chat' => false]]));
    }

    /**
     * The leaderboard comes from GET /api/leaderboard/challenge/{id}, one row per participant, with no course_id.
     */
    public function test_get_leaderboard_route(): void {
        $this->resetAfterTest();

        $client = $this->recording_client($this->fixture('leaderboard_envelope.json'));
        $result = $client->get_leaderboard(42);
        $this->assertSame(client::STATUS_OK, $result['status']);
        $this->assertSame('baseline-v2', $result['data']['leaders'][0]['submission_name']);
        $this->assertSame(0.91234, $result['data']['leaders'][0]['score']);
        $this->assertSame(['/api/leaderboard/challenge/42?aggregate=user&limit=' . client::LEADERBOARD_LIMIT], $client->paths);
    }

    /**
     * A 404 from the leaderboard route is told apart from any other failure.
     */
    public function test_get_leaderboard_statuses(): void {
        $this->resetAfterTest();

        $this->assertSame(client::STATUS_NOTFOUND, $this->recording_client(['error' => 'x'], 404)->get_leaderboard(42)['status']);
        $this->assertSame(client::STATUS_ERROR, $this->recording_client(['error' => 'x'], 400)->get_leaderboard(43)['status']);
        $this->assertDebuggingCalled();
    }

    /**
     * A bare array of rows (the pre-rename shape) is not a leaderboard envelope.
     */
    public function test_get_leaderboard_rejects_other_shapes(): void {
        $this->resetAfterTest();

        $client = $this->recording_client([['Rank' => 1, 'Username' => 'alice']]);
        $this->assertSame(client::STATUS_ERROR, $client->get_leaderboard(42)['status']);
        $this->assertDebuggingCalled();
    }

    /**
     * The pre-score-model envelope (`is_elo_score`, `metric`, `frontend_precision`, rows with `mean_reward`) is refused.
     */
    public function test_get_leaderboard_rejects_pre_score_model_envelope(): void {
        $this->resetAfterTest();

        $legacy = $this->fixture('leaderboard_envelope.json');
        $legacy['challenge'] = [
            'challenge_id' => 42,
            'is_elo_score' => false,
            'metric' => 'Accuracy',
            'frontend_precision' => 3,
        ];
        $client = $this->recording_client($legacy);
        $this->assertSame(client::STATUS_ERROR, $client->get_leaderboard(42)['status']);
        $this->assertDebuggingCalled();
    }

    /**
     * An envelope is refused unless exactly one descriptor ranks; a format the plugin does not know is accepted.
     */
    public function test_get_leaderboard_validates_descriptors(): void {
        $this->resetAfterTest();

        $noranking = $this->fixture('leaderboard_envelope.json');
        $noranking['challenge']['metrics'][0]['is_ranking'] = false;
        $this->assertSame(client::STATUS_ERROR, $this->recording_client($noranking)->get_leaderboard(42)['status']);
        $this->assertDebuggingCalled();

        $tworankings = $this->fixture('leaderboard_envelope.json');
        $tworankings['challenge']['metrics'][1]['is_ranking'] = true;
        $this->assertSame(client::STATUS_ERROR, $this->recording_client($tworankings)->get_leaderboard(43)['status']);
        $this->assertDebuggingCalled();

        $missingkey = $this->fixture('leaderboard_envelope.json');
        unset($missingkey['challenge']['metrics'][1]['visible']);
        $this->assertSame(client::STATUS_ERROR, $this->recording_client($missingkey)->get_leaderboard(44)['status']);
        $this->assertDebuggingCalled();

        $unknownformat = $this->fixture('leaderboard_envelope.json');
        $unknownformat['challenge']['metrics'][0]['format'] = 'duration';
        $unknownformat['challenge']['metrics'][1]['format'] = 'volume';
        $this->assertSame(client::STATUS_OK, $this->recording_client($unknownformat)->get_leaderboard(45)['status']);
    }

    /**
     * Names are withheld only when the envelope's `course_context.names_withheld` is true.
     */
    public function test_names_withheld(): void {
        $this->resetAfterTest();

        $course = $this->fixture('leaderboard_envelope_course.json');
        $result = $this->recording_client($course)->get_leaderboard(251);
        $this->assertSame(client::STATUS_OK, $result['status']);
        $this->assertTrue(client::names_withheld($result['data']));

        // An open challenge: no course_context, or null.
        $open = $this->fixture('leaderboard_envelope.json');
        $this->assertFalse(client::names_withheld($open));
        $open['course_context'] = null;
        $this->assertFalse(client::names_withheld($open));

        $course['course_context']['names_withheld'] = false;
        $this->assertFalse(client::names_withheld($course));
        unset($course['course_context']['names_withheld']);
        $this->assertFalse(client::names_withheld($course));
    }

    /**
     * The ranking descriptor is the one whose value each row serves as `score`.
     */
    public function test_ranking_spec(): void {
        $spec = client::ranking_spec($this->fixture('leaderboard_envelope.json'));
        $this->assertSame('reward', $spec['key']);
        $this->assertSame('Accuracy', $spec['label']);
    }

    /**
     * A course preview comes from GET /api/academic_courses/enroll/{joincode}; 404 and 410 are told apart.
     */
    public function test_get_course_enrollment(): void {
        $this->resetAfterTest();

        $client = $this->recording_client($this->fixture('course_enrollment.json'));
        $result = $client->get_course_enrollment('MLP-2026');
        $this->assertSame(client::STATUS_OK, $result['status']);
        $this->assertSame('Machine Learning Practice', $result['data']['course']['name']);
        $this->assertSame(['/api/academic_courses/enroll/MLP-2026'], $client->paths);

        $client = $this->recording_client(['error' => 'No course has this join link'], 404);
        $this->assertSame(client::STATUS_NOTFOUND, $client->get_course_enrollment('NOPE')['status']);

        $client = $this->recording_client(['error' => 'This course has ended and is no longer accepting enrollments'], 410);
        $this->assertSame(client::STATUS_GONE, $client->get_course_enrollment('ENDED')['status']);

        $client = $this->recording_client(['name' => 'not the preview shape']);
        $this->assertSame(client::STATUS_ERROR, $client->get_course_enrollment('ODD')['status']);
        $this->assertDebuggingCalled();
    }
}
