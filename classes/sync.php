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

use stdClass;

/**
 * Copies the membership of this plugin's cohorts from the directory. A group that cannot be read keeps its
 * cohort exactly as it is. People without a Moodle account yet are added when they first sign in.
 *
 * @package    local_governtraining
 * @copyright  2026 Martin Simard
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class sync {

    /**
     * Syncs whole cohorts. A group that is not there may only be hidden from the directory account: its cohort is
     * emptied when two counted runs in a row miss it.
     *
     * @param int[]|null $ids Only these; null = every cohort of this plugin.
     * @param bool $countmissing false for the read that follows an import (it neither counts nor empties).
     * @return string[] The groups that could not be read (unchanged).
     */
    public static function cohorts(?array $ids = null, bool $countmissing = true): array {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/cohort/lib.php');
        $cohorts = self::ours($ids);
        if (!$cohorts) {
            return [];
        }
        $failed = [];
        $directory = null;
        foreach ($cohorts as $cohort) {
            $group = substr($cohort->idnumber, strlen(audience::PREFIX));
            try {
                $directory ??= new directory();
                $names = $directory->member_usernames($group);
            } catch (directory_unreadable $e) {
                debugging("local_governtraining: group '{$group}' unchanged: " . $e->getMessage(), DEBUG_NORMAL);
                $failed[] = $group;
                $directory = null;
                unset_config(self::missing($cohort), 'local_governtraining');
                continue;
            }
            if ($names === null) {
                if (!$countmissing) {
                    continue;
                }
                if (!get_config('local_governtraining', self::missing($cohort))) {
                    set_config(self::missing($cohort), 1, 'local_governtraining');
                    continue;
                }
                $names = [];
            } else {
                unset_config(self::missing($cohort), 'local_governtraining');
            }
            $wanted = [];
            foreach (array_chunk($names, 500) as $chunk) {
                [$in, $params] = $DB->get_in_or_equal($chunk, SQL_PARAMS_NAMED);
                $wanted += array_flip($DB->get_fieldset_select('user', 'id',
                    "username $in AND auth = 'ldap' AND deleted = 0 AND mnethostid = :host",
                    $params + ['host' => $CFG->mnet_localhost_id]));
            }
            $have = array_flip($DB->get_fieldset_select('cohort_members', 'userid', 'cohortid = ?', [$cohort->id]));
            foreach (array_keys(array_diff_key($wanted, $have)) as $userid) {
                cohort_add_member($cohort->id, $userid);
            }
            foreach (array_keys(array_diff_key($have, $wanted)) as $userid) {
                cohort_remove_member($cohort->id, $userid);
            }
        }
        return $failed;
    }

    /**
     * One person, in every cohort of this plugin (at sign-in).
     *
     * @param stdClass $user
     */
    public static function user(stdClass $user): void {
        global $CFG;
        require_once($CFG->dirroot . '/cohort/lib.php');
        if ($user->auth !== 'ldap' || !($cohorts = self::ours(null))) {
            return;
        }
        try {
            $directory = new directory();
        } catch (directory_unreadable $e) {
            debugging('local_governtraining: memberships unchanged at sign-in: ' . $e->getMessage(), DEBUG_NORMAL);
            return;
        }
        foreach ($cohorts as $cohort) {
            $group = substr($cohort->idnumber, strlen(audience::PREFIX));
            try {
                $inside = $directory->is_member($group, $user->username);
            } catch (directory_unreadable $e) {
                debugging("local_governtraining: group '{$group}' unchanged at sign-in: " . $e->getMessage(), DEBUG_NORMAL);
                continue;
            }
            if ($inside === null) {
                continue; // No such group: the scheduled task decides, on two runs.
            }
            $member = cohort_is_member($cohort->id, $user->id);
            if ($inside && !$member) {
                cohort_add_member($cohort->id, $user->id);
            } else if (!$inside && $member) {
                cohort_remove_member($cohort->id, $user->id);
            }
        }
    }

    /**
     * @param stdClass $cohort
     * @return string The setting that remembers the group was missing on the last counted run.
     */
    private static function missing(stdClass $cohort): string {
        return 'missing_' . (int) $cohort->id;
    }

    /**
     * @param int[]|null $ids
     * @return stdClass[]
     */
    private static function ours(?array $ids): array {
        global $DB;
        $cohorts = $DB->get_records('cohort', ['component' => audience::COMPONENT], 'id');
        return array_filter($cohorts, fn($c) => audience::is_ours($c) && ($ids === null || in_array((int) $c->id, $ids)));
    }
}
