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

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/mlarena/locallib.php');
require_once($CFG->libdir . '/filelib.php');

/**
 * Unit tests for the activity renderer against the ML-Arena API payloads.
 *
 * @package    mod_mlarena
 * @category   test
 * @copyright  2026 ML-Arena <contact@ml-arena.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_mlarena\output\renderer
 */
final class renderer_test extends \advanced_testcase {
    /** @var string The leaderboard route of challenge 42, as the client requests it. */
    private const BOARD42 = '/api/leaderboard/challenge/42?aggregate=user&limit=100';

    /**
     * A fixture's JSON text.
     *
     * @param string $name File name under tests/fixtures.
     * @return string
     */
    private function fixture(string $name): string {
        global $CFG;
        return file_get_contents($CFG->dirroot . '/mod/mlarena/tests/fixtures/' . $name);
    }

    /**
     * A renderer whose API client answers from a table of paths (any other path: a network failure).
     *
     * @param array $answers Path => [HTTP status, body].
     * @return array [renderer, the client (its `paths` lists the requests)].
     */
    private function renderer_answering(array $answers): array {
        global $PAGE;
        $client = new class ($answers) extends client {
            /** @var string[] Paths requested, in order. */
            public $paths = [];

            /** @var array Path => [HTTP status, body]. */
            private $answers;

            /**
             * Constructor.
             *
             * @param array $answers Path => [HTTP status, body].
             */
            public function __construct(array $answers) {
                parent::__construct('https://ml-arena.example');
                $this->answers = $answers;
            }

            /**
             * Answer from the table instead of making a request.
             *
             * @param string $path Path beginning with a slash.
             * @return array
             */
            protected function http_get(string $path): array {
                $this->paths[] = $path;
                if (!isset($this->answers[$path])) {
                    return [7, 0, ''];
                }
                return [0, $this->answers[$path][0], $this->answers[$path][1]];
            }
        };
        $renderer = new class ($PAGE, RENDERER_TARGET_GENERAL) extends renderer {
            /** @var client The client the test injects. */
            public $client;

            /**
             * The injected client.
             *
             * @return client
             */
            protected function get_client(): client {
                return $this->client;
            }
        };
        $renderer->client = $client;
        return [$renderer, $client];
    }

    /**
     * A challenge activity, with the activity record and its course module.
     *
     * @param array $fields Instance fields to set.
     * @return array [instance, cm].
     */
    private function challenge_activity(array $fields = []): array {
        global $PAGE;
        set_config('baseurl', 'https://ml-arena.example', 'mod_mlarena');
        $course = $this->getDataGenerator()->create_course();
        $mlarena = $this->getDataGenerator()->create_module('mlarena', $fields + [
            'course' => $course->id,
            'reftype' => MLARENA_REF_COMPETITION,
            'competitionid' => 42,
            'showleaderboard' => 1,
        ]);
        $cm = get_coursemodule_from_instance('mlarena', $mlarena->id);
        $PAGE->set_url('/mod/mlarena/view.php', ['id' => $cm->id]);
        return [$mlarena, $cm];
    }

    /**
     * The details of challenge 42 as GET /api/challenges/42 serves them (the keys the plugin reads).
     *
     * @param array $fields Keys to set.
     * @return string JSON.
     */
    private function challenge42(array $fields = []): string {
        return json_encode($fields + [
            'id' => 42,
            'name' => 'Lunar Lander',
            'slug' => 'lunar-lander',
            'description' => 'Land softly.',
            'miniature' => '/api/challenge_asset/42/image/miniature',
            'capabilities' => ['leaderboard' => true],
        ]);
    }

    /**
     * The activity page shows the challenge card and the leaderboard read from the envelope, through the real HTTP layer.
     */
    public function test_render_activity_with_leaderboard(): void {
        global $PAGE;
        $this->resetAfterTest();
        [$mlarena, $cm] = $this->challenge_activity();

        $envelope = json_decode($this->fixture('leaderboard_envelope.json'), true);
        $envelope['total'] = 250;
        // Responses are served last-in first-out: the challenge is fetched first.
        \curl::mock_response(json_encode($envelope));
        \curl::mock_response($this->challenge42());

        $renderer = $PAGE->get_renderer('mod_mlarena');
        $html = $renderer->render_activity($mlarena, $cm, mlarena_get_target_url($mlarena));

        $this->assertStringContainsString('Lunar Lander', $html);
        $this->assertStringContainsString('https://ml-arena.example/api/challenge_asset/42/image/miniature', $html);
        // The launch goes to the id route (ML-Arena redirects it to the slug page), not to the slug.
        $this->assertStringContainsString('https://ml-arena.example/viewchallenge/42', $html);
        $this->assertStringNotContainsString('/challenges/lunar-lander', $html);
        $this->assertStringContainsString('Accuracy', $html);
        $this->assertStringContainsString(get_string('participant', 'mlarena'), $html);
        $this->assertStringContainsString('alice', $html);
        $this->assertStringContainsString('baseline-v2', $html);
        $this->assertStringContainsString(format_float(0.91234, 3), $html);
        // A visible non-ranking descriptor is a column formatted by its own spec; a hidden one is not shown.
        $this->assertStringContainsString('Train time', $html);
        $this->assertStringContainsString(format_float(12.5, 1) . "\u{202F}s", $html);
        $this->assertStringContainsString('Energy', $html);
        $this->assertStringContainsString(format_float(4.2, 2) . "\u{202F}mWh", $html);
        // The hidden platform co2e is printed in the energy cell, as on the ML-Arena console.
        $this->assertStringContainsString(format_float(210, 2) . "\u{202F}mg CO₂e", $html);
        $this->assertStringNotContainsString('Max step time', $html);
        // The hidden co2e descriptor is no column of its own: its label shows once, in the energy header.
        $this->assertSame(1, substr_count($html, 'CO₂e / run'));
        // No Episodes column: the descriptors carry what a board shows.
        $this->assertStringNotContainsString('Episodes', $html);
        // An open challenge's board names its participants: no Passed column, no withheld note.
        $this->assertStringNotContainsString(get_string('passed', 'mlarena'), $html);
        $this->assertStringNotContainsString(get_string('leaderboardnameswithheld', 'mlarena'), $html);
        $truncated = get_string('leaderboardtruncated', 'mlarena', (object)['shown' => 1, 'total' => 250]);
        $this->assertStringContainsString($truncated, $html);
    }

