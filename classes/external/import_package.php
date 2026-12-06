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

namespace local_governtraining\external;

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;
use local_governtraining\importer;
use local_governtraining\package;

/**
 * local_governtraining_import_package: GOVERN² publishes a course package it uploaded to
 * /webservice/upload.php (the draft item id that call returned).
 *
 * @package    local_governtraining
 * @copyright  2026 Martin Simard
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class import_package extends external_api {

    /**
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'draftitemid' => new external_value(PARAM_INT, 'Draft item id from /webservice/upload.php'),
            'replace' => new external_value(PARAM_BOOL, 'Rebuild the course if this training was imported before '
                . '(resets everyone\'s completion of it)', VALUE_DEFAULT, false),
        ]);
    }

    /**
     * @param int $draftitemid
     * @param bool $replace
     * @return array
     */
    public static function execute(int $draftitemid, bool $replace = false): array {
        global $USER;
        ['draftitemid' => $draftitemid, 'replace' => $replace] = self::validate_parameters(
            self::execute_parameters(), ['draftitemid' => $draftitemid, 'replace' => $replace]);
        $context = \context_system::instance();
        self::validate_context($context);
        require_capability('local/governtraining:import', $context);

        $fs = get_file_storage();
        $usercontext = \context_user::instance($USER->id);
        $files = $fs->get_area_files($usercontext->id, 'user', 'draft', $draftitemid, 'id', false);
        if (count($files) !== 1) {
            throw new \moodle_exception('invalidpackage', 'local_governtraining', '',
                'Upload exactly one package file before calling this function.');
        }
        $file = reset($files);
        $path = $file->copy_content_to_temp('local_governtraining');
        try {
            $result = (new importer())->import(package::from_file($path), $replace);
        } finally {
            @unlink($path);
            $fs->delete_area_files($usercontext->id, 'user', 'draft', $draftitemid);
        }
        $result = (array) $result;
        $result['player'] = \local_governtraining\hook_callbacks::player_version();
        return $result;
    }

    /**
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'courseid' => new external_value(PARAM_INT, 'The course id'),
            'url' => new external_value(PARAM_URL, 'The course page'),
            'created' => new external_value(PARAM_BOOL, 'True = new course, false = replaced'),
            'passmark' => new external_value(PARAM_FLOAT, 'Pass mark used, percent'),
            'activities' => new external_value(PARAM_INT, 'Activities that must be completed'),
            'warnings' => new external_multiple_structure(new external_value(PARAM_TEXT, 'Note')),
            'player' => new external_value(PARAM_ALPHANUM, 'The training player delivered by this plugin: the sha256 of '
                . 'player/gtplayer.js, empty when the player folder is missing'),
            'access_groups' => new external_multiple_structure(new external_value(PARAM_TEXT, 'Group name'),
                'The access groups applied; absent when the package names none', VALUE_OPTIONAL),
        ]);
    }
}
