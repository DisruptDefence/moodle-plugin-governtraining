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
 * Delivers the training player (quick checks, scenes) to lesson pages made by this plugin.
 *
 * @package    local_governtraining
 * @copyright  2026 Martin Simard
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class hook_callbacks {
    /**
     * On a page activity of a GOVERN² course (course module id number "govern:..."), load player/gtplayer.css and .js.
     *
     * @param \core\hook\output\before_http_headers $hook
     */
    public static function before_http_headers(\core\hook\output\before_http_headers $hook): void {
        global $PAGE;
        $cm = $PAGE->cm;
        if ($PAGE->pagetype !== 'mod-page-view' || !$cm || $cm->modname !== 'page' || !str_starts_with((string) $cm->idnumber, 'govern:')) {
            return;
        }
        $dir = __DIR__ . '/../player';
        if (!is_readable($dir . '/gtplayer.js') || !is_readable($dir . '/gtplayer.css')) {
            return;
        }
        $version = substr(self::player_version(), 0, 12);
        $PAGE->requires->css('/local/governtraining/player/gtplayer.css');
        $PAGE->requires->js(new \moodle_url('/local/governtraining/player/gtplayer.js', ['v' => $version]), false);
    }

    /**
     * On every page, if a GOVERN² URL is configured, load JavaScript to redirect notification icon clicks to GOVERN².
     *
     * @param \core\hook\output\before_standard_footer_html_generation $hook
     */
    public static function before_footer_html(\core\hook\output\before_standard_footer_html_generation $hook): void {
        global $PAGE;
        $governurl = get_config('local_governtraining', 'governurl');
        if (empty($governurl) || !filter_var($governurl, FILTER_VALIDATE_URL)) {
            return;
        }
        // Pass the GOVERN URL to JavaScript
        $PAGE->requires->js_call_amd('local_governtraining/notifications', 'init', [rtrim($governurl, '/')]);
    }

    /**
     * The sha256 of the player's script (player/VERSION), or '' when the player folder is missing.
     *
     * @return string
     */
    public static function player_version(): string {
        $dir = __DIR__ . '/../player';
        if (!is_readable($dir . '/gtplayer.js') || !is_readable($dir . '/gtplayer.css') || !is_readable($dir . '/VERSION')) {
            return '';
        }
        return trim((string) file_get_contents($dir . '/VERSION'));
    }
}
