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

namespace local_governtraining\form;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

/**
 * Upload form for a course package.
 *
 * @package    local_governtraining
 * @copyright  2026 Martin Simard
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class upload_form extends \moodleform {

    #[\Override]
    protected function definition() {
        $mform = $this->_form;
        $mform->addElement('filepicker', 'package', get_string('package', 'local_governtraining'), null,
            ['accepted_types' => ['.zip'], 'maxbytes' => \local_governtraining\package::MAX_ZIP]);
        $mform->addRule('package', null, 'required', null, 'client');
        $mform->addElement('advcheckbox', 'replace', get_string('replace', 'local_governtraining'));
        $this->add_action_buttons(false, get_string('import'));
    }
}
