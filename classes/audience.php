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

use context_system;
use stdClass;

/**
 * Who a govern course is for. The package names directory groups ("access_groups"); each gets one cohort
 * (id number govern:ldap:<group>, owned by this plugin) that the course enrols as students through cohort sync.
 * Only this plugin's cohorts are ever added or taken away: other cohorts and manual enrolments are left alone.
 * Self and guest enrolment are off on govern courses. A package that does not name groups at all (older exports)
 * leaves the enrolments as they are; an empty list takes this plugin's away.
 *
 * @package    local_governtraining
 * @copyright  2026 Martin Simard
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class audience {

    /** The cohort id number prefix. */
    const PREFIX = 'govern:ldap:';
    /** The cohort component: members are managed by this plugin only. */
    const COMPONENT = 'local_governtraining';

    /**
     * Tells the person publishing which of the named groups the directory does not show.
     *
     * @param string[] $groups
     * @param string[] $warnings
     */
    public static function report(array $groups, array &$warnings): void {
        if (!$groups) {
            return;
        }
        try {
            $directory = new directory();
            foreach ($groups as $group) {
                if (!$directory->has_group($group)) {
                    $warnings[] = "The directory group '{$group}' was not found (or the directory account cannot see it): "
                        . 'nobody new is enrolled for it.';
                }
            }
        } catch (directory_unreadable $e) {
            $warnings[] = 'The directory could not be read, so the access groups were not checked: '
                . $e->getMessage() . '.';
        }
    }

    /**
     * Sets the course's enrolment methods. Reads nothing from the directory.
     *
     * @param stdClass $course
     * @param string[]|null $groups The package's list, or null when the package has none.
     * @param string[] $warnings Notes for the person publishing.
     * @return int[] The ids of the cohorts the course now enrols for this plugin.
     */
    public static function apply(stdClass $course, ?array $groups, array &$warnings): array {
        global $CFG, $DB;
        require_once($CFG->libdir . '/enrollib.php');
        require_once($CFG->dirroot . '/cohort/lib.php');

        foreach (enrol_get_instances($course->id, false) as $instance) {
            if (in_array($instance->enrol, ['self', 'guest'], true) && $instance->status == ENROL_INSTANCE_ENABLED
                    && ($plugin = enrol_get_plugin($instance->enrol))) {
                $plugin->update_status($instance, ENROL_INSTANCE_DISABLED);
            }
        }
        if ($groups === null) {
            return [];
        }
        $wanted = [];
        foreach ($groups as $group) {
            $cohort = self::cohort($group);
            if ($cohort === null) {
                $warnings[] = "A cohort with the id number " . self::PREFIX . "{$group} exists and is not this plugin's; "
                    . "the group was not applied.";
                continue;
            }
            $wanted[(int) $cohort->id] = $group;
        }
        $plugin = enrol_get_plugin('cohort');
        $have = [];
        foreach ($DB->get_records('enrol', ['courseid' => $course->id, 'enrol' => 'cohort']) as $instance) {
            $cohort = $DB->get_record('cohort', ['id' => $instance->customint1]);
            if (!$cohort || !self::is_ours($cohort)) {
                continue;
            }
            if (!isset($wanted[(int) $cohort->id])) {
                $plugin->delete_instance($instance);
                continue;
            }
            if ($instance->status != ENROL_INSTANCE_ENABLED) {
                $plugin->update_status($instance, ENROL_INSTANCE_ENABLED);
            }
            $have[(int) $cohort->id] = true;
        }
        $student = (int) $DB->get_field('role', 'id', ['shortname' => 'student'], MUST_EXIST);
        foreach (array_keys(array_diff_key($wanted, $have)) as $id) {
            $plugin->add_instance($course, ['customint1' => $id, 'roleid' => $student, 'customint2' => 0]);
        }
        if ($wanted && !enrol_is_enabled('cohort')) {
            $warnings[] = 'The "Cohort sync" enrolment method is disabled on this site: nobody is enrolled until it is on.';
        }
        if ($wanted && !is_enabled_auth('ldap')) {
            $warnings[] = 'LDAP authentication is not enabled on this site: the access groups cannot be filled.';
        }
        if ($wanted && (int) get_config('enrol_cohort', 'unenrolaction') !== ENROL_EXT_REMOVED_SUSPENDNOROLES) {
            $warnings[] = 'Set "Cohort sync", external unenrol action, to "Disable course enrolment and remove roles": '
                . 'as it is, a person who leaves a group loses their grades and completion in the course.';
        }
        return array_keys($wanted);
    }

    /**
     * The group's cohort, made on first use.
     *
     * @param string $group
     * @return stdClass|null null when the id number belongs to a cohort that is not ours.
     */
    private static function cohort(string $group): ?stdClass {
        global $DB;
        $idnumber = self::PREFIX . $group;
        $found = $DB->get_records_select('cohort', $DB->sql_equal('idnumber', ':idnumber', false),
            ['idnumber' => $idnumber], 'id', '*', 0, 1);
        if ($found) {
            $cohort = reset($found);
            return self::is_ours($cohort) ? $cohort : null;
        }
        $id = cohort_add_cohort((object) [
            'contextid' => context_system::instance()->id,
            'name' => \core_text::substr("GOVERN² {$group}", 0, 254),
            'idnumber' => $idnumber,
            'description' => 'Members are copied from the directory group of the same name. Do not edit.',
            'descriptionformat' => FORMAT_PLAIN,
            'component' => self::COMPONENT,
            'visible' => 0,
        ]);
        return $DB->get_record('cohort', ['id' => $id], '*', MUST_EXIST);
    }

    /**
     * @param stdClass $cohort
     * @return bool Made and managed by this plugin.
     */
    public static function is_ours(stdClass $cohort): bool {
        return $cohort->component === self::COMPONENT && str_starts_with((string) $cohort->idnumber, self::PREFIX);
    }
}
