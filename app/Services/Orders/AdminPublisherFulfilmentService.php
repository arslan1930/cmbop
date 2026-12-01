<?php

namespace App\Services\Orders;

use App\Mail\OrderApprovedByAdvertiser;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Site;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\CheckoutSchemaService;
use App\Services\InAppNotificationService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * Admin actions on normal (non-Managed-by-SLB) publisher placements:
 * submit a live URL as the publisher, or force-complete and credit earnings.
 */
class AdminPublisherFulfilmentService
{
    public function __construct(
        private PublisherLiveUrlSubmissionService $liveUrls,
        private OrderItemSettlementService $settlement,
        private InAppNotificationService $notifications,
    ) {}

    public function canSubmitLiveUrl(Order $order, OrderItem $item): bool
    {
        return $this->isOpenPaidPublisherItem($order, $item)
            && in_array($order->status, ['pending', 'processing', 'review'], true);
    }

    public function canForceComplete(Order $order, OrderItem $item): bool
    {
        return $this->isOpenPaidPublisherItem($order, $item);
    }

    /**
     * @param  array<string, mixed>|null  $socialPostUrls
     * @return array{success: bool, status: int, message: string, body: array<string, mixed>}
     */
    public function submitLiveUrl(
        OrderItem $item,
        User $admin,
        string $liveUrl,
        string $reason,
        ?array $socialPostUrls = null,
    ): array {
        $item->loadMissing('order', 'site', 'disputes');
        $order = $item->order;
        if (! $order) {
            return $this->fail('Order not found.', 404);
        }

        $this->assertCanSubmitLiveUrl($order, $item);

        $site = $item->site ?: Site::find($item->site_id);
        if (! $site) {
            throw ValidationException::withMessages([
                'live_url' => 'This placement has no site, so a live URL cannot be submitted.',
            ]);
        }

        app(CheckoutSchemaService::class)->ensureCheckoutTables();
        $this->acceptIfStillPending($item, $order);
        $item = $item->fresh(['order', 'site']) ?? $item;
        $order = $item->order ?? $order->fresh();

        $result = $this->liveUrls->submit($item, $liveUrl, $site, $socialPostUrls);

        if ($result['success']) {
            ActivityLogger::tryLog(
                'order.admin_live_url_submitted',
                $admin->name.' submitted a live URL for order '.$order->order_number.' on behalf of the publisher',
                $order->fresh(),
                [
                    'order_item_id' => $item->id,
                    'live_url' => $liveUrl,
                    'reason' => $reason,
                ],
                $order->order_number,
                $admin
            );
            try {
                $this->notifications->recordOrderActivity(
                    $order->fresh() ?? $order,
                    'order.admin_live_url_submitted',
                    'Support submitted live URL',
                    $admin->name.' submitted the live URL on behalf of the publisher. Reason: '.$reason,
                    [
                        'actor' => $admin,
                        'icon' => 'link',
                        'badge_color' => 'info',
                        'meta' => ['order_item_id' => $item->id, 'reason' => $reason],
                    ]
                );
            } catch (\Throwable $e) {
                Log::warning('Failed to record admin live URL activity', [
                    'order_id' => $order->id,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return $result;
    }

    /**
     * @return array{success: bool, message: string}
     */
    public function forceComplete(OrderItem $item, User $admin, string $reason): array
    {
        $item->loadMissing('order', 'site', 'disputes');
        $order = $item->order;
        if (! $order) {
            throw ValidationException::withMessages([
                'reason' => 'Order not found.',
            ]);
        }

        $this->assertCanForceComplete($order, $item);

        $mailPayload = null;
        $creditedAmount = 0.0;
        $creditedPublisher = null;

        DB::transaction(function () use ($item, $order, &$mailPayload, &$creditedAmount, &$creditedPublisher) {
            $lockedOrder = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
            $lockedItem = OrderItem::query()->whereKey($item->id)->lockForUpdate()->firstOrFail();
            $lockedItem->loadMissing('disputes');

            $this->assertCanForceComplete($lockedOrder, $lockedItem);

            $result = $this->settlement->settleItem($lockedItem, $lockedOrder, false);
            if ($result['mail']) {
                $mailPayload = $result['mail'];
                $creditedAmount = (float) $result['amount'];
                $creditedPublisher = $result['publisher'];
            }

            $this->settlement->completeOrderWhenAllItemsSettled($lockedOrder);
        });

        $fresh = $order->fresh(['items', 'user']) ?? $order;

        ActivityLogger::tryLog(
            'order.admin_force_completed',
            $admin->name.' force-completed a placement on order '.$order->order_number.' and credited the publisher',
            $fresh,
            [
                'order_item_id' => $item->id,
                'reason' => $reason,
                'credited' => $creditedAmount,
            ],
            $order->order_number,
            $admin
        );

        try {
            $this->notifications->recordOrderActivity(
                $fresh,
                'order.admin_force_completed',
                'Support force-completed placement',
                $admin->name.' completed this placement and credited the publisher. Reason: '.$reason,
                [
                    'actor' => $admin,
                    'icon' => 'badge-check',
                    'badge_color' => 'success',
                    'meta' => ['order_item_id' => $item->id, 'reason' => $reason],
                ]
            );
        } catch (\Throwable $e) {
            Log::warning('Failed to record admin force-complete activity', [
                'order_id' => $order->id,
                'error' => $e->getMessage(),
            ]);
        }

        if ($mailPayload) {
            [$mailOrder, $mailItem, $mailSite, $mailPublisher] = $mailPayload;
            try {
                Mail::to($mailPublisher->email)->send(
                    new OrderApprovedByAdvertiser($mailOrder, $mailItem, $mailSite)
                );
            } catch (\Throwable $e) {
                Log::warning('Admin force-complete publisher email failed', [
                    'order_id' => $mailOrder->id,
                    'error' => $e->getMessage(),
                ]);
            }
            $this->notifications->notifyOrderCompleted(
                $fresh,
                $mailPublisher,
                $creditedAmount
            );
        } elseif ($creditedPublisher) {
            $this->notifications->notifyOrderCompleted($fresh, $creditedPublisher, $creditedAmount);
        }

        return [
            'success' => true,
            'message' => 'Placement completed and publisher earnings credited.',
        ];
    }

    private function isOpenPaidPublisherItem(Order $order, OrderItem $item): bool
    {
        if ($item->isManagedBySlb()) {
            return false;
        }
        if ($order->payment_status !== 'paid' || $order->payment_status === 'refunded') {
            return false;
        }
        if (in_array($order->status, ['completed', 'cancelled'], true)) {
            return false;
        }
        if ($item->isPayoutComplete()) {
            return false;
        }
        if ($order->isAwaitingScheduledRelease()) {
            return false;
        }
        if ($item->hasOpenDispute()) {
            return false;
        }

        return true;
    }

    private function assertCanSubmitLiveUrl(Order $order, OrderItem $item): void
    {
        $this->assertSharedGuards($order, $item);
        if (! in_array($order->status, ['pending', 'processing', 'review'], true)) {
            throw ValidationException::withMessages([
                'live_url' => 'This order is not open for a live URL.',
            ]);
        }
    }

    private function assertCanForceComplete(Order $order, OrderItem $item): void
    {
        $this->assertSharedGuards($order, $item);
    }

    private function assertSharedGuards(Order $order, OrderItem $item): void
    {
        if ($item->isManagedBySlb()) {
            throw ValidationException::withMessages([
                'reason' => 'Managed-by-SLB placements use the Managed orders desk, not these controls.',
            ]);
        }
        if ($order->payment_status !== 'paid') {
            throw ValidationException::withMessages([
                'reason' => 'Only a paid order can be handled here. Settle the payment first.',
            ]);
        }
        if ($order->status === 'cancelled' || $order->payment_status === 'refunded') {
            throw ValidationException::withMessages([
                'reason' => 'This order is cancelled or refunded and cannot be completed here.',
            ]);
        }
        if ($order->status === 'completed' || $item->isPayoutComplete()) {
            throw ValidationException::withMessages([
                'reason' => 'This placement is already completed. Publisher earnings will not be credited again.',
            ]);
        }
        if ($order->isAwaitingScheduledRelease()) {
            throw ValidationException::withMessages([
                'reason' => 'This scheduled order has not been released yet.',
            ]);
        }
        if ($item->hasOpenDispute()) {
            throw ValidationException::withMessages([
                'reason' => 'This placement has an open dispute. Resolve it before completing.',
            ]);
        }
    }

    private function acceptIfStillPending(OrderItem $item, Order $order): void
    {
        DB::transaction(function () use ($item, $order) {
            $lockedItem = OrderItem::query()->whereKey($item->id)->lockForUpdate()->firstOrFail();
            $lockedOrder = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            if ($lockedOrder->status === 'pending') {
                $lockedOrder->update(['status' => 'processing']);
            }

            $acceptedAtReady = ! Schema::hasColumn('order_items', 'accepted_at') || ! $lockedItem->accepted_at;
            if ($acceptedAtReady) {
                $payload = [];
                if (Schema::hasColumn('order_items', 'accepted_at')) {
                    $payload['accepted_at'] = now();
                }
                if (Schema::hasColumn('order_items', 'publisher_status')) {
                    $payload['publisher_status'] = 'accepted';
                }
                if ($payload !== []) {
                    $lockedItem->update($payload);
                }
            }
        });
    }

    /**
     * @return array{success: bool, status: int, message: string, body: array<string, mixed>}
     */
    private function fail(string $message, int $status): array
    {
        return [
            'success' => false,
            'status' => $status,
            'message' => $message,
            'body' => [
                'success' => false,
                'message' => $message,
            ],
        ];
    }
}
