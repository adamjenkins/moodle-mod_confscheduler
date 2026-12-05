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

namespace mod_confscheduler\local;

/**
 * Sorts the rows of a flexible_table built from PHP data rather than SQL.
 *
 * The plugin's list pages (the course index and the pending-notifications list) fill a
 * \core_table\flexible_table from arrays, so core's ORDER BY sorting does not apply. Each row
 * carries a sort key per sortable column; this class orders the rows by the table's
 * get_sort_columns() result: column order first, then ascending or descending.
 *
 * @package    mod_confscheduler
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class table_sorter {
    /**
     * Sorts rows by the given columns.
     *
     * Ints and floats compare as numbers, everything else as case-insensitive natural-order text.
     * Rows that tie on every sort column keep their original order.
     *
     * @param array $rows Rows, each an array with a 'sortkeys' array (column => value).
     * @param array $sortcolumns Column => SORT_ASC or SORT_DESC, as from get_sort_columns().
     * @return array The rows, re-indexed, in sorted order.
     */
    public static function sort(array $rows, array $sortcolumns): array {
        $rows = array_values($rows);
        if (!$sortcolumns) {
            return $rows;
        }

        $indexed = [];
        foreach ($rows as $position => $row) {
            $indexed[] = [$position, $row];
        }

        usort($indexed, function (array $a, array $b) use ($sortcolumns): int {
            foreach ($sortcolumns as $column => $direction) {
                $result = self::compare($a[1]['sortkeys'][$column] ?? null, $b[1]['sortkeys'][$column] ?? null);
                if ($result !== 0) {
                    return ((int) $direction === SORT_DESC) ? -$result : $result;
                }
            }
            return $a[0] <=> $b[0];
        });

        return array_map(fn(array $entry): array => $entry[1], $indexed);
    }

    /**
     * Compares two sort keys.
     *
     * @param mixed $a First key.
     * @param mixed $b Second key.
     * @return int Negative, zero or positive.
     */
    private static function compare($a, $b): int {
        if ((is_int($a) || is_float($a)) && (is_int($b) || is_float($b))) {
            return $a <=> $b;
        }
        return strnatcasecmp(\core_text::strtolower((string) $a), \core_text::strtolower((string) $b));
    }
}
