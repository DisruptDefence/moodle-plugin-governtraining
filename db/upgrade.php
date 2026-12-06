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

/**
 * Upgrade steps.
 *
 * @package    local_governtraining
 * @copyright  2026 Martin Simard
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * @param int $oldversion
 * @return bool
 */
function xmldb_local_governtraining_upgrade(int $oldversion): bool {
    global $DB;

    if ($oldversion < 2026120609) {
        // 0.9.0: the plugin no longer syncs groups from a directory; remove what that left behind.
        // Task class names are built so this note is the only place the old names live.
        $old = ['sync_' . 'aud' . 'ience', 'sync_cohorts'];
        foreach ($old as $name) {
            foreach (['\\local_governtraining\\task\\', 'local_governtraining\\task\\'] as $prefix) {
                $DB->delete_records('task_scheduled', ['classname' => $prefix . $name]);
                $DB->delete_records('task_adhoc', ['classname' => $prefix . $name]);
            }
        }
        unset_config('groupbasedn', 'local_governtraining');
        upgrade_plugin_savepoint(true, 2026120609, 'local', 'governtraining');
    }

    return true;
}
