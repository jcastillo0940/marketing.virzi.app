<?php

namespace App\Domain\Campaigns;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Redis;
use InvalidArgumentException;

class DeliveryQuotaLimiter
{
    private const LUA_RESERVE = <<<'LUA'
local clock = redis.call('TIME')
local now = tonumber(clock[1]) * 1000 + math.floor(tonumber(clock[2]) / 1000)
local member = ARGV[1]
local lease = tonumber(ARGV[9])
local globalKey = KEYS[1]
local domainKey = KEYS[2]
local concurrentKey = KEYS[3]

if redis.call('ZSCORE', globalKey, member) and redis.call('ZSCORE', concurrentKey, member) then
    return {1, '0'}
end

redis.call('ZREMRANGEBYSCORE', globalKey, '-inf', now - 86400000)
redis.call('ZREMRANGEBYSCORE', domainKey, '-inf', now - 86400000)
redis.call('ZREMRANGEBYSCORE', concurrentKey, '-inf', now)

local windows = {1000, 60000, 86400000}
local globalLimits = {tonumber(ARGV[2]), tonumber(ARGV[3]), tonumber(ARGV[4])}
local domainLimits = {tonumber(ARGV[5]), tonumber(ARGV[6]), tonumber(ARGV[7])}
local retryAt = 0

local function checkLimits(key, limits)
    local retry = 0
    for index, window in ipairs(windows) do
        local count = redis.call('ZCOUNT', key, '(' .. tostring(now - window), '+inf')
        local limit = limits[index]
        if count >= limit then
            local oldest = redis.call('ZRANGEBYSCORE', key, '(' .. tostring(now - window), '+inf', 'WITHSCORES', 'LIMIT', 0, limit)
            local score = tonumber(oldest[#oldest])
            if score and score + window + 1 > retry then
                retry = score + window + 1
            end
        end
    end
    return retry
end

retryAt = math.max(retryAt, checkLimits(globalKey, globalLimits))
retryAt = math.max(retryAt, checkLimits(domainKey, domainLimits))

local concurrent = tonumber(ARGV[8])
if redis.call('ZCARD', concurrentKey) >= concurrent then
    local oldest = redis.call('ZRANGE', concurrentKey, 0, 0, 'WITHSCORES')
    local leaseExpiry = tonumber(oldest[2])
    if leaseExpiry and leaseExpiry > retryAt then
        retryAt = leaseExpiry
    end
end

if retryAt > now then
    return {0, tostring(retryAt)}
end

redis.call('ZADD', globalKey, 'NX', now, member)
redis.call('ZADD', domainKey, 'NX', now, member)
redis.call('ZADD', concurrentKey, 'NX', now + lease, member)
redis.call('PEXPIRE', globalKey, 90000000)
redis.call('PEXPIRE', domainKey, 90000000)
redis.call('PEXPIRE', concurrentKey, lease + 60000)
return {1, '0'}
LUA;

    public function reserve(int $deliveryId, string $recipientDomain): DeliveryQuotaDecision
    {
        if (! $this->shouldUseRedis()) {
            return new DeliveryQuotaDecision(true);
        }

        $quota = config('campaigns.quota', []);
        $limits = [
            (int) ($quota['per_second'] ?? 1),
            (int) ($quota['per_minute'] ?? 60),
            (int) ($quota['per_day'] ?? 100),
            (int) ($quota['per_domain_second'] ?? 1),
            (int) ($quota['per_domain_minute'] ?? 20),
            (int) ($quota['per_domain_day'] ?? 50),
            (int) ($quota['max_concurrent'] ?? 1),
            (int) ($quota['lease_seconds'] ?? 120),
        ];
        if (min($limits) < 1) {
            throw new InvalidArgumentException('Delivery quota limits and lease duration must be positive integers.');
        }

        $prefix = rtrim((string) ($quota['prefix'] ?? 'sc-marketing:delivery-quota:v1'), ':');
        $redisPrefix = "{$prefix}:{newsletter-quota}";
        $globalKey = "{$redisPrefix}:global";
        $domainKey = "{$redisPrefix}:domain:".sha1(strtolower(trim($recipientDomain)));
        $concurrentKey = "{$redisPrefix}:concurrent";
        $arguments = [
            (string) $deliveryId,
            ...array_slice($limits, 0, 6),
            $limits[6],
            $limits[7] * 1000,
        ];

        $response = Redis::connection()->command('eval', [
            self::LUA_RESERVE,
            [$globalKey, $domainKey, $concurrentKey, ...$arguments],
            3,
        ]);
        if (! is_array($response) || count($response) < 2) {
            throw new \UnexpectedValueException('Redis returned an invalid delivery quota result.');
        }

        if ((int) $response[0] === 1) {
            return new DeliveryQuotaDecision(true);
        }

        $retryMilliseconds = (int) $response[1];
        $retryAt = CarbonImmutable::createFromTimestampUTC(intdiv($retryMilliseconds, 1000))
            ->addMilliseconds($retryMilliseconds % 1000);

        return new DeliveryQuotaDecision(false, $retryAt);
    }

    public function release(int $deliveryId): void
    {
        if (! $this->shouldUseRedis()) {
            return;
        }

        $prefix = rtrim((string) config('campaigns.quota.prefix', 'sc-marketing:delivery-quota:v1'), ':');
        Redis::connection()->command('zrem', ["{$prefix}:{newsletter-quota}:concurrent", (string) $deliveryId]);
    }

    private function shouldUseRedis(): bool
    {
        return ! app()->environment('testing') || (bool) config('campaigns.quota.redis_in_testing', false);
    }
}
