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
 * A File (mod_resource): one uploaded file, completed when viewed. Also the entry point for every activity
 * type of a package other than page and quiz.
 *
 * @package    local_governtraining
 * @copyright  2026 Martin Simard
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class resource extends base {

    /**
     * @param stdClass $course
     * @param int $section
     * @param array $activity
     * @param package $p
     * @return int
     */
    public static function add(stdClass $course, int $section, array $activity, package $p): int {
        global $CFG;
        require_once($CFG->dirroot . '/course/modlib.php');
        require_once($CFG->libdir . '/resourcelib.php');
        switch ($activity['type']) {
            case 'url':
                return url::add($course, $section, $activity, $p);
            case 'folder':
                return folder::add($course, $section, $activity, $p);
            case 'file':
                break;
            default:
                throw new \moodle_exception('invalidpackage', 'local_governtraining', '',
                    'Unknown activity type: ' . $activity['type']);
        }
        $info = (object) (self::common($course, $section, $activity, 'resource') + [
            'files' => self::draft([$activity['media']], $p),
            'display' => RESOURCELIB_DISPLAY_AUTO,
            'showsize' => 1,
            'showtype' => 1,
            'showdate' => 0,
            'filterfiles' => 0,
            'popupwidth' => 620,
            'popupheight' => 450,
        ]);
        return (int) create_module($info)->coursemodule;
    }
}
