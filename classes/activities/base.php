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

namespace local_governtraining\activities;

use local_governtraining\package;
use stdClass;

/**
 * What every non-page, non-quiz activity of a package shares: the id number, the description that opens with
 * the classification marking, "viewed" completion, and files placed in a draft area for create_module().
 *
 * @package    local_governtraining
 * @copyright  2026 Martin Simard
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
abstract class base {

    /**
     * Adds the activity to a course section.
     *
     * @param stdClass $course
     * @param int $section The course section number.
     * @param array $activity The manifest's activity (type, key, title, classification, ...).
     * @param package $p
     * @return int The course module id.
     */
    abstract public static function add(stdClass $course, int $section, array $activity, package $p): int;

    /**
     * The fields every activity of this kind has.
     *
     * @param stdClass $course
     * @param int $section
     * @param array $a
     * @param string $modname
     * @return array
     */
    protected static function common(stdClass $course, int $section, array $a, string $modname): array {
        $mark = '<div class="govern-marking" role="note">' . s($a['classification']) . '</div>';
        // The description the builder wrote already opens with the marking; a package without one gets it here.
        $intro = (string) ($a['description_html'] ?? '');
        if (!str_contains($intro, 'govern-marking')) {
            $intro = $mark . $intro;
        }
        return [
            'modulename' => $modname,
            'cmidnumber' => 'govern:' . $a['key'],
            'course' => $course->id,
            'section' => $section,
            'visible' => 1,
            'name' => \core_text::substr($a['title'], 0, 254),
            'introeditor' => ['text' => $intro, 'format' => FORMAT_HTML, 'itemid' => 0],
            'showdescription' => 1,
            'completion' => COMPLETION_TRACKING_AUTOMATIC,
            'completionview' => COMPLETION_VIEW_REQUIRED,
        ];
    }

    /**
     * Puts the package's media files in a new draft area of the signed-in user.
     *
     * @param string[] $ids Media ids.
     * @param package $p
     * @return int The draft item id.
     */
    protected static function draft(array $ids, package $p): int {
        global $USER;
        $fs = get_file_storage();
        $context = \context_user::instance($USER->id);
        $itemid = file_get_unused_draft_itemid();
        $taken = [];
        foreach ($ids as $id) {
            $name = $p->media[$id]['name'];
            if (isset($taken[$name])) {
                $name = "{$id}-{$name}";
            }
            $taken[$name] = true;
            $fs->create_file_from_pathname([
                'contextid' => $context->id, 'component' => 'user', 'filearea' => 'draft',
                'itemid' => $itemid, 'filepath' => '/', 'filename' => $name,
            ], $p->media[$id]['tmp']);
        }
        return $itemid;
    }
}
