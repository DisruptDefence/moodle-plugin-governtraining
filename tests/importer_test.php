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
 * The importer: what a package becomes in Moodle (course, sections, pages, quizzes, completion, enrolment),
 * replacing, and the English and French course keys.
 *
 * @package    local_governtraining
 * @category   test
 * @copyright  2026 Martin Simard
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(\local_governtraining\importer::class)]
final class importer_test extends governtraining_testcase {

    /**
     * @param int $quizcmid
     * @return \stdClass The quiz record with 'gradepass' from its grade item.
     */
    private function quiz_of(\cm_info $cm): \stdClass {
        global $DB;
        $quiz = $DB->get_record('quiz', ['id' => $cm->instance], '*', MUST_EXIST);
        $item = \grade_item::fetch(['itemtype' => 'mod', 'itemmodule' => 'quiz', 'iteminstance' => $quiz->id,
            'courseid' => $cm->course]);
        $quiz->gradepass = (float) $item->gradepass;
        $quiz->slots = $DB->count_records('quiz_slots', ['quizid' => $quiz->id]);
        return $quiz;
    }

    public function test_v2_becomes_a_course_with_sections_pages_and_quizzes(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $r = $this->import('v2-demo');

        $this->assertTrue($r->created);
        $this->assertSame(80.0, (float) $r->passmark);
        $this->assertSame(8, $r->activities);          // 6 pages and 2 quizzes.
        $course = get_course($r->courseid);
        $this->assertSame('Safe handling', $course->fullname);
        $this->assertSame('govern:training:sandbox-demo:en', $course->idnumber);
        $this->assertSame('sandbox-demo-en', $course->shortname);
        $this->assertSame('topics', $course->format);
        $this->assertEquals(1, $course->enablecompletion);
        $this->assertEquals(0, $course->newsitems);
        $this->assertStringContainsString('UNCLASSIFIED', $course->summary);
        $this->assertSame((new \moodle_url('/course/view.php', ['id' => $course->id]))->out(false), $r->url);

        $d = $this->describe($course->id);
        $this->assertSame([0, 1, 2, 3], array_keys($d));
        $this->assertSame('About this course', $d[1]['name']);
        $this->assertSame('1. First chapter', $d[2]['name']);
        $this->assertSame('2. Second chapter', $d[3]['name']);
        $this->assertSame(['page'], array_column($d[1]['cms'], 'mod'));
        $this->assertSame(['page', 'page', 'page', 'page', 'quiz'], array_column($d[2]['cms'], 'mod'));
        $this->assertSame(['page', 'quiz'], array_column($d[3]['cms'], 'mod'));
        $this->assertSame('Overview', $d[1]['cms'][0]['name']);
        $this->assertSame('Intro page', $d[2]['cms'][0]['name']);
        $this->assertSame([], $d[0]['cms']);

        // Quiz questions: 2 and 1, out of 100, pass grade 80.
        $quizzes = $this->cms_of($course->id, 'quiz');
        $this->assertCount(2, $quizzes);
        $this->assertSame([2, 1], array_map(fn($cm) => $this->quiz_of($cm)->slots, $quizzes));
        foreach ($quizzes as $cm) {
            $quiz = $this->quiz_of($cm);
            $this->assertEquals(100, $quiz->grade);
            $this->assertEquals(80.0, $quiz->gradepass);
            $this->assertEquals(COMPLETION_TRACKING_AUTOMATIC, $cm->completion);
        }
        $this->assertSame(1, $DB->count_records('course', ['idnumber' => 'govern:training:sandbox-demo:en']));
    }

