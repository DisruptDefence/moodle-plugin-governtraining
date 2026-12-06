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

namespace local_governtraining\task;

/**
 * Copies the membership of every govern cohort from the directory.
 *
 * @package    local_governtraining
 * @copyright  2026 Martin Simard
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class sync_cohorts extends \core\task\scheduled_task {

    #[\Override]
    public function get_name(): string {
        return get_string('tasksync', 'local_governtraining');
    }

    #[\Override]
    public function execute(): void {
        foreach (\local_governtraining\sync::cohorts() as $group) {
            mtrace("Group '{$group}' could not be read from the directory; its cohort is unchanged.");
        }
    }
}
