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
 * Library callbacks of Exam Heartbeat.
 *
 * @package    local_examheartbeat
 * @author     Nexterday (https://github.com/Nexterday)
 * @copyright  2026 Nexterday
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

/**
 * Adds the dashboard to the settings of a quiz.
 *
 * @param settings_navigation $settingsnav The navigation.
 * @param context $context Page context.
 */
function local_examheartbeat_extend_settings_navigation(settings_navigation $settingsnav, context $context): void {
    global $PAGE;
    if (!$PAGE->cm || $PAGE->cm->modname !== 'quiz' || !has_capability('local/examheartbeat:view', $context)) {
        return;
    }
    $node = $settingsnav->find('modulesettings', navigation_node::TYPE_SETTING);
    $parent = $node ?: $settingsnav;
    $parent->add(
        get_string('openmonitor', 'local_examheartbeat'),
        new moodle_url('/local/examheartbeat/monitor.php', ['cmid' => $PAGE->cm->id]),
        navigation_node::TYPE_SETTING,
        null,
        'local_examheartbeat_monitor',
        new pix_icon('i/report', '')
    );
    // A tab of its own rather than an entry hidden in the more menu, where Moodle allows it.
    $item = $parent->find('local_examheartbeat_monitor', navigation_node::TYPE_SETTING);
    if ($item) {
        $item->set_force_into_more_menu(false);
        $item->set_show_in_secondary_navigation(true);
    }
}

/**
 * Adds the operations center to the course menu.
 *
 * @param navigation_node $parentnode The course navigation.
 * @param stdClass $course The course.
 * @param context_course $context The course context.
 */
function local_examheartbeat_extend_navigation_course(navigation_node $parentnode, stdClass $course, context_course $context): void {
    if (!has_capability('local/examheartbeat:view', $context)) {
        return;
    }
    $node = $parentnode->add(
        get_string('opscenter', 'local_examheartbeat'),
        new moodle_url('/local/examheartbeat/index.php'),
        navigation_node::TYPE_SETTING,
        null,
        'local_examheartbeat_ops',
        new pix_icon('i/report', '')
    );
    $node->set_force_into_more_menu(true);
}

/**
 * Serves screenshots.
 *
 * @param stdClass $course Course.
 * @param stdClass $cm Course module.
 * @param context $context Context.
 * @param string $filearea File area.
 * @param array $args Remaining path.
 * @param bool $forcedownload Whether to force a download.
 * @param array $options Options.
 * @return bool False when the file cannot be served.
 */
function local_examheartbeat_pluginfile($course, $cm, $context, string $filearea, array $args, bool $forcedownload, array $options = []): bool {
    global $DB;
    if ($context->contextlevel !== CONTEXT_MODULE || $filearea !== 'screenshot') {
        return false;
    }
    require_login($course, false, $cm);
    require_capability('local/examheartbeat:viewscreens', $context);
    $itemid = (int) array_shift($args);
    $filename = array_pop($args);
    $shot = $DB->get_record('local_examheartbeat_shot', ['id' => $itemid, 'cmid' => $cm->id]);
    if (!$shot) {
        return false;
    }
    $file = get_file_storage()->get_file($context->id, 'local_examheartbeat', 'screenshot', $itemid, '/', $filename);
    if (!$file) {
        return false;
    }
    send_stored_file($file, 0, 0, $forcedownload, ['cacheability' => 'private'] + $options);
    return true;
}