    public function test_pages_are_completed_by_viewing_and_the_course_needs_every_activity(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $r = $this->import('v2-demo');
        $pages = $this->cms_of($r->courseid, 'page');
        foreach ($pages as $cm) {
            $this->assertEquals(COMPLETION_TRACKING_AUTOMATIC, $cm->completion);
            $this->assertEquals(COMPLETION_VIEW_REQUIRED, $cm->completionview);
        }
        $all = array_keys(get_fast_modinfo($r->courseid)->get_cms());
        $this->assertCount($r->activities, $all);
        $this->assertSame($r->activities, $DB->count_records('course_completion_criteria', ['course' => $r->courseid,
            'criteriatype' => COMPLETION_CRITERIA_TYPE_ACTIVITY]));
        $criteria = $DB->get_fieldset_select('course_completion_criteria', 'moduleinstance', 'course = ?', [$r->courseid]);
        sort($criteria);
        sort($all);
        $this->assertEquals($all, array_map('intval', $criteria));
        $this->assertEquals(COMPLETION_AGGREGATION_ALL, $DB->get_field('course_completion_aggr_methd', 'method',
            ['course' => $r->courseid, 'criteriatype' => COMPLETION_CRITERIA_TYPE_ACTIVITY]));
        $this->assertEquals(COMPLETION_AGGREGATION_ALL, $DB->get_field_select('course_completion_aggr_methd', 'method',
            'course = ? AND criteriatype IS NULL', [$r->courseid]));
    }

    public function test_quizzes_must_be_passed(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $r = $this->import('v2-demo');
        foreach ($this->cms_of($r->courseid, 'quiz') as $cm) {
            $cminfo = get_fast_modinfo($r->courseid)->get_cm($cm->id);
            global $DB;
            $quiz = $DB->get_record('quiz', ['id' => $cminfo->instance]);
            $this->assertEquals(1, $DB->get_field('course_modules', 'completionpassgrade', ['id' => $cm->id]));
            $this->assertEquals(QUIZ_GRADEHIGHEST, $quiz->grademethod);
        }
    }

    public function test_v1_becomes_lessons_and_assessment_with_images(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $r = $this->import('v1-small');
        $course = get_course($r->courseid);
        $this->assertSame('govern:govern-training-import:user:en', $course->idnumber);
        $this->assertSame('govern-training-import-user-en', $course->shortname);
        $d = $this->describe($course->id);
        $this->assertSame('Lessons', $d[1]['name']);
        $this->assertSame('Assessment', $d[2]['name']);
        $this->assertSame(['page', 'page', 'page', 'page'], array_column($d[1]['cms'], 'mod'));
        $this->assertSame(['quiz'], array_column($d[2]['cms'], 'mod'));
        $this->assertSame(5, $this->quiz_of($this->cms_of($course->id, 'quiz')[0])->slots);
        $this->assertSame(5, $r->activities);

        // The three screenshots are the second and third page's own files and the page text points at them.
        $fs = get_file_storage();
        $found = 0;
        foreach ($this->cms_of($course->id, 'page') as $cm) {
            $context = \context_module::instance($cm->id);
            $files = $fs->get_area_files($context->id, 'mod_page', 'content', 0, 'id', false);
            $found += count($files);
        }
        $this->assertSame(3, $found);
        global $DB;
        $text = $DB->get_field('page', 'content', ['id' => $this->cms_of($course->id, 'page')[1]->instance]);
        $this->assertStringContainsString('@@PLUGINFILE@@/assets/govern-training-import/user/', $text);
        $this->assertStringNotContainsString('src="assets/', $text);
    }

    public function test_french_v1_names_the_sections_in_french(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $path = $this->variant('v1-small', function (&$m) {
            $m['lang'] = 'fr';
        });
        $r = (new importer())->import(package::from_file($path));
        $course = get_course($r->courseid);
        $this->assertSame('govern:govern-training-import:user:fr', $course->idnumber);
        $this->assertSame('govern-training-import-user-fr', $course->shortname);
        $d = $this->describe($course->id);
        $this->assertSame('Leçons', $d[1]['name']);
        $this->assertSame('Évaluation', $d[2]['name']);
        $this->assertStringContainsString('Durée', $course->summary);
    }

