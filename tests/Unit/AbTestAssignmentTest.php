<?php

namespace Tests\Unit;

use App\Domain\Campaigns\AbTestAssignment;
use InvalidArgumentException;
use Tests\TestCase;

class AbTestAssignmentTest extends TestCase
{
    public function test_assignment_is_stable_balanced_and_reserves_the_unselected_audience(): void
    {
        $service = new AbTestAssignment;
        $first = $service->assign(42, range(1, 12), 50);
        $second = $service->assign(42, [12, 11, 10, 9, 8, 7, 6, 5, 4, 3, 2, 1], 50);

        ksort($first);
        ksort($second);
        $this->assertSame($first, $second);
        $this->assertCount(12, $first);
        $this->assertSame(3, count(array_filter($first, fn ($variant) => $variant === 'A')));
        $this->assertSame(3, count(array_filter($first, fn ($variant) => $variant === 'B')));
        $this->assertSame(6, count(array_filter($first, fn ($variant) => $variant === null)));
    }

    public function test_duplicate_contact_ids_do_not_get_a_second_assignment(): void
    {
        $assignments = (new AbTestAssignment)->assign(7, [9, 9, 4, 6, 2, 1], 50);

        $this->assertCount(5, $assignments);
        $keys = array_keys($assignments);
        sort($keys);
        $this->assertSame([1, 2, 4, 6, 9], $keys);
    }

    public function test_assignment_rejects_invalid_runs_audience_sizes_and_test_percentages(): void
    {
        $service = new AbTestAssignment;

        foreach ([
            [0, [1, 2, 3], 20],
            [1, [1, 2], 20],
            [1, [1, 2, 3], 9],
            [1, [1, 2, 3], 51],
            [1, [1, 0, 3], 20],
        ] as [$runId, $ids, $percent]) {
            try {
                $service->assign($runId, $ids, $percent);
                $this->fail('Invalid assignment input must be rejected.');
            } catch (InvalidArgumentException) {
                $this->assertTrue(true);
            }
        }
    }
}
