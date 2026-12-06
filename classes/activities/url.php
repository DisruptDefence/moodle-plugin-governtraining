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
use moodle_exception;
use stdClass;

/**
 * A link (mod_url), completed when viewed. Only an http or https address is accepted.
 *
 * @package    local_governtraining
 * @copyright  2026 Martin Simard
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class url extends base {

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
        if (package::link_refusal($activity['url']) !== null) {
            throw new moodle_exception('invalidpackage', 'local_governtraining', '',
                'A link must be an http or https address.');
        }
        $info = (object) (self::common($course, $section, $activity, 'url') + [
            'externalurl' => $activity['url'],
            'display' => RESOURCELIB_DISPLAY_AUTO,
            'popupwidth' => 620,
            'popupheight' => 450,
        ]);
        return (int) create_module($info)->coursemodule;
    }
}
