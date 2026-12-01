<?php

namespace App\Domain\Campaigns;

use InvalidArgumentException;

class AbTestAssignment
{
    /**
     * @param  list<int>  $contactIds
     * @return array<int, 'A'|'B'|null>
     */
    public function assign(int $runId, array $contactIds, int $testPercent): array
    {
        if ($runId < 1 || $testPercent < 10 || $testPercent > 50) {
            throw new InvalidArgumentException('The run ID or A/B test percentage is invalid.');
        }

        $ids = [];
        foreach ($contactIds as $contactId) {
            if ($contactId < 1) {
                throw new InvalidArgumentException('Contact IDs must be positive integers.');
            }
            $ids[$contactId] = $contactId;
        }
        if (count($ids) < 3) {
            throw new InvalidArgumentException('An A/B test needs at least three unique contacts.');
        }

        $key = (string) config('app.key');
        if ($key === '') {
            throw new InvalidArgumentException('A stable application key is required for A/B assignment.');
        }

        $ranked = array_values($ids);
        usort($ranked, static function (int $left, int $right) use ($runId, $key): int {
            $leftRank = hash_hmac('sha256', $runId.':'.$left, $key);
            $rightRank = hash_hmac('sha256', $runId.':'.$right, $key);

            return [$leftRank, $left] <=> [$rightRank, $right];
        });

        $testCount = $this->testCohortSize(count($ranked), $testPercent);
        $assignments = array_fill_keys(array_values($ids), null);
        foreach (array_slice($ranked, 0, $testCount) as $index => $contactId) {
            $assignments[$contactId] = $index % 2 === 0 ? 'A' : 'B';
        }

        return $assignments;
    }

    public function testCohortSize(int $audienceSize, int $testPercent): int
    {
        if ($audienceSize < 3 || $testPercent < 10 || $testPercent > 50) {
            throw new InvalidArgumentException('The audience must leave a test cohort and a reserved cohort.');
        }

        return min($audienceSize - 1, max(2, (int) ceil($audienceSize * $testPercent / 100)));
    }
}
