<?php

declare(strict_types=1);

namespace Tests\Feature\Api;

use App\Contracts\DiscountRuleInterface;
use App\Data\Cart;
use App\Data\CartLine;
use App\Jobs\NotifyVendorJob;
use App\Services\DiscountConfigService;
use App\Services\OrderService;
use App\Services\PricingService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use RuntimeException;
use Tests\Support\FixedAmountRule;

final class QueueTest extends ApiTestCase
{
    public function test_one_notify_job_per_sub_order_carrying_its_snapshot(): void
    {
        Queue::fake();

        $orderId = $this->apiPost('/api/orders', self::goldenCart() + ['expected_total_agorot' => 41_906], ['Idempotency-Key' => 'queue-test-key-0001'])->json('id');

        Queue::assertPushed(NotifyVendorJob::class, 3);
        Queue::assertPushed(NotifyVendorJob::class, static fn(NotifyVendorJob $job): bool => $job->subOrder->orderId === $orderId
            && $job->subOrder->vendorName === 'BookNook'
            && $job->subOrder->vendorEmail === 'shop@booknook.example'
            && $job->subOrder->itemCount === 1
            && $job->subOrder->totalAgorot === 20_349);
    }

    public function test_a_failed_insert_rolls_back_the_whole_order_and_pushes_no_job(): void
    {
        Queue::fake();
        // A discount pointing at a rule row that doesn't exist: the last insert hits the foreign key.
        FixedAmountRule::$discountRuleId = 999;
        FixedAmountRule::$amountAgorot = 100;
        $this->app->tag([FixedAmountRule::class], DiscountRuleInterface::TAG);
        $this->app->forgetInstance(PricingService::class);
        $this->app->forgetInstance(DiscountConfigService::class);
        $this->app->forgetInstance(OrderService::class);

        $total = $this->apiPost('/api/cart/quote', self::goldenCart())->json('totals.total_agorot');

        $this->apiPost('/api/orders', self::goldenCart() + ['expected_total_agorot' => $total], ['Idempotency-Key' => 'queue-test-key-0002'])
            ->assertStatus(500);

        $this->assertSame([0, 0, 0], [DB::table('orders')->count(), DB::table('sub_orders')->count(), DB::table('order_items')->count()]);
        Queue::assertNothingPushed();
    }

    /**
     * Queue::fake() records jobs at dispatch and ignores afterCommit(), so this runs on the real
     * sync driver, which honours it: a job that ran would write its vendor.notified log line.
     */
    public function test_jobs_wait_for_the_outermost_commit(): void
    {
        $log = Log::spy();

        // place() commits its own transaction, but an enclosing one still rolls everything back.
        try {
            DB::transaction(static function (): void {
                app(OrderService::class)->place(new Cart(1, [new CartLine(1, 1)]), 8_065, 'queue-test-key-0003');
                throw new RuntimeException('caller fails after placing');
            });
        } catch (RuntimeException) {
        }

        $this->assertSame(0, DB::table('orders')->count());
        $log->shouldNotHaveReceived('info', ['vendor.notified', \Mockery::any()]);
    }

    public function test_after_commit_the_sync_driver_runs_each_job(): void
    {
        $log = Log::spy();

        app(OrderService::class)->place(new Cart(1, [new CartLine(1, 1), new CartLine(3, 1)]), 8_065 + 10_174, 'queue-test-key-0004');

        $log->shouldHaveReceived('info')->with('vendor.notified', \Mockery::any())->twice();
        $this->assertSame(['notified', 'notified'], DB::table('sub_orders')->pluck('status')->all());
    }
}
