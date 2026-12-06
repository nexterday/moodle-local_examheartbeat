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

namespace local_examheartbeat\local;

/**
 * Monitoring thresholds: site defaults overlaid with per quiz settings.
 *
 * @package    local_examheartbeat
 * @author     Nexterday (https://github.com/Nexterday)
 * @copyright  2026 Nexterday
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class config_manager {
    /** @var int[] Built in defaults, used until an administrator changes them. */
    public const DEFAULTS = [
        'enabled' => 1,
        'interval' => 15,
        'idlesecs' => 120,
        'lostsecs' => 60,
        'stucksecs' => 300,
        'tabswitchlimit' => 3,
        'focuslimit' => 6,
        'pastelimit' => 3,
        'ipmode' => 1,
        'screenmode' => 0,
        'shotinterval' => 60,
        'timelowsecs' => 300,
        'fastpercent' => 15,
        'notifyteachers' => 0,
        'batterylow' => 20,
        'latencyms' => 2000,
        'lagms' => 8000,
        'cameramode' => 0,
        'sebcheck' => 1,
    ];

    /** @var array[] Allowed range per setting. */
    private const RANGES = [
        'enabled' => [0, 1],
        'interval' => [5, 120],
        'idlesecs' => [30, 3600],
        'lostsecs' => [20, 900],
        'stucksecs' => [60, 3600],
        'tabswitchlimit' => [1, 50],
        'focuslimit' => [1, 100],
        'pastelimit' => [1, 100],
        'ipmode' => [0, 2],
        'screenmode' => [0, 3],
        'shotinterval' => [0, 600],
        'timelowsecs' => [60, 1800],
        'fastpercent' => [0, 90],
        'notifyteachers' => [0, 1],
        'batterylow' => [5, 50],
        'latencyms' => [500, 10000],
        'lagms' => [1000, 60000],
        'cameramode' => [0, 2],
        'sebcheck' => [0, 1],
    ];

    /** @var array Settings per quiz, kept for the length of a request. */
    private static array $cache = [];

    /**
     * Forgets everything cached in this request.
     */
    public static function reset(): void {
        self::$cache = [];
    }

    /**
     * Validates settings and fills the gaps from the given fallback.
     *
     * The lost threshold is always at least two heartbeat intervals so a single slow request is never a loss.
     *
     * @param array $values Settings, possibly partial or out of range.
     * @param array $fallback Values to use for anything missing.
     * @return array Complete, valid settings.
     */
    public static function clean(array $values, array $fallback = self::DEFAULTS): array {
        $out = [];
        foreach (self::RANGES as $key => [$min, $max]) {
            $value = $values[$key] ?? $fallback[$key] ?? self::DEFAULTS[$key];
            $out[$key] = logic::clamp($value, $min, $max);
        }
        $out['lostsecs'] = max($out['lostsecs'], $out['interval'] * 2 + 5);
        return $out;
    }

    /**
     * Site wide defaults chosen by the administrator.
     *
     * @return array
     */
    public static function site_defaults(): array {
        $values = [];
        foreach (self::DEFAULTS as $key => $default) {
            $stored = get_config('local_examheartbeat', 'def_' . $key);
            $values[$key] = ($stored === false || $stored === null || $stored === '') ? $default : (int) $stored;
        }
        return self::clean($values);
    }

    /**
     * Effective settings of a quiz.
     *
     * @param int $quizid Quiz id.
     * @return array
     */
    public static function get(int $quizid): array {
        global $DB;
        if (isset(self::$cache[$quizid])) {
            return self::$cache[$quizid];
        }
        $defaults = self::site_defaults();
        $json = $DB->get_field('local_examheartbeat_config', 'config', ['quizid' => $quizid]);
        $stored = $json ? json_decode($json, true) : null;
        self::$cache[$quizid] = self::clean(is_array($stored) ? $stored : [], $defaults);
        return self::$cache[$quizid];
    }

    /**
     * Saves the settings of a quiz.
     *
     * @param int $quizid Quiz id.
     * @param array $values New settings, partial updates are fine.
     * @return array The settings now in effect.
     */
    public static function save(int $quizid, array $values): array {
        global $DB;
        $clean = self::clean($values, self::get($quizid));
        $row = $DB->get_record('local_examheartbeat_config', ['quizid' => $quizid]);
        $json = json_encode($clean);
        if ($row) {
            $row->config = $json;
            $row->timemodified = time();
            $DB->update_record('local_examheartbeat_config', $row);
        } else {
            $DB->insert_record('local_examheartbeat_config', (object) [
                'quizid' => $quizid,
                'config' => $json,
                'lastevaluated' => 0,
                'lastpoll' => 0,
                'timemodified' => time(),
            ]);
        }
        unset(self::$cache[$quizid]);
        return self::get($quizid);
    }

    /**
     * Makes sure a bookkeeping row exists for a quiz.
     *
     * @param int $quizid Quiz id.
     * @return \stdClass
     */
    public static function row(int $quizid): \stdClass {
        global $DB;
        $row = $DB->get_record('local_examheartbeat_config', ['quizid' => $quizid]);
        if (!$row) {
            $id = $DB->insert_record('local_examheartbeat_config', (object) [
                'quizid' => $quizid,
                'config' => null,
                'lastevaluated' => 0,
                'lastpoll' => 0,
                'timemodified' => time(),
            ]);
            $row = $DB->get_record('local_examheartbeat_config', ['id' => $id], '*', MUST_EXIST);
        }
        return $row;
    }

    /**
     * Records that a proctor dashboard is watching.
     *
     * @param int $quizid Quiz id.
     * @param int $now Current time.
     */
    public static function touch_poll(int $quizid, int $now): void {
        global $DB;
        $row = self::row($quizid);
        $row->lastpoll = $now;
        $DB->update_record('local_examheartbeat_config', $row);
    }
}
