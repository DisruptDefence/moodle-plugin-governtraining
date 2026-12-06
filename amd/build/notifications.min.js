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
 * Redirect notification icon clicks to GOVERN² notifications.
 *
 * @module     local_governtraining/notifications
 * @copyright  2026 Martin Simard
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

export const init = (governUrl) => {
    // Wait for DOM to be ready
    const setupNotificationRedirect = () => {
        // Find the notification icon in the top bar
        const notificationToggle = document.querySelector('[data-region="popover-region-toggle"][data-region-content="notification"]');

        if (!notificationToggle) {
            return;
        }

        // Replace the click handler
        notificationToggle.addEventListener('click', (e) => {
            e.preventDefault();
            e.stopPropagation();
            // Open GOVERN notifications in the same tab
            window.location.href = governUrl + '/notifications';
        }, true); // Use capture to intercept before Moodle's handler

        // Update the notification icon to show it links externally
        notificationToggle.setAttribute('title', 'View notifications in GOVERN²');
        notificationToggle.setAttribute('aria-label', 'View notifications in GOVERN²');
    };

    // Run when DOM is ready
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', setupNotificationRedirect);
    } else {
        setupNotificationRedirect();
    }
};
