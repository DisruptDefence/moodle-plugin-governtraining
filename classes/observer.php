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

/**
 * At sign-in, the person's govern cohort memberships are read again from the directory.
 *
 * @package    local_governtraining
 * @copyright  2026 Martin Simard
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class observer {

    /**
     * @param \core\event\user_loggedin $event
     */
    public static function user_loggedin(\core\event\user_loggedin $event): void {
        global $DB;
        try {
            $user = $DB->get_record('user', ['id' => $event->objectid]);
            if ($user) {
                sync::user($user);
            }
        } catch (\Throwable $e) {
            // A sign-in never fails because of this.
            debugging('local_governtraining: audience sync at sign-in failed: ' . get_class($e), DEBUG_NORMAL);
        }
    }
}
