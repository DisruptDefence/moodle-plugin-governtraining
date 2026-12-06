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
 * The v3 activities list: page, quiz, file, url and folder become the matching Moodle activities, in order,
 * with the package's media as their own files.
 *
 * @package    local_governtraining
 * @category   test
 * @copyright  2026 Martin Simard
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(\local_governtraining\activities\base::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_governtraining\activities\resource::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_governtraining\activities\url::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_governtraining\activities\folder::class)]
final class activities_test extends governtraining_testcase {

    /**
     * @param \cm_info $cm
     * @param string $component
     * @param string $area
     * @return string[] File names in the activity's area, sorted.
     */
    private function files_of(\cm_info $cm, string $component, string $area): array {
        $files = get_file_storage()->get_area_files(\context_module::instance($cm->id)->id, $component, $area, false,
            'filename', false);
        $names = array_map(fn($f) => $f->get_filename(), $files);
        sort($names);
        return $names;
    }

    public function test_every_activity_type_is_made_in_the_package_order(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $r = $this->import('v3-media');
        $this->assertSame(6, $r->activities);
        $d = $this->describe($r->courseid);
        $this->assertSame([0, 1, 2, 3], array_keys($d));
        $this->assertSame(['page'], array_column($d[1]['cms'], 'mod'));
        $this->assertSame(['page', 'resource', 'url', 'folder'], array_column($d[2]['cms'], 'mod'));
        $this->assertSame(['quiz'], array_column($d[3]['cms'], 'mod'));
        $this->assertSame(['Securing the desk', 'Desk procedure', 'Staff handbook', 'Forms'],
            array_column($d[2]['cms'], 'name'));
        $this->assertSame(['govern:pg-a', 'govern:rs-file', 'govern:rs-url', 'govern:rs-folder'],
            array_column($d[2]['cms'], 'idnumber'));
        $this->assertSame('govern:quiz-module', $d[3]['cms'][0]['idnumber']);
    }

    public function test_media_become_the_activities_own_files(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $r = $this->import('v3-media');
        $mi = get_fast_modinfo($r->courseid);
        $this->assertSame(['briefing.mp3', 'diagram.png', 'tour.mp4'],
            $this->files_of($this->cms_of($r->courseid, 'page')[1], 'mod_page', 'content'));
        $this->assertSame(['procedure.pdf'], $this->files_of($this->cms_of($r->courseid, 'resource')[0], 'mod_resource', 'content'));
        $this->assertSame(['checklist.pdf', 'form.docx'], $this->files_of($this->cms_of($r->courseid, 'folder')[0], 'mod_folder', 'content'));
        $this->assertCount(1, $mi->get_instances_of('url'));
    }

    public function test_url_activity_points_at_the_address(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $r = $this->import('v3-media');
        $cm = $this->cms_of($r->courseid, 'url')[0];
        $url = $DB->get_record('url', ['id' => $cm->instance], '*', MUST_EXIST);
        $this->assertSame('https://example.org/handbook', $url->externalurl);
    }

    public function test_resources_are_completed_by_viewing_and_carry_the_marking(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $r = $this->import('v3-media');
        foreach (['resource', 'url', 'folder', 'page'] as $mod) {
            foreach ($this->cms_of($r->courseid, $mod) as $cm) {
                $this->assertEquals(COMPLETION_TRACKING_AUTOMATIC, $cm->completion, "{$mod} {$cm->name}");
                $this->assertEquals(COMPLETION_VIEW_REQUIRED, $cm->completionview, "{$mod} {$cm->name}");
                $intro = $DB->get_field($mod, 'intro', ['id' => $cm->instance]);
                $this->assertStringContainsString('govern-marking', $intro, "{$mod} {$cm->name} shows its marking");
                $this->assertStringContainsString('UNCLASSIFIED', $intro);
            }
        }
    }

    public function test_the_course_needs_every_activity_including_resources(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $r = $this->import('v3-media');
        $this->assertSame(6, $DB->count_records('course_completion_criteria', ['course' => $r->courseid]));
    }

    public function test_replace_rebuilds_the_resources_without_doubling_them(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $first = $this->import('v3-media');
        $second = $this->import('v3-media', true);
        $this->assertSame($first->courseid, $second->courseid);
        $this->assertSame(6, $second->activities);
        $this->assertCount(1, $this->cms_of($second->courseid, 'resource'));
        $this->assertCount(1, $this->cms_of($second->courseid, 'folder'));
        $this->assertSame(['checklist.pdf', 'form.docx'], $this->files_of($this->cms_of($second->courseid, 'folder')[0], 'mod_folder', 'content'));
    }

    public function test_two_media_with_one_name_in_a_folder_are_both_kept(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $path = $this->variant('v3-media', function (&$m, &$files) {
            // Give the second folder file the first one's name (same bytes as the first PDF).
            $pdf = $files['media/a000000000004/procedure.pdf'];
            $files['media/a000000000005/procedure.pdf'] = $pdf;
            unset($files['media/a000000000005/checklist.pdf']);
            foreach ($m['media'] as &$x) {
                if ($x['id'] === 'a000000000005') {
                    $x['path'] = 'media/a000000000005/procedure.pdf';
                    $x['size'] = strlen($pdf);
                    $x['sha256'] = hash('sha256', $pdf);
                }
            }
            foreach ($m['sections'] as &$s) {
                foreach ($s['activities'] as &$a) {
                    if ($a['type'] === 'folder') {
                        $a['media'] = ['a000000000004', 'a000000000005'];
                    }
                }
            }
        });
        $r = (new importer())->import(package::from_file($path));
        $this->assertCount(2, $this->files_of($this->cms_of($r->courseid, 'folder')[0], 'mod_folder', 'content'));
    }
}