    /**
     * A course challenge's board withholds the names: no Participant / Submission columns, a note, and a Passed column.
     */
    public function test_render_leaderboard_names_withheld(): void {
        $this->resetAfterTest();
        [$mlarena, $cm] = $this->challenge_activity();
        [$renderer] = $this->renderer_answering([
            '/api/challenges/42' => [200, $this->challenge42(['course_id' => 15])],
            self::BOARD42 => [200, $this->fixture('leaderboard_envelope_course.json')],
        ]);

        $html = $renderer->render_activity($mlarena, $cm, mlarena_get_target_url($mlarena));

        $this->assertStringContainsString('F1-macro', $html);
        $this->assertStringContainsString(format_float(0.8123, 3), $html);
        $this->assertStringNotContainsString(get_string('participant', 'mlarena'), $html);
        $this->assertStringNotContainsString('>' . get_string('submission', 'mlarena') . '<', $html);
        $this->assertStringContainsString(get_string('leaderboardnameswithheld', 'mlarena'), $html);
        $this->assertStringContainsString(get_string('passed', 'mlarena'), $html);
        $this->assertStringContainsString('>' . get_string('yes') . '<', $html);
        $this->assertStringContainsString('>' . get_string('no') . '<', $html);
    }

    /**
     * A challenge the API hides (404) says so once, skips the board, and keeps the launch button.
     */
    public function test_render_challenge_not_public(): void {
        $this->resetAfterTest();
        [$mlarena, $cm] = $this->challenge_activity();
        [$renderer, $client] = $this->renderer_answering([
            '/api/challenges/42' => [404, json_encode(['error' => 'Challenge not found'])],
        ]);

        $html = $renderer->render_activity($mlarena, $cm, mlarena_get_target_url($mlarena));

        $this->assertStringContainsString(get_string('challengenotpublic', 'mlarena'), $html);
        $this->assertStringNotContainsString(get_string('leaderboardunavailable', 'mlarena'), $html);
        $this->assertStringContainsString('https://ml-arena.example/viewchallenge/42', $html);
        $this->assertStringContainsString(get_string('openchallenge', 'mlarena'), $html);
        $this->assertSame(['/api/challenges/42'], $client->paths);
    }

    /**
     * Any other failure shows the "could not be loaded" notices, and the launch button still renders.
     */
    public function test_render_challenge_unavailable(): void {
        $this->resetAfterTest();
        [$mlarena, $cm] = $this->challenge_activity();
        [$renderer] = $this->renderer_answering([
            '/api/challenges/42' => [502, 'Bad gateway'],
            self::BOARD42 => [200, json_encode(['leaders' => []])],
        ]);

        $html = $renderer->render_activity($mlarena, $cm, mlarena_get_target_url($mlarena));
        $this->assertDebuggingCalledCount(2);

        $this->assertStringContainsString(get_string('detailsunavailable', 'mlarena'), $html);
        $this->assertStringContainsString(get_string('leaderboardunavailable', 'mlarena'), $html);
        $this->assertStringNotContainsString(get_string('challengenotpublic', 'mlarena'), $html);
        $this->assertStringContainsString('https://ml-arena.example/viewchallenge/42', $html);
    }

    /**
     * A challenge without a leaderboard (an exercise set) shows no board, even when the activity asks for one.
     */
    public function test_render_challenge_without_leaderboard(): void {
        $this->resetAfterTest();
        [$mlarena, $cm] = $this->challenge_activity();
        [$renderer, $client] = $this->renderer_answering([
            '/api/challenges/42' => [200, $this->challenge42(['capabilities' => ['leaderboard' => false]])],
        ]);

        $html = $renderer->render_activity($mlarena, $cm, mlarena_get_target_url($mlarena));

        $this->assertStringContainsString('Lunar Lander', $html);
        $this->assertStringNotContainsString(get_string('leaderboard', 'mlarena') . '</h3>', $html);
        $this->assertSame(['/api/challenges/42'], $client->paths);
    }

