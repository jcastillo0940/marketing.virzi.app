<?php

namespace Tests\Unit;

use App\Domain\Campaigns\DeliveryQuotaLimiter;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Redis;
use Mockery;
use Tests\TestCase;

class DeliveryQuotaLimiterTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['campaigns.quota.redis_in_testing' => true]);
    }

    public function test_reservation_atomically_checks_global_and_domain_limits(): void
    {
        config(['campaigns.quota' => array_merge(config('campaigns.quota'), [
            'per_second' => 1, 'per_minute' => 30, 'per_day' => 100,
            'per_domain_second' => 1, 'per_domain_minute' => 20, 'per_domain_day' => 50,
            'max_concurrent' => 2, 'lease_seconds' => 120,
        ])]);
        $redis = Mockery::mock();
        $redis->shouldReceive('command')->once()->withArgs(function (string $command, array $arguments): bool {
            return $command === 'eval'
                && count($arguments) === 3
                && str_contains($arguments[0], "redis.call('TIME')")
                && $arguments[2] === 3
                && str_ends_with($arguments[1][0], ':global')
                && str_ends_with($arguments[1][1], ':domain:'.sha1('example.test'))
                && str_ends_with($arguments[1][2], ':concurrent')
                && $arguments[1][3] === '42'
                && $arguments[1][10] === 2
                && $arguments[1][11] === 120000;
        })->andReturn([1, '0']);
        Redis::shouldReceive('connection')->once()->andReturn($redis);

        $decision = app(DeliveryQuotaLimiter::class)->reserve(42, 'Example.TEST');

        $this->assertTrue($decision->allowed);
        $this->assertNull($decision->retryAt);
    }

    public function test_denied_reservation_returns_retry_time_without_approval(): void
    {
        $retryAt = CarbonImmutable::now('UTC')->addSeconds(12)->startOfSecond();
        $redis = Mockery::mock();
        $redis->shouldReceive('command')->once()->withArgs(fn (string $command, array $arguments): bool => $command === 'eval' && $arguments[2] === 3
        )->andReturn([0, (string) ($retryAt->getTimestamp() * 1000)]);
        Redis::shouldReceive('connection')->once()->andReturn($redis);

        $decision = app(DeliveryQuotaLimiter::class)->reserve(43, 'example.test');

        $this->assertFalse($decision->allowed);
        $this->assertTrue($decision->retryAt?->equalTo($retryAt));
    }

    public function test_defaults_are_conservative_and_concurrency_lease_can_be_released(): void
    {
        $this->assertSame(1, config('campaigns.quota.per_second'));
        $this->assertSame(60, config('campaigns.quota.per_minute'));
        $this->assertSame(100, config('campaigns.quota.per_day'));
        $this->assertSame(1, config('campaigns.quota.max_concurrent'));

        $redis = Mockery::mock();
        $redis->shouldReceive('command')->once()->withArgs(fn (string $command, array $arguments): bool => $command === 'zrem' && str_ends_with($arguments[0], ':concurrent') && $arguments[1] === '44'
        )->andReturn(1);
        Redis::shouldReceive('connection')->once()->andReturn($redis);

        app(DeliveryQuotaLimiter::class)->release(44);
    }
}
