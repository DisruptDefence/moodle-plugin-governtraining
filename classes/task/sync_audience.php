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
 * After an import: copies the members of the course's govern cohorts from the directory and enrols them. A group
 * that cannot be read is left to the scheduled task and to sign-in.
 *
 * @package    local_governtraining
 * @copyright  2026 Martin Simard
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class sync_audience extends \core\task\adhoc_task {

    /**
     * @param int $courseid
     * @param int[] $cohorts
     */
    public static function queue(int $courseid, array $cohorts): void {
        $task = new self();
        $task->set_custom_data(['courseid' => $courseid, 'cohorts' => array_values($cohorts)]);
        \core\task\manager::queue_adhoc_task($task, true);
    }

    #[\Override]
    public function execute(): void {
        global $CFG, $DB;
        $data = $this->get_custom_data();
        foreach (\local_governtraining\sync::cohorts(array_map('intval', (array) $data->cohorts), false) as $group) {
            mtrace("Group '{$group}' could not be read from the directory; its cohort is unchanged.");
        }
        if ($DB->record_exists('course', ['id' => $data->courseid])) {
            require_once($CFG->dirroot . '/enrol/cohort/locallib.php');
            enrol_cohort_sync(new \null_progress_trace(), (int) $data->courseid);
        }
    }
}