    public function test_english_and_french_of_one_training_are_two_courses(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $en = $this->import('v2-demo');
        $frpath = $this->variant('v2-demo', function (&$m) {
            $m['lang'] = 'fr';
            $m['course_key'] = 'training:sandbox-demo:fr';
            $m['title'] = 'Manipulation sécuritaire';
            $m['sections'][0]['title'] = 'À propos de ce cours';
            $m['sections'][1]['title'] = '1. Premier chapitre';
        });
        $fr = (new importer())->import(package::from_file($frpath));
        $this->assertNotEquals($en->courseid, $fr->courseid);
        $this->assertTrue($fr->created);
        $this->assertSame('govern:training:sandbox-demo:fr', $DB->get_field('course', 'idnumber', ['id' => $fr->courseid]));
        $this->assertSame('sandbox-demo-fr', $DB->get_field('course', 'shortname', ['id' => $fr->courseid]));
        $this->assertSame('Manipulation sécuritaire', $DB->get_field('course', 'fullname', ['id' => $fr->courseid]));
        $d = $this->describe($fr->courseid);
        $this->assertSame('À propos de ce cours', $d[1]['name']);
        $this->assertSame('1. Premier chapitre', $d[2]['name']);
        // The English course is untouched, and replacing the French one does not touch it either.
        (new importer())->import(package::from_file($frpath), true);
        $this->assertSame('Safe handling', $DB->get_field('course', 'fullname', ['id' => $en->courseid]));
        $like = $DB->sql_like('idnumber', ':p');
        $this->assertSame(2, $DB->count_records_select('course', $like, ['p' => 'govern:training:sandbox-demo:%']));
    }

    public function test_importing_twice_without_replace_is_refused_and_changes_nothing(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $first = $this->import('v2-demo');
        $before = $this->describe($first->courseid);
        try {
            $this->import('v2-demo');
            $this->fail('the second import must be refused');
        } catch (\moodle_exception $e) {
            $this->assertSame('alreadyimported', $e->errorcode);
            $this->assertSame('local_governtraining', $e->module);
        }
        $this->assertSame($before, $this->describe($first->courseid));
    }

    public function test_replace_rebuilds_the_same_course_and_resets_completion(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $first = $this->import('v2-demo');
        $student = $this->getDataGenerator()->create_and_enrol(get_course($first->courseid), 'student');
        $course = get_course($first->courseid);
        $page = $this->cms_of($course->id, 'page')[0];
        (new \completion_info($course))->set_module_viewed($page, $student->id);
        $this->assertTrue($DB->record_exists('course_modules_completion', ['userid' => $student->id]));
        $oldcmids = array_keys(get_fast_modinfo($course)->get_cms());

        $second = $this->import('v2-demo', true);
        $this->assertSame($first->courseid, $second->courseid);
        $this->assertFalse($second->created);
        $this->assertSame($first->activities, $second->activities);
        $newcmids = array_keys(get_fast_modinfo($second->courseid)->get_cms());
        $this->assertCount(count($oldcmids), $newcmids);
        $this->assertSame([], array_intersect($oldcmids, $newcmids), 'every activity is rebuilt');
        $this->assertFalse($DB->record_exists('course_modules_completion', ['userid' => $student->id]),
            'completion of the earlier version is reset');
        $this->assertTrue(is_enrolled(\context_course::instance($course->id), $student->id), 'enrolments are kept');
        $this->assertSame(1, $DB->count_records('course', ['idnumber' => 'govern:training:sandbox-demo:en']));
    }

    public function test_replace_twice_gives_the_same_course(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->import('v2-demo');
        $a = $this->import('v2-demo', true);
        $shape = fn($id) => array_map(fn($s) => [$s['name'], array_column($s['cms'], 'name'), array_column($s['cms'], 'mod')],
            $this->describe($id));
        $first = $shape($a->courseid);
        $b = $this->import('v2-demo', true);
        $this->assertSame($a->courseid, $b->courseid);
        $this->assertSame($first, $shape($b->courseid));
        global $DB;
        $this->assertSame($b->activities, $DB->count_records('course_completion_criteria', ['course' => $b->courseid]));
    }

    public function test_replace_with_fewer_sections_removes_the_surplus(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $first = $this->import('v2-demo');
        $this->assertCount(4, $this->describe($first->courseid));
        $shorter = $this->variant('v2-demo', function (&$m) {
            array_pop($m['sections']);
        });
        $second = (new importer())->import(package::from_file($shorter), true);
        $this->assertSame($first->courseid, $second->courseid);
        $d = $this->describe($first->courseid);
        $this->assertSame([0, 1, 2], array_keys($d));
        $this->assertSame(['About this course', '1. First chapter'], [$d[1]['name'], $d[2]['name']]);
        $this->assertSame(1, count($this->cms_of($first->courseid, 'quiz')));
    }

