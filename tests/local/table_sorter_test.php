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

use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests for the list-table row sorter.
 *
 * @package    mod_confscheduler
 * @category   test
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(table_sorter::class)]
final class table_sorter_test extends \basic_testcase {
    /**
     * Builds rows whose only cell is a label, with the given sort keys.
     *
     * @param array $keys Label => sort keys.
     * @return array Rows for table_sorter::sort().
     */
    private function rows(array $keys): array {
        $rows = [];
        foreach ($keys as $label => $sortkeys) {
            $rows[] = ['sortkeys' => $sortkeys, 'cells' => [$label]];
        }
        return $rows;
    }

    /**
     * Returns the labels of sorted rows.
     *
     * @param array $rows Sorted rows.
     * @return array Labels in order.
     */
    private function labels(array $rows): array {
        return array_map(fn(array $row): string => $row['cells'][0], $rows);
    }

    /**
     * Text sorts case-insensitively in natural order, both ways.
     */
    public function test_text_sorts_both_ways(): void {
        $rows = $this->rows([
            'b' => ['title' => 'beta talk'],
            'a' => ['title' => 'Alpha talk'],
            't10' => ['title' => 'Talk 10'],
            't9' => ['title' => 'talk 9'],
        ]);
        $this->assertSame(['a', 'b', 't9', 't10'], $this->labels(table_sorter::sort($rows, ['title' => SORT_ASC])));
        $this->assertSame(['t10', 't9', 'b', 'a'], $this->labels(table_sorter::sort($rows, ['title' => SORT_DESC])));
    }

    /**
     * Timestamps sort as numbers, not as text.
     */
    public function test_numbers_sort_numerically(): void {
        $rows = $this->rows([
            'late' => ['starttime' => 1783674000],
            'early' => ['starttime' => 999],
            'mid' => ['starttime' => 100000],
        ]);
        $this->assertSame(['early', 'mid', 'late'], $this->labels(table_sorter::sort($rows, ['starttime' => SORT_ASC])));
        $this->assertSame(['late', 'mid', 'early'], $this->labels(table_sorter::sort($rows, ['starttime' => SORT_DESC])));
    }

    /**
     * A second sort column breaks ties on the first; full ties keep their original order.
     */
    public function test_secondary_column_and_stable_ties(): void {
        $rows = $this->rows([
            'x1' => ['track' => 'Main', 'title' => 'Zed'],
            'x2' => ['track' => 'Main', 'title' => 'Ann'],
            'y1' => ['track' => 'Early', 'title' => 'Same'],
            'y2' => ['track' => 'Early', 'title' => 'Same'],
        ]);
        $sorted = table_sorter::sort($rows, ['track' => SORT_ASC, 'title' => SORT_ASC]);
        $this->assertSame(['y1', 'y2', 'x2', 'x1'], $this->labels($sorted));
    }

    /**
     * With no sort chosen, the rows keep their given order.
     */
    public function test_no_sort_keeps_order(): void {
        $rows = $this->rows(['c' => ['name' => 'c'], 'a' => ['name' => 'a'], 'b' => ['name' => 'b']]);
        $this->assertSame(['c', 'a', 'b'], $this->labels(table_sorter::sort($rows, [])));
    }
}
