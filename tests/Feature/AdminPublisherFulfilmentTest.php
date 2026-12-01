<?php

namespace Tests\Feature;

use App\Mail\LiveUrlSubmitted;
use App\Mail\OrderApprovedByAdvertiser;
use App\Models\ActivityLog;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderItemDispute;
use App\Models\Role;
use App\Models\Site;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use App\Services\LiveUrlHealthChecker;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class AdminPublisherFulfilmentTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();

        $this->swap(LiveUrlHealthChecker::class, new class extends LiveUrlHealthChecker
        {
            public function check(string $url): array
            {
                return ['ok' => true, 'status' => 200, 'checked_at' => now(), 'message' => 'OK'];
            }
        });
    }

    private function userWithRole(string $role): User
    {
        $roleModel = Role::firstOrCreate(['name' => $role]);
        $user = User::factory()->create([
            'email_verified_at' => now(),
            'active_role_id' => $roleModel->id,
        ]);
        $user->roles()->attach($roleModel->id);

        return $user->fresh();
    }

    private function siteFor(User $publisher): Site
    {
        return Site::create([
            'publisher_id' => $publisher->id,
            'site_name' => 'Admin Fulfilment Site',
            'site_url' => 'https://admin-fulfil.example',
            'domain' => 'admin-fulfil.example',
            'da' => 30,
            'dr' => 30,
            'traffic' => 1200,
            'country' => 'us',
            'language' => 'en',
            'countries' => ['us'],
            'languages' => ['en'],
            'category' => 'marketing',
            'price' => 50,
            'publication_time' => '5 days',
            'link_type' => 'dofollow',
            'description' => 'Test site',
            'verified' => true,
            'active' => true,
        ]);
    }

    /**
     * @return array{0: User, 1: User, 2: User, 3: Site, 4: Order, 5: OrderItem, 6: Wallet}
     */
    private function paidOrder(
        string $status = 'processing',
        string $paymentStatus = 'paid',
        array $itemExtra = [],
    ): array {
        $admin = $this->userWithRole('admin');
        $advertiser = $this->userWithRole('advertiser');
        $publisher = $this->userWithRole('publisher');
        $site = $this->siteFor($publisher);

        $publisherWallet = Wallet::create([
            'user_id' => $publisher->id,
            'role_id' => $publisher->active_role_id,
            'balance' => 0,
            'bonus_balance' => 0,
            'reserved_balance' => 0,
            'bonus_reserved' => 0,
            'currency' => 'EUR',
        ]);
        Wallet::create([
            'user_id' => $advertiser->id,
            'role_id' => $advertiser->active_role_id,
            'balance' => 0,
            'bonus_balance' => 0,
            'reserved_balance' => 57.5,
            'bonus_reserved' => 0,
            'currency' => 'EUR',
        ]);

        $order = Order::create([
            'user_id' => $advertiser->id,
            'order_number' => 'ORD-ADM-'.uniqid(),
            'reference_code' => 'REF-ADM-'.uniqid(),
            'subtotal' => 57.5,
            'tax' => 0,
            'total_amount' => 57.5,
            'payment_method' => 'wallet',
            'payment_status' => $paymentStatus,
            'status' => $status,
            'paid_at' => $paymentStatus === 'paid' ? now() : null,
        ]);

        $item = OrderItem::create(array_merge([
            'order_id' => $order->id,
            'site_id' => $site->id,
            'site_name' => $site->site_name,
            'site_url' => $site->site_url,
            'price' => 57.5,
            'publisher_price' => 50,
            'platform_fee_amount' => 7.5,
            'content_link' => 'https://example.com/article.docx',
            'accepted_at' => $status === 'pending' ? null : now()->subHour(),
            'publisher_status' => $status === 'pending' ? null : 'accepted',
            'modification_requested' => 'no',
        ], $itemExtra));

        return [$admin, $advertiser, $publisher, $site, $order->fresh('items'), $item->fresh(), $publisherWallet];
    }

    public function test_admin_order_show_offers_publisher_controls(): void
    {
        [$admin, , , , $order] = $this->paidOrder();

        $this->actingAs($admin)
            ->get(route('admin.orders.show', $order->id))
            ->assertOk()
            ->assertSee('Submit live URL for publisher', false)
            ->assertSee('Force complete (credit publisher)', false);
    }

    public function test_admin_can_submit_live_url_on_publishers_behalf(): void
    {
        [$admin, $advertiser, , $site, $order, $item] = $this->paidOrder();

        $this->actingAs($admin)
            ->post(route('admin.orders.items.live-url', $item), [
                'live_url' => 'https://admin-fulfil.example/published',
                'reason' => 'Publisher emailed the live URL.',
            ])
            ->assertRedirect();

        $item = $item->fresh();
        $this->assertSame('https://admin-fulfil.example/published', $item->live_url);
        $this->assertNotNull($item->live_url_submitted_at);
        $this->assertSame('review', $order->fresh()->status);

        Mail::assertQueued(LiveUrlSubmitted::class, function (LiveUrlSubmitted $mail) use ($advertiser) {
            return $mail->hasTo($advertiser->email);
        });

        $log = ActivityLog::query()->where('action', 'order.admin_live_url_submitted')->first();
        $this->assertNotNull($log);
        $this->assertSame($admin->id, $log->user_id);
        $this->assertSame('Publisher emailed the live URL.', $log->properties['reason']);
        $this->assertSame($site->id, $item->site_id);
    }

    public function test_admin_live_url_on_pending_order_accepts_then_starts_review(): void
    {
        [$admin, , , , $order, $item] = $this->paidOrder('pending');

        $this->actingAs($admin)
            ->post(route('admin.orders.items.live-url', $item), [
                'live_url' => 'https://admin-fulfil.example/from-pending',
                'reason' => 'Acting for the publisher.',
            ])
            ->assertRedirect();

        $item = $item->fresh();
        $this->assertNotNull($item->accepted_at);
        $this->assertSame('https://admin-fulfil.example/from-pending', $item->live_url);
        $this->assertSame('review', $order->fresh()->status);
    }

    public function test_admin_force_complete_credits_publisher_once(): void
    {
        [$admin, , $publisher, , $order, $item, $wallet] = $this->paidOrder();

        $this->actingAs($admin)
            ->post(route('admin.orders.items.force-complete', $item), [
                'reason' => 'Work is live; publisher cannot log in.',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame(50.0, (float) $wallet->fresh()->balance);
        $this->assertSame('completed', $order->fresh()->status);
        $this->assertNotNull($item->fresh()->completed_at);
        $this->assertSame('completed', $item->fresh()->publisher_status);
        $this->assertTrue(
            WalletTransaction::query()
                ->where('reference', 'ORDER-ITEM-'.$item->id)
                ->where('type', WalletTransaction::TYPE_TRANSFER_IN)
                ->exists()
        );

        Mail::assertQueued(OrderApprovedByAdvertiser::class, function (OrderApprovedByAdvertiser $mail) use ($publisher) {
            return $mail->hasTo($publisher->email);
        });

        $log = ActivityLog::query()->where('action', 'order.admin_force_completed')->first();
        $this->assertNotNull($log);
        $this->assertSame($admin->id, $log->user_id);

        $this->actingAs($admin)
            ->post(route('admin.orders.items.force-complete', $item), [
                'reason' => 'Try to pay them again please.',
            ])
            ->assertRedirect()
            ->assertSessionHas('error');

        $this->assertSame(50.0, (float) $wallet->fresh()->balance);
        $this->assertSame(
            1,
            WalletTransaction::query()
                ->where('reference', 'ORDER-ITEM-'.$item->id)
                ->where('type', WalletTransaction::TYPE_TRANSFER_IN)
                ->count()
        );
    }

    public function test_force_complete_refuses_unpaid_cancelled_refunded_and_managed(): void
    {
        [$admin, , , , $unpaidOrder, $unpaidItem] = $this->paidOrder('processing', 'pending');
        $this->actingAs($admin)
            ->post(route('admin.orders.items.force-complete', $unpaidItem), [
                'reason' => 'Trying to complete unpaid.',
            ])
            ->assertSessionHas('error');
        $this->assertSame('processing', $unpaidOrder->fresh()->status);

        [, , , , $cancelledOrder, $cancelledItem] = $this->paidOrder('cancelled');
        $this->actingAs($admin)
            ->post(route('admin.orders.items.force-complete', $cancelledItem), [
                'reason' => 'Trying to complete cancelled.',
            ])
            ->assertSessionHas('error');
        $this->assertSame('cancelled', $cancelledOrder->fresh()->status);

        [, , , , $refundedOrder, $refundedItem] = $this->paidOrder('processing', 'refunded');
        $this->actingAs($admin)
            ->post(route('admin.orders.items.force-complete', $refundedItem), [
                'reason' => 'Trying to complete refunded.',
            ])
            ->assertSessionHas('error');
        $this->assertSame('processing', $refundedOrder->fresh()->status);

        [, , , , $managedOrder, $managedItem] = $this->paidOrder('processing', 'paid', [
            'fulfilment_source' => 'managed_by_slb',
        ]);
        $this->actingAs($admin)
            ->post(route('admin.orders.items.force-complete', $managedItem), [
                'reason' => 'Trying to complete managed.',
            ])
            ->assertSessionHas('error');
        $this->assertSame('processing', $managedOrder->fresh()->status);
        $this->assertNull($managedItem->fresh()->completed_at);
    }

    public function test_force_complete_refuses_open_dispute(): void
    {
        [$admin, $advertiser, , , $order, $item] = $this->paidOrder();
        OrderItemDispute::ensureTable();
        OrderItemDispute::create([
            'order_id' => $order->id,
            'order_item_id' => $item->id,
            'opened_by' => $advertiser->id,
            'status' => OrderItemDispute::STATUS_OPEN,
            'reason' => 'Link was removed after going live.',
        ]);

        $this->actingAs($admin)
            ->post(route('admin.orders.items.force-complete', $item), [
                'reason' => 'Trying to complete disputed.',
            ])
            ->assertSessionHas('error');

        $this->assertSame('processing', $order->fresh()->status);
    }

    public function test_reason_is_required_for_both_actions(): void
    {
        [$admin, , , , , $item] = $this->paidOrder();

        $this->actingAs($admin)
            ->post(route('admin.orders.items.live-url', $item), [
                'live_url' => 'https://admin-fulfil.example/published',
            ])
            ->assertSessionHasErrors('reason');

        $this->actingAs($admin)
            ->post(route('admin.orders.items.force-complete', $item), [])
            ->assertSessionHasErrors('reason');
    }

    public function test_non_admins_cannot_use_the_actions(): void
    {
        [, $advertiser, $publisher, , , $item] = $this->paidOrder();

        $this->actingAs($advertiser)
            ->post(route('admin.orders.items.force-complete', $item), [
                'reason' => 'Let me credit myself.',
            ])
            ->assertForbidden();

        $this->actingAs($publisher)
            ->post(route('admin.orders.items.live-url', $item), [
                'live_url' => 'https://admin-fulfil.example/published',
                'reason' => 'I am the publisher.',
            ])
            ->assertForbidden();
    }
}