    /**
     * The embed sits under a button that opens ML-Arena in a new tab, and a stored height of 0 uses the site default.
     */
    public function test_render_embed(): void {
        $this->resetAfterTest();
        [$mlarena, $cm] = $this->challenge_activity([
            'display' => MLARENA_DISPLAY_EMBED,
            'showleaderboard' => 0,
        ]);
        [$renderer] = $this->renderer_answering([
            '/api/challenges/42' => [200, $this->challenge42()],
        ]);
        // An activity saved in landing-page mode by an earlier release may hold 0.
        $mlarena->iframeheight = 0;
        set_config('iframeheight', 640, 'mod_mlarena');

        $html = $renderer->render_activity($mlarena, $cm, mlarena_get_target_url($mlarena));

        $button = strpos($html, get_string('embedopenchallenge', 'mlarena'));
        $iframe = strpos($html, '<iframe');
        $this->assertNotFalse($button);
        $this->assertNotFalse($iframe);
        $this->assertLessThan($iframe, $button);
        $this->assertStringContainsString('height="640"', $html);
        $this->assertStringContainsString('target="_blank"', $html);
    }

    /**
     * A course link shows the course preview above the enrol button.
     */
    public function test_render_course_card(): void {
        global $PAGE;
        $this->resetAfterTest();
        set_config('baseurl', 'https://ml-arena.example', 'mod_mlarena');
        $course = $this->getDataGenerator()->create_course();
        $mlarena = $this->getDataGenerator()->create_module('mlarena', [
            'course' => $course->id,
            'reftype' => MLARENA_REF_COURSE,
            'joincode' => 'MLP-2026',
        ]);
        $cm = get_coursemodule_from_instance('mlarena', $mlarena->id);
        $PAGE->set_url('/mod/mlarena/view.php', ['id' => $cm->id]);
        [$renderer, $client] = $this->renderer_answering([
            '/api/academic_courses/enroll/MLP-2026' => [200, $this->fixture('course_enrollment.json')],
        ]);

        $html = $renderer->render_activity($mlarena, $cm, mlarena_get_target_url($mlarena));

        $this->assertSame(['/api/academic_courses/enroll/MLP-2026'], $client->paths);
        $this->assertStringContainsString('Machine Learning Practice', $html);
        $this->assertStringContainsString(get_string('courseorganization', 'mlarena', 'Example University'), $html);
        $this->assertStringContainsString(get_string('courselessons', 'mlarena', 24), $html);
        $start = userdate(make_timestamp(2026, 9, 1, 0, 0, 0, 'UTC'), get_string('strftimedate', 'langconfig'), 'UTC');
        $this->assertStringContainsString($start, $html);
        $this->assertStringContainsString('Clinical Note Triage', $html);
        $this->assertStringContainsString('Churn', $html);
        // Five names are listed, the rest counted.
        $this->assertStringNotContainsString('Forecasting', $html);
        $this->assertStringContainsString(get_string('coursechallengesmore', 'mlarena', 2), $html);
        $this->assertStringContainsString('https://ml-arena.example/enroll/MLP-2026', $html);
        $this->assertLessThan(strpos($html, get_string('opencourse', 'mlarena')), strpos($html, 'Machine Learning Practice'));
    }

    /**
     * An unknown join code (404), an ended or archived course (410) and any other failure each say so; the button stays.
     */
    public function test_render_course_card_failures(): void {
        global $PAGE;
        $this->resetAfterTest();
        set_config('baseurl', 'https://ml-arena.example', 'mod_mlarena');
        $course = $this->getDataGenerator()->create_course();
        $cases = [
            'NOPE' => [[404, json_encode(['error' => 'No course has this join link'])], 'coursenotfound', false],
            'ENDED' => [[410, json_encode(['error' => 'This course has ended'])], 'courseended', false],
            'DOWN' => [[503, ''], 'detailsunavailable', true],
        ];
        foreach ($cases as $joincode => [$answer, $stringid, $debugging]) {
            $mlarena = $this->getDataGenerator()->create_module('mlarena', [
                'course' => $course->id,
                'reftype' => MLARENA_REF_COURSE,
                'joincode' => $joincode,
            ]);
            $cm = get_coursemodule_from_instance('mlarena', $mlarena->id);
            $PAGE->set_url('/mod/mlarena/view.php', ['id' => $cm->id]);
            [$renderer] = $this->renderer_answering(['/api/academic_courses/enroll/' . $joincode => $answer]);

            $html = $renderer->render_activity($mlarena, $cm, mlarena_get_target_url($mlarena));
            if ($debugging) {
                $this->assertDebuggingCalled();
            }

            $this->assertStringContainsString(get_string($stringid, 'mlarena'), $html);
            $this->assertStringContainsString('https://ml-arena.example/enroll/' . $joincode, $html);
            $this->assertStringContainsString(get_string('opencourse', 'mlarena'), $html);
        }
    }
}
