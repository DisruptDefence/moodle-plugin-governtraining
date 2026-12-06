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

use context_module;
use core_course_category;
use moodle_exception;
use stdClass;

/**
 * Builds a compliance course from a GOVERN² course package (v1, v2 or v3). The baseline:
 *
 * - v1: section 1 = the lessons (overview first), section 2 = the assessment;
 * - v2 (a training of chapters): one section per manifest section, named after it, in order, holding its
 *   pages and then its quiz, when it has one (a quiz per chapter that has questions);
 * - v3: a section holds its "activities" in the order the package gives (page, quiz, File, URL, Folder);
 * - every page, File, URL and Folder completes when viewed; each quiz completes when PASSED;
 * - pass mark = the package's, but never below the site minimum (default 80%);
 * - the course is complete when ALL its activities are complete; no certificate.
 *
 * One course per slug + audience + language (course id number govern:<slug>:<track>:<lang>). A v2
 * training is known by its manifest course_key: govern:training:<slug>:<lang>; a v2 package without
 * one gets govern:<slug>:<track>:<lang>, or govern:<slug>:<lang> without an audience.
 * The package's "access_groups" decide who is enrolled ({@see audience}).
 * Importing it again needs $replace: the activities are rebuilt and everyone's completion of
 * the course is reset, since the training changed.
 *
 * @package    local_governtraining
 * @copyright  2026 Martin Simard
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class importer {

    /** @var string[] Notes for the person importing (pass mark raised, etc.). */
    public array $warnings = [];

    /**
     * Imports a package.
     *
     * @param package $p
     * @param bool $replace Rebuild the course if this training was imported before.
     * @return stdClass {courseid, url, created (bool), passmark (v2: the highest of the quizzes), activities, warnings}
     */
    public function import(package $p, bool $replace = false): stdClass {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/course/lib.php');
        require_once($CFG->dirroot . '/course/modlib.php');
        require_once($CFG->libdir . '/completionlib.php');

        $m = $p->manifest;
        $existing = $DB->get_record('course', ['idnumber' => $p->idnumber()]);
        if ($existing && !$replace) {
            throw new moodle_exception('alreadyimported', 'local_governtraining',
                new \moodle_url('/course/view.php', ['id' => $existing->id]), $existing->fullname);
        }

        // Asked BEFORE anything is written: nothing after the commit waits for the directory.
        $groups = array_key_exists('access_groups', $m) ? $m['access_groups'] : null;
        audience::report($groups ?? [], $this->warnings);

        $transaction = $DB->start_delegated_transaction();
        if ($existing) {
            $course = $this->reset_course($existing, $p);
        } else {
            $course = $this->create_course($p);
        }

        $cms = [];
        if ($p->is_v2()) {
            $passmark = 0.0;
            foreach ($p->sections as $i => $section) {
                $activities = $section['activities'] ?? null;
                if ($activities === null) {
                    // v2: its pages, then its quiz.
                    foreach ($section['pages'] as $page) {
                        $cms[] = $this->add_page($course, $page['title'], $page['html'], $p, $i + 1);
                    }
                    if ($section['quiz'] !== null) {
                        $mark = $this->pass_mark((float) $section['quiz']['pass_mark_percent']);
                        $passmark = max($passmark, $mark);
                        $cms[] = $this->add_quiz($course, $section['quiz'], $section['quiz']['xml'], $mark, $i + 1);
                    }
                    continue;
                }
                foreach ($activities as $a) {
                    $cms[] = $this->add_activity($course, $a, $section, $p, $i + 1, $passmark);
                }
            }
        } else {
            foreach ($m['pages'] as $page) {
                $cms[] = $this->add_page($course, $page['title'], $p->pages[$page['file']], $p);
            }
            $passmark = $this->pass_mark((float) $m['quiz']['pass_mark_percent']);
            $cms[] = $this->add_quiz($course, $m['quiz'], $p->questionsxml, $passmark);
        }
        $this->require_all_activities($course, $cms);
        $this->set_thumbnail($course, $p);
        $this->quiet_filters($course);
        $cohorts = audience::apply($course, $groups, $this->warnings);
        $transaction->allow_commit();
        if ($cohorts) {
            // The members come in the background: reading large groups here could time the publication out.
            task\sync_audience::queue((int) $course->id, $cohorts);
            $this->warnings[] = 'The members of the access groups are being enrolled in the background '
                . '(it needs Moodle\'s cron, usually a minute or so).';
        }

        rebuild_course_cache($course->id, true);
        $result = [
            'courseid' => (int) $course->id,
            'url' => (new \moodle_url('/course/view.php', ['id' => $course->id]))->out(false),
            'created' => !$existing,
            'passmark' => $passmark,
            'activities' => count($cms),
            'warnings' => $this->warnings,
        ];
        if ($groups !== null) {
            $result['access_groups'] = array_values($groups);
        }
        return (object) $result;
    }

    /**
     * Turns off the activity-names auto-link filter in a course we build: the lesson text is written by the
     * Training Builder, and the filter turned ordinary words such as "Overview" into links to our own activities.
     *
     * @param stdClass $course
     */
    private function quiet_filters(stdClass $course): void {
        global $CFG;
        require_once($CFG->libdir . '/filterlib.php');
        filter_set_local_state('activitynames', \context_course::instance($course->id)->id, TEXTFILTER_OFF);
    }

    /**
     * The course's own picture on the dashboard cards and course lists: the package's thumbnail becomes the course
     * overview file, replacing the one there. A package with no thumbnail leaves the course as it is.
     *
     * @param stdClass $course
     * @param package $p
     */
    private function set_thumbnail(stdClass $course, package $p): void {
        if ($p->thumbnail === null) {
            return;
        }
        $context = \context_course::instance($course->id);
        $fs = get_file_storage();
        $fs->delete_area_files($context->id, 'course', 'overviewfiles');
        $fs->create_file_from_string([
            'contextid' => $context->id, 'component' => 'course', 'filearea' => 'overviewfiles',
            'itemid' => 0, 'filepath' => '/', 'filename' => $p->thumbnail['name'],
        ], $p->thumbnail['data']);
    }

    /**
     * Adds one activity of a v3 section.
     *
     * @param stdClass $course
     * @param array $a The manifest's activity.
     * @param array $section The section (pages with html, quiz with xml).
     * @param package $p
     * @param int $number The course section number.
     * @param float $passmark The highest quiz pass mark so far (raised here).
     * @return int Course module id.
     */
    private function add_activity(stdClass $course, array $a, array $section, package $p, int $number,
            float &$passmark): int {
        $idnumber = 'govern:' . $a['key'];
        $intro = '<div class="govern-marking" role="note">' . s($a['classification']) . '</div>';
        switch ($a['type']) {
            case 'page':
                $page = $section['pages'][$a['page']];
                return $this->add_page($course, $page['title'], $page['html'], $p, $number, $idnumber, $intro,
                    $a['media'] ?? []);
            case 'quiz':
                $mark = $this->pass_mark((float) $section['quiz']['pass_mark_percent']);
                $passmark = max($passmark, $mark);
                return $this->add_quiz($course, $section['quiz'], $section['quiz']['xml'], $mark, $number, $idnumber,
                    $intro);
            default:
                return \local_governtraining\activities\resource::add($course, $number, $a, $p);
        }
    }

    /**
     * The package's pass mark, raised to the site minimum if it is lower.
     *
     * @param float $requested
     * @return float
     */
    private function pass_mark(float $requested): float {
        $min = (float) (get_config('local_governtraining', 'minpassmark') ?: 80);
        if ($requested < $min) {
            $warning = "The package's pass mark ({$requested}%) is below the site minimum; {$min}% is used.";
            if (!in_array($warning, $this->warnings, true)) {
                $this->warnings[] = $warning;
            }
            return $min;
        }
        return $requested;
    }

    /**
     * @param string $wanted
     * @return string The short name, numbered when another course already has it.
     */
    private function free_shortname(string $wanted): string {
        global $DB;
        $name = $wanted;
        for ($n = 2; $DB->record_exists('course', ['shortname' => $name]); $n++) {
            $name = "{$wanted}-{$n}";
        }
        return $name;
    }

    /**
     * @param package $p
     * @return stdClass The new course.
     */
    private function create_course(package $p): stdClass {
        $m = $p->manifest;
        $data = (object) [
            'category' => $this->category_id(),
            'fullname' => \core_text::substr($m['title'], 0, 254),
            'shortname' => $this->free_shortname($p->shortname()),
            'idnumber' => $p->idnumber(),
            'summary' => $this->summary_html($m),
            'summaryformat' => FORMAT_HTML,
            'format' => 'topics',
            'numsections' => $p->is_v2() ? count($p->sections) : 2,
            'enablecompletion' => 1,
            'showcompletionconditions' => 1,
            'newsitems' => 0,             // No Announcements forum.
            'showgrades' => 1,
            'lang' => '',
            'visible' => 1,
        ];
        $course = create_course($data);
        $course = $this->ensure_sections($course, $p);
        $this->name_sections($course, $p);
        return $course;
    }

    /**
     * Empties an earlier import of the same training so it can be rebuilt.
     *
     * @param stdClass $course
     * @param package $p
     * @return stdClass
     */
    private function reset_course(stdClass $course, package $p): stdClass {
        global $DB;
        $actions = \core_courseformat\formatactions::cm($course->id);
        foreach (get_fast_modinfo($course)->get_cms() as $cm) {
            $actions->delete($cm->id);
        }
        $completion = new \completion_info($course);
        $completion->delete_course_completion_data();
        $DB->delete_records('course_completion_criteria', ['course' => $course->id]);
        $DB->delete_records('course_completion_aggr_methd', ['course' => $course->id]);
        update_course((object) [
            'id' => $course->id,
            'fullname' => \core_text::substr($p->manifest['title'], 0, 254),
            'summary' => $this->summary_html($p->manifest),
            'summaryformat' => FORMAT_HTML,
            'enablecompletion' => 1,
            'newsitems' => 0,
        ]);
        $course = get_course($course->id);
        $course = $this->ensure_sections($course, $p);
        $this->name_sections($course, $p);
        return $course;
    }

    /**
     * Makes the course have section 0 plus exactly the sections the package needs (v1: 2; v2: one per
     * manifest section); an earlier import's surplus, now empty, sections are removed.
     *
     * @param stdClass $course
     * @param package $p
     * @return stdClass The course, reloaded.
     */
    private function ensure_sections(stdClass $course, package $p): stdClass {
        $needed = $p->is_v2() ? count($p->sections) : 2;
        course_create_sections_if_missing($course, range(0, $needed));
        $course = get_course($course->id);
        $all = get_fast_modinfo($course)->get_section_info_all();
        foreach (array_reverse($all, true) as $number => $section) {
            if ($number > $needed) {
                course_delete_section($course, $section, true);
            }
        }
        return get_course($course->id);
    }

    /**
     * @param stdClass $course
     * @param package $p
     */
    private function name_sections(stdClass $course, package $p): void {
        $m = $p->manifest;
        $sections = get_fast_modinfo($course)->get_section_info_all();
        if ($p->is_v2()) {
            foreach ($p->sections as $i => $section) {
                course_update_section($course, $sections[$i + 1], ['name' => \core_text::substr($section['title'], 0, 254)]);
            }
            return;
        }
        $assessment = $m['lang'] === 'fr' ? 'Évaluation' : 'Assessment';
        $lessons = $m['lang'] === 'fr' ? 'Leçons' : 'Lessons';
        course_update_section($course, $sections[1], ['name' => $lessons]);
        course_update_section($course, $sections[2], ['name' => $assessment]);
    }

    /**
     * @param array $m
     * @return string
     */
    private function summary_html(array $m): string {
        $mark = s($m['classification']);
        $bits = [];
        if (!empty($m['estimated_duration_minutes'])) {
            $bits[] = ($m['lang'] === 'fr' ? 'Durée' : 'Duration') . ': ' . (int) $m['estimated_duration_minutes'] . ' min';
        }
        if (!empty($m['version'])) {
            $bits[] = 'GOVERN² version ' . (int) $m['version'];
        }
        if (!empty($m['content_version'])) {
            $bits[] = ($m['lang'] === 'fr' ? 'Contenu' : 'Content') . ' ' . s($m['content_version']);
        }
        return "<div class=\"govern-marking\" role=\"note\">{$mark}</div>"
            . ($m['summary_html'] ?? '')
            . ($bits ? '<p class="govern-meta">' . implode(' · ', $bits) . '</p>' : '');
    }

    /**
     * The category trainings go in (created on first use).
     *
     * @return int
     */
    private function category_id(): int {
        global $DB;
        $name = trim((string) get_config('local_governtraining', 'categoryname')) ?: 'Training';
        $id = $DB->get_field('course_categories', 'id', ['idnumber' => 'govern-training']);
        if ($id) {
            return (int) $id;
        }
        return (int) core_course_category::create(['name' => $name, 'idnumber' => 'govern-training'])->id;
    }

    /**
     * Adds one lesson page, completed when viewed. Screenshot links assets/... are stored
     * as files of the page.
     *
     * @param stdClass $course
     * @param string $title
     * @param string $html
     * @param package $p
     * @param int $section The course section number.
     * @param string $idnumber The activity id number (v3: govern:<key>).
     * @param string $intro The activity description (v3: the marking).
     * @param string[] $mediaids v3: the media ids the page names; their files become the page's own.
     * @return int Course module id.
     */
    private function add_page(stdClass $course, string $title, string $html, package $p, int $section = 1,
            string $idnumber = '', string $intro = '', array $mediaids = []): int {
        global $CFG;
        require_once($CFG->libdir . '/resourcelib.php');
        $used = [];
        $own = [];
        if ($mediaids) {
            // A name is the file's own; two media with the same name in one page keep their ids apart.
            $names = [];
            foreach ($mediaids as $id) {
                $name = $p->media[$id]['name'];
                $own[$id] = isset($names[$name]) ? "{$id}-{$name}" : $name;
                $names[$name] = true;
            }
            $html = preg_replace_callback('~(\bsrc=")media/(a[0-9a-f]{12})/[^"/]+(")~',
                function ($m) use ($own) {
                    return isset($own[$m[2]]) ? $m[1] . '@@PLUGINFILE@@/' . rawurlencode($own[$m[2]]) . $m[3] : $m[0];
                }, $html);
        }
        $content = preg_replace_callback('~(<img\b[^>]*\bsrc=")(assets/[^"]+)(")~', function ($m) use (&$used, $p) {
            if (!isset($p->files[$m[2]])) {
                return $m[0];
            }
            $used[$m[2]] = true;
            return $m[1] . '@@PLUGINFILE@@/' . implode('/', array_map('rawurlencode', explode('/', $m[2]))) . $m[3];
        }, $html);

        $info = (object) [
            'modulename' => 'page',
            'cmidnumber' => $idnumber,
            'course' => $course->id,
            'section' => $section,
            'visible' => 1,
            'name' => \core_text::substr($title, 0, 254),
            'introeditor' => ['text' => $intro, 'format' => FORMAT_HTML, 'itemid' => 0],
            'content' => $content,
            'contentformat' => FORMAT_HTML,
            'display' => RESOURCELIB_DISPLAY_OPEN,
            'printintro' => 0,
            'printlastmodified' => 0,
            'completion' => COMPLETION_TRACKING_AUTOMATIC,
            'completionview' => COMPLETION_VIEW_REQUIRED,
        ];
        $info = create_module($info);

        $fs = get_file_storage();
        $context = context_module::instance($info->coursemodule);
        foreach (array_keys($used) as $path) {
            $fs->create_file_from_string([
                'contextid' => $context->id, 'component' => 'mod_page', 'filearea' => 'content',
                'itemid' => 0, 'filepath' => '/' . dirname($path) . '/', 'filename' => basename($path),
            ], $p->files[$path]);
        }
        foreach ($own as $id => $name) {
            $fs->create_file_from_pathname([
                'contextid' => $context->id, 'component' => 'mod_page', 'filearea' => 'content',
                'itemid' => 0, 'filepath' => '/', 'filename' => $name,
            ], $p->media[$id]['tmp']);
        }
        return (int) $info->coursemodule;
    }

    /**
     * Adds the assessment: a quiz out of 100, completed only when passed.
     *
     * @param stdClass $course
     * @param array $q The manifest's quiz.
     * @param string $xml Moodle XML of the questions.
     * @param float $passmark Percent.
     * @param int $section The course section number.
     * @param string $idnumber The activity id number (v3: govern:<key>).
     * @param string $intro The activity description (v3: the marking).
     * @return int Course module id.
     */
    private function add_quiz(stdClass $course, array $q, string $xml, float $passmark, int $section = 2,
            string $idnumber = '', string $intro = ''): int {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/mod/quiz/locallib.php');

        $info = (object) array_merge(self::quiz_defaults(), [
            'modulename' => 'quiz',
            'cmidnumber' => $idnumber,
            'course' => $course->id,
            'section' => $section,
            'visible' => 1,
            'name' => \core_text::substr($q['title'], 0, 254),
            'introeditor' => ['text' => $intro, 'format' => FORMAT_HTML, 'itemid' => 0],
            'grade' => 100,
            'gradepass' => $passmark,
            'attempts' => (int) ($q['max_attempts'] ?? 0),
            'timelimit' => (int) ($q['time_limit_minutes'] ?? 0) * 60,
            'shuffleanswers' => !empty($q['shuffle_options']) ? 1 : 0,
            'completion' => COMPLETION_TRACKING_AUTOMATIC,
            'completionusegrade' => 1,
            'completionpassgrade' => 1,
        ]);
        $info = create_module($info);
        $quiz = $DB->get_record('quiz', ['id' => $info->instance], '*', MUST_EXIST);
        $quiz->coursemodule = $info->coursemodule;

        $context = context_module::instance($info->coursemodule);
        $ids = $this->import_questions($course, $context, $xml);
        $draw = (int) ($q['draw'] ?? 0);
        if ($draw > 0) {
            // Every question stays in the quiz's own bank; the quiz draws $draw of them at random per attempt.
            $this->add_random_slots($quiz, $context, $draw, count($ids));
        } else {
            foreach ($ids as $id) {
                quiz_add_quiz_question($id, $quiz, 0);
            }
        }
        if (!empty($q['needs_marking'])) {
            $this->warnings[] = get_string('needsmarking', 'local_governtraining');
            if (!get_enrolled_users($context, 'mod/quiz:grade', 0, 'u.id', null, 0, 1)) {
                $this->warnings[] = get_string('nomarker', 'local_governtraining');
            }
        }
        \mod_quiz\quiz_settings::create($quiz->id)->get_grade_calculator()->recompute_quiz_sumgrades();
        if (!empty($q['shuffle_questions'])) {
            $DB->set_field('quiz_sections', 'shufflequestions', 1, ['quizid' => $quiz->id]);
        }
        $expected = (int) ($q['question_count'] ?? 0);
        if ($expected && $expected !== count($ids)) {
            $this->warnings[] = "The quiz has " . count($ids) . " questions; the package says {$expected}.";
        }
        return (int) $info->coursemodule;
    }

    /**
     * Makes the quiz draw $number questions at random, per attempt, from its own question bank category.
     *
     * @param stdClass $quiz The quiz record (with coursemodule).
     * @param context_module $context The quiz's context.
     * @param int $number How many questions each attempt gets.
     * @param int $pool How many questions the bank holds.
     * @throws moodle_exception
     */
    private function add_random_slots(stdClass $quiz, context_module $context, int $number, int $pool): void {
        global $CFG;
        require_once($CFG->libdir . '/questionlib.php');
        if ($number > $pool) {
            throw new moodle_exception('invalidpackage', 'local_governtraining', '',
                "draw must be from 1 to {$pool}");
        }
        $category = question_get_default_category($context->id, true);
        $filter = [
            'qpage' => 0,
            'cat' => "{$category->id},{$category->contextid}",
            'qperpage' => 100,
            'tabname' => 'questions',
            'sortdata' => [],
            'filter' => ['category' => [
                'jointype' => \core_question\local\bank\condition::JOINTYPE_DEFAULT,
                'values' => [$category->id],
                'filteroptions' => ['includesubcategories' => false],
            ]],
        ];
        $structure = \mod_quiz\structure::create_for_quiz(\mod_quiz\quiz_settings::create($quiz->id));
        $structure->add_random_questions(1, $number, $filter);
    }

    /**
     * Imports Moodle XML questions into the quiz's own question bank.
     *
     * @param stdClass $course
     * @param context_module $context The quiz's context.
     * @param string $xml
     * @return int[] Question ids, in file order.
     */
    private function import_questions(stdClass $course, context_module $context, string $xml): array {
        global $CFG;
        require_once($CFG->libdir . '/questionlib.php');
        require_once($CFG->dirroot . '/question/format.php');
        require_once($CFG->dirroot . '/question/format/xml/format.php');

        $category = question_get_default_category($context->id, true);
        $file = make_request_directory() . '/questions.xml';
        file_put_contents($file, $xml);

        $format = new \qformat_xml();
        $format->setCategory($category);
        $format->setContexts([$context]);
        $format->setCourse($course);
        $format->setFilename($file);
        $format->setRealfilename('questions.xml');
        $format->setMatchgrades('error');
        $format->setCatfromfile(false);
        $format->setContextfromfile(false);
        $format->setStoponerror(true);
        $format->set_display_progress(false);

        ob_start();
        $ok = $format->importpreprocess() && $format->importprocess() && $format->importpostprocess();
        $output = ob_get_clean();
        if (!$ok) {
            throw new moodle_exception('invalidpackage', 'local_governtraining', '',
                'questions.xml could not be imported: ' . trim(strip_tags($output)));
        }
        return array_map('intval', $format->questionids);
    }

    /**
     * Course completion = ALL the given activities complete.
     *
     * @param stdClass $course
     * @param int[] $cmids
     */
    private function require_all_activities(stdClass $course, array $cmids): void {
        global $CFG;
        require_once($CFG->dirroot . '/completion/criteria/completion_criteria_activity.php');
        $data = (object) ['id' => $course->id, 'criteria_activity' => array_fill_keys($cmids, 1)];
        (new \completion_criteria_activity())->update_config($data);

        foreach ([null, COMPLETION_CRITERIA_TYPE_ACTIVITY] as $type) {
            $aggregation = new \completion_aggregation(['course' => $course->id, 'criteriatype' => $type]);
            $aggregation->setMethod(COMPLETION_AGGREGATION_ALL);
            $aggregation->save();
        }
    }

    /**
     * Quiz settings not decided by the package (Moodle's own test defaults; feedback after submit).
     *
     * @return array
     */
    private static function quiz_defaults(): array {
        $review = [];
        foreach (['during', 'immediately', 'open', 'closed'] as $when) {
            foreach (['attempt', 'correctness', 'maxmarks', 'marks', 'specificfeedback', 'generalfeedback',
                    'rightanswer', 'overallfeedback'] as $what) {
                $review[$what . $when] = 1;
            }
        }
        return $review + [
            'timeopen' => 0, 'timeclose' => 0, 'preferredbehaviour' => 'deferredfeedback',
            'attemptonlast' => 0, 'grademethod' => QUIZ_GRADEHIGHEST, 'decimalpoints' => 2,
            'questiondecimalpoints' => -1, 'questionsperpage' => 1, 'sumgrades' => 0,
            'overduehandling' => 'autosubmit', 'graceperiod' => 86400, 'quizpassword' => '',
            'subnet' => '', 'browsersecurity' => '', 'delay1' => 0, 'delay2' => 0,
            'showuserpicture' => 0, 'showblocks' => 0, 'navmethod' => QUIZ_NAVMETHOD_FREE,
            'completionattemptsexhausted' => 0, 'completionminattempts' => 0,
        ];
    }
}