    public function test_replace_on_a_training_never_imported_creates_it(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $r = $this->import('v2-demo', true);
        $this->assertTrue($r->created);
    }

    public function test_pass_mark_is_raised_to_the_site_minimum(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $r = $this->import('v2-passmark-60');
        $this->assertEquals(80.0, $r->passmark);
        $this->assertNotEmpty($r->warnings);
        $this->assertStringContainsString('below the site minimum', $r->warnings[0]);
        $this->assertCount(count(array_unique($r->warnings)), $r->warnings, 'one note per cause');
        foreach ($this->cms_of($r->courseid, 'quiz') as $cm) {
            $this->assertEquals(80.0, $this->quiz_of($cm)->gradepass);
        }
    }

    public function test_pass_mark_below_minimum_is_kept_when_the_site_allows_it(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        set_config('minpassmark', 50, 'local_governtraining');
        $r = $this->import('v2-passmark-60');
        $this->assertEquals(60.0, $r->passmark);
        $this->assertSame([], $r->warnings);
        foreach ($this->cms_of($r->courseid, 'quiz') as $cm) {
            $this->assertEquals(60.0, $this->quiz_of($cm)->gradepass);
        }
    }

    public function test_pass_mark_above_the_minimum_is_kept(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        set_config('minpassmark', 80, 'local_governtraining');
        $r = $this->import('v2-rich');           // Asks for 70, the site wants 80.
        $this->assertEquals(80.0, $r->passmark);
        set_config('minpassmark', 60, 'local_governtraining');
        $r = $this->import('v2-rich', true);
        $this->assertEquals(70.0, $r->passmark);
        $this->assertSame([], $r->warnings);
    }

    public function test_quiz_limits_come_from_the_package(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $r = $this->import('v2-attempts');
        $quizzes = $this->cms_of($r->courseid, 'quiz');
        $this->assertNotEmpty($quizzes);
        foreach ($quizzes as $cm) {
            $quiz = $this->quiz_of($cm);
            $this->assertEquals(2, $quiz->attempts);
            $this->assertEquals(15 * 60, $quiz->timelimit);
        }
    }

    public function test_a_quiz_can_draw_part_of_its_questions_at_random(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $path = $this->variant('v2-rich', function (&$m) {
            $m['sections'][1]['quiz']['draw'] = 2;           // Three questions in the bank.
        });
        $r = (new importer())->import(package::from_file($path));
        $quiz = $this->quiz_of($this->cms_of($r->courseid, 'quiz')[0]);
        $this->assertSame(2, $quiz->slots);
    }

    public function test_a_draw_larger_than_the_bank_is_refused_before_anything_is_made(): void {
        global $DB;
        $this->resetAfterTest();
        $path = $this->variant('v2-rich', function (&$m) {
            $m['sections'][1]['quiz']['draw'] = 9;
        });
        $this->expectException(\moodle_exception::class);
        try {
            package::from_file($path);
        } finally {
            $this->assertFalse($DB->record_exists('course', ['idnumber' => 'govern:training:security-basics:en']));
        }
    }

    public function test_open_enrolment_is_closed(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        // Make the site hand every new course an enabled self and guest enrolment, then check they are closed.
        foreach (['self', 'guest'] as $name) {
            set_config('defaultenrol', 1, "enrol_{$name}");
            set_config('status', ENROL_INSTANCE_ENABLED, "enrol_{$name}");
        }
        $r = $this->import('v2-demo');
        $instances = enrol_get_instances($r->courseid, false);
        $kinds = array_column($instances, 'enrol');
        $this->assertContains('self', $kinds);
        $this->assertContains('guest', $kinds);
        foreach ($instances as $i) {
            if (in_array($i->enrol, ['self', 'guest'], true)) {
                $this->assertEquals(ENROL_INSTANCE_DISABLED, $i->status, "{$i->enrol} enrolment is off");
            }
        }
        $this->assertSame([], array_filter(enrol_get_instances($r->courseid, true), fn($i) => in_array($i->enrol, ['self', 'guest'])));
    }

