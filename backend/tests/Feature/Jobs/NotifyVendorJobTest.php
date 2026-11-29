<?php

declare(strict_types=1);

namespace Tests\Feature\Jobs;

use App\Data\Cart;
use App\Data\CartLine;
use App\Data\SubOrderSnapshot;
use App\Jobs\NotifyVendorJob;
use App\Services\OrderReadService;
use App\Services\OrderService;
use App\Services\VendorNotificationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use RuntimeException;
use Tests\Support\AssertsQueryCount;
use Tests\TestCase;

final class NotifyVendorJobTest extends TestCase
{
    use AssertsQueryCount;
    use RefreshDatabase;

    protected bool $seed = true;

    public function test_the_job_logs_the_vendor_notification_and_marks_the_sub_order_in_one_query(): void
    {
        $snapshot = $this->placeOneVendorOrder();
        $log = Log::spy();

        $this->assertQueryCount(1, fn() => $this->runJob($snapshot));

        $log->shouldHaveReceived('info')->once()->withArgs(static fn(string $message, array $context): bool => $message === 'vendor.notified'
            && $context['order_id'] === $snapshot->orderId
            && $context['sub_order_id'] === $snapshot->subOrderId
            && $context['vendor_id'] === 2
            && $context['vendor_email'] === 'vendors@megastore.example'
            && $context['total_agorot'] === 8_065);
        $row = DB::table('sub_orders')->where('id', $snapshot->subOrderId)->first();
        $this->assertSame('notified', $row?->status);
        $this->assertNotNull($row->notified_at);
    }

    public function test_the_order_reads_back_notified_after_the_job(): void
    {
        $snapshot = $this->placeOneVendorOrder();
        app(OrderReadService::class)->find($snapshot->orderId, 1); // cache it as pending

        $this->runJob($snapshot);

        $this->assertSame('notified', app(OrderReadService::class)->find($snapshot->orderId, 1)->subOrders[0]->status->value);
    }

    public function test_a_retried_job_does_not_change_an_already_notified_sub_order(): void
    {
        $snapshot = $this->placeOneVendorOrder();
        $this->runJob($snapshot);
        $notifiedAt = DB::table('sub_orders')->where('id', $snapshot->subOrderId)->value('notified_at');

        $this->travel(5)->minutes();
        $this->runJob($snapshot);
        (new NotifyVendorJob($snapshot))->failed(new RuntimeException('late failure'));

        $this->assertSame(['notified', $notifiedAt], array_values((array) DB::table('sub_orders')->where('id', $snapshot->subOrderId)->first(['status', 'notified_at'])));
    }

    public function test_a_job_that_runs_out_of_retries_marks_the_sub_order_failed(): void
    {
        $snapshot = $this->placeOneVendorOrder();

        (new NotifyVendorJob($snapshot))->failed(new RuntimeException('vendor endpoint down'));

        $this->assertSame('failed', DB::table('sub_orders')->where('id', $snapshot->subOrderId)->value('status'));
    }

    private function runJob(SubOrderSnapshot $snapshot): void
    {
        (new NotifyVendorJob($snapshot))->handle(app(VendorNotificationService::class));
    }

    private function placeOneVendorOrder(): SubOrderSnapshot
    {
        Queue::fake();
        app(OrderService::class)->place(new Cart(1, [new CartLine(1, 1)]), 8_065, 'job-test-key-' . random_int(100_000, 999_999));

        $snapshot = null;
        Queue::assertPushed(NotifyVendorJob::class, static function (NotifyVendorJob $job) use (&$snapshot): bool {
            $snapshot = $job->subOrder;

            return true;
        });
        $this->assertInstanceOf(SubOrderSnapshot::class, $snapshot);

        return $snapshot;
    }
}
