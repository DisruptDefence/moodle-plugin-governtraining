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


namespace local_governtraining;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/helper.php');

/**
 * The hooks: the training player is delivered to the lesson pages this plugin made (and only those), the
 * notification redirect is loaded only when a GOVERN² address is set, and the player's version stamp is honest.
 *
 * @package    local_governtraining
 * @category   test
 * @copyright  2026 Martin Simard
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(\local_governtraining\hook_callbacks::class)]
final class hook_callbacks_test extends governtraining_testcase {

    /**
     * Points $PAGE at a course module's view page, as Moodle does before the hook runs.
     *
     * @param \cm_info $cm
     * @param string $pagetype
     */
    private function visit(\cm_info $cm, string $pagetype = 'mod-page-view'): void {
        global $PAGE;
        $PAGE = new \moodle_page();
        $PAGE->set_url('/mod/page/view.php', ['id' => $cm->id]);
        $PAGE->set_context(\context_module::instance($cm->id));
        $PAGE->set_pagetype($pagetype);
        $PAGE->set_cm($cm->get_course() ? get_coursemodule_from_id(null, $cm->id) : $cm);
    }

    /**
     * Runs the before_http_headers callback and returns what the page would load in its head and footer.
     *
     * @return string
     */
    private function assets_after_headers(): string {
        global $PAGE;
        hook_callbacks::before_http_headers(new \core\hook\output\before_http_headers($PAGE->get_renderer('core')));
        return $PAGE->requires->get_head_code($PAGE, $PAGE->get_renderer('core')) . $PAGE->requires->get_end_code();
    }

    public function test_the_player_version_is_the_sha256_of_the_script_body(): void {
        $dir = __DIR__ . '/../player';
        $version = hook_callbacks::player_version();
        $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $version);
        $js = file_get_contents($dir . '/gtplayer.js');
        $this->assertSame(1, preg_match('~\A/\* generated from app-skeleton-kit frontend/training/player/gtplayer\.js, '
            . 'sha256 ([0-9a-f]{64}), kit \S+: do not edit \*/\n~', $js, $m), 'the script carries its stamp');
        $body = substr($js, strlen($m[0]));
        $this->assertSame($version, hash('sha256', $body));
        $this->assertSame($version, $m[1]);
        $this->assertFileExists($dir . '/gtplayer.css');
    }

    public function test_the_player_is_loaded_on_a_page_made_by_the_importer(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $r = $this->import('v3-northwind');   // Only v3 activities have a "govern:<key>" id number.
        $cm = $this->cms_of($r->courseid, 'page')[0];
        $this->assertStringStartsWith('govern:', $cm->idnumber);
        $this->visit($cm);
        $html = $this->assets_after_headers();
        $this->assertStringContainsString('/local/governtraining/player/gtplayer.css', $html);
        $this->assertStringContainsString('/local/governtraining/player/gtplayer.js?v=' .
            substr(hook_callbacks::player_version(), 0, 12), $html);
    }

    public function test_the_player_is_not_loaded_on_other_pages(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $ordinary = $this->getDataGenerator()->create_module('page', ['course' => $course->id]);
        $cm = get_fast_modinfo($course)->get_cm($ordinary->cmid);
        $this->assertSame('', (string) $cm->idnumber);
        $this->visit($cm);
        $this->assertStringNotContainsString('gtplayer', $this->assets_after_headers());

        // A GOVERN² activity on a page type that is not a page's view page (for example the quiz view) gets nothing.
        $r = $this->import('v3-northwind');
        $govern = $this->cms_of($r->courseid, 'page')[0];
        $this->visit($govern, 'mod-quiz-view');
        $this->assertStringNotContainsString('gtplayer', $this->assets_after_headers());

        // A v2 lesson page has no "govern:" id number (it has no scenes to play), so it gets no player either.
        $v2 = $this->import('v2-demo');
        $this->visit($this->cms_of($v2->courseid, 'page')[0]);
        $this->assertStringNotContainsString('gtplayer', $this->assets_after_headers());
    }

    public function test_notifications_script_is_loaded_only_with_a_valid_govern_address(): void {
        global $PAGE;
        $this->resetAfterTest();
        $load = function () use (&$PAGE): string {
            $PAGE = new \moodle_page();
            $PAGE->set_url('/');
            $PAGE->set_context(\context_system::instance());
            hook_callbacks::before_footer_html(new \core\hook\output\before_standard_footer_html_generation($PAGE->get_renderer('core')));
            return $PAGE->requires->get_end_code();
        };
        $this->assertStringNotContainsString('local_governtraining/notifications', $load());
        set_config('governurl', 'not a url', 'local_governtraining');
        $this->assertStringNotContainsString('local_governtraining/notifications', $load());
        set_config('governurl', 'https://govern.example.com/', 'local_governtraining');
        $end = $load();
        $this->assertStringContainsString('local_governtraining/notifications', $end);
        // The address is passed as JSON, so its slashes are escaped; the trailing slash is dropped.
        $this->assertStringContainsString('amd.init("https:\/\/govern.example.com")', $end);
    }

    public function test_both_hooks_are_registered(): void {
        $callbacks = [];
        require(__DIR__ . '/../db/hooks.php');
        $this->assertSame([\core\hook\output\before_http_headers::class,
            \core\hook\output\before_standard_footer_html_generation::class], array_column($callbacks, 'hook'));
        foreach ($callbacks as $c) {
            [$class, $method] = explode('::', $c['callback']);
            $this->assertTrue(is_callable([$class, $method]), $c['callback']);
        }
    }
}