    public function test_replace_closes_open_enrolment_again(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $r = $this->import('v2-demo');
        global $DB;
        // An admin opens guest access by hand; the next replace shuts it.
        $plugin = enrol_get_plugin('guest');
        $guest = array_values(array_filter(enrol_get_instances($r->courseid, false), fn($i) => $i->enrol === 'guest'));
        if (!$guest) {
            $plugin->add_instance(get_course($r->courseid));
            $guest = array_values(array_filter(enrol_get_instances($r->courseid, false), fn($i) => $i->enrol === 'guest'));
        }
        $plugin->update_status($guest[0], ENROL_INSTANCE_ENABLED);
        $this->assertEquals(ENROL_INSTANCE_ENABLED, $DB->get_field('enrol', 'status', ['id' => $guest[0]->id]));
        $this->import('v2-demo', true);
        $this->assertEquals(ENROL_INSTANCE_DISABLED, $DB->get_field('enrol', 'status', ['id' => $guest[0]->id]));
    }

    public function test_manual_enrolment_is_left_alone(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $r = $this->import('v2-demo');
        $manual = array_filter(enrol_get_instances($r->courseid, false), fn($i) => $i->enrol === 'manual');
        $this->assertNotEmpty($manual);
        foreach ($manual as $i) {
            $this->assertEquals(ENROL_INSTANCE_ENABLED, $i->status);
        }
    }

    public function test_activity_name_filter_is_off_in_the_course(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        global $CFG;
        require_once($CFG->libdir . '/filterlib.php');
        filter_set_global_state('activitynames', TEXTFILTER_ON);
        $other = $this->getDataGenerator()->create_course();
        $this->assertArrayHasKey('activitynames', filter_get_active_in_context(\context_course::instance($other->id)),
            'control: the filter is on for an ordinary course');
        $r = $this->import('v2-demo');
        $this->assertArrayNotHasKey('activitynames', filter_get_active_in_context(\context_course::instance($r->courseid)));
    }

    public function test_course_goes_in_the_configured_category_and_a_taken_short_name_is_numbered(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        set_config('categoryname', 'Compliance', 'local_governtraining');
        $this->getDataGenerator()->create_course(['shortname' => 'sandbox-demo-en']);
        $r = $this->import('v2-demo');
        $course = get_course($r->courseid);
        $this->assertSame('sandbox-demo-en-2', $course->shortname);
        $this->assertSame('Compliance', $DB->get_field('course_categories', 'name', ['id' => $course->category]));
        $again = $this->import('v2-rich');
        $this->assertSame($course->category, get_course($again->courseid)->category, 'one category is reused');
    }

    public function test_thumbnail_becomes_the_course_overview_file(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $r = $this->import('v3-northwind');
        $files = get_file_storage()->get_area_files(\context_course::instance($r->courseid)->id, 'course', 'overviewfiles',
            0, 'id', false);
        $this->assertCount(1, $files);
        $this->assertSame('thumbnail.svg', reset($files)->get_filename());
        // A replace puts the picture back, one file only.
        $this->import('v3-northwind', true);
        $files = get_file_storage()->get_area_files(\context_course::instance($r->courseid)->id, 'course', 'overviewfiles',
            0, 'id', false);
        $this->assertCount(1, $files);
    }

    public function test_a_failed_import_leaves_no_course_behind(): void {
        global $DB;
        $this->resetAfterTest();
        $this->preventResetByRollback();
        $this->setAdminUser();
        $before = $DB->count_records('course');
        $path = $this->variant('v2-demo', function (&$m, &$files) {
            $files['questions/01.xml'] = '<quiz><question type="nosuchtype"><name><text>x</text></name></question></quiz>';
        });
        try {
            (new importer())->import(package::from_file($path));
            $this->fail('a question file Moodle cannot import must stop the import');
        } catch (\Throwable $e) {
            // What the web service does when a call ends in an error (webservice/lib.php exception_handler).
            abort_all_db_transactions();
        }
        $this->assertSame($before, $DB->count_records('course'));
        $this->assertFalse($DB->record_exists('course', ['idnumber' => 'govern:training:sandbox-demo:en']));
    }
}
