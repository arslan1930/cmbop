<?php

namespace App\Services\Orders;

use App\Mail\LiveUrlSubmitted;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Site;
use App\Models\User;
use App\Services\Advertiser\AdvertiserOrderWebhookBridge;
use App\Services\CheckoutSchemaService;
use App\Services\InAppNotificationService;
use App\Services\LiveUrlHealthChecker;
use App\Support\OrderLifecycleMailSuppressor;
use App\Support\SocialPostUrlValidator;
use App\Support\UserFacingError;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;

/**
 * Publisher live-URL handoff (also used when an admin submits on their behalf).
 *
 * Same status change, advertiser notification, and 72-hour review clock as
 * the publisher Tasks "submit live URL" action.
 */
class PublisherLiveUrlSubmissionService
{
    /**
     * @param  array<string, mixed>|null  $socialPostUrls
     * @return array{success: bool, status: int, message: string, body: array<string, mixed>}
     */
    public function submit(OrderItem $orderItem, string $liveUrl, Site $site, ?array $socialPostUrls = null): array
    {
        app(CheckoutSchemaService::class)->ensureCheckoutTables();

        $suppressor = app(OrderLifecycleMailSuppressor::class);
        $suppressedOrderId = null;

        try {
            if ($orderItem->isContentRevisionRequested()) {
                return $this->fail(
                    'Wait for the advertiser to send the revised article before submitting a live URL.',
                    422
                );
            }

            $social = app(SocialPostUrlValidator::class)->normalize(
                $orderItem->enabledSocialChannels(),
                $socialPostUrls
            );

            $health = app(LiveUrlHealthChecker::class)->check($liveUrl);

            DB::beginTransaction();

            $suppressedOrderId = (int) $orderItem->order_id;
            $suppressor->suppress($suppressedOrderId, ['advertiser']);

            $orderItem = OrderItem::query()->whereKey($orderItem->id)->lockForUpdate()->firstOrFail();
            $order = Order::query()->whereKey($orderItem->order_id)->lockForUpdate()->firstOrFail();

            if ($order->payment_status !== 'paid') {
                DB::rollBack();
                $suppressor->forget($suppressedOrderId);
                $suppressedOrderId = null;

                return $this->fail('Order payment is not confirmed yet', 400);
            }

            if ($order->status === 'cancelled' || $order->payment_status === 'refunded') {
                DB::rollBack();
                $suppressor->forget($suppressedOrderId);
                $suppressedOrderId = null;

                return $this->fail('This order is no longer open for a live URL update.', 422);
            }

            if ($orderItem->isPayoutComplete()) {
                DB::rollBack();
                $suppressor->forget($suppressedOrderId);
                $suppressedOrderId = null;

                return $this->fail('This placement has already been paid. The live URL cannot be replaced from here.', 422);
            }

            if ($orderItem->isContentRevisionRequested()) {
                DB::rollBack();
                $suppressor->forget($suppressedOrderId);
                $suppressedOrderId = null;

                return $this->fail(
                    'Wait for the advertiser to send the revised article before submitting a live URL.',
                    422
                );
            }

            if (! in_array($order->status, ['processing', 'review'], true)) {
                DB::rollBack();
                $suppressor->forget($suppressedOrderId);
                $suppressedOrderId = null;

                return $this->fail('Accept the order before submitting a live URL.', 422);
            }

            $heldForSiblingRevision = OrderItem::orderHasOpenContentRevision(
                (int) $order->id,
                (int) $orderItem->id
            );

            if (Schema::hasColumn('order_items', 'live_url')) {
                $payload = [
                    'live_url' => $liveUrl,
                    'live_url_submitted_at' => now(),
                    'modification_requested' => 'no',
                    'auto_approve_triggered' => false,
                ];
                if (Schema::hasColumn('order_items', 'auto_approve_reminder_sent_at')) {
                    $payload['auto_approve_reminder_sent_at'] = null;
                }
                if (Schema::hasColumn('order_items', 'live_url_check_ok')) {
                    $payload['live_url_check_ok'] = $health['ok'];
                    $payload['live_url_http_status'] = $health['status'];
                    $payload['live_url_checked_at'] = $health['checked_at'];
                }
                if (Schema::hasColumn('order_items', 'social_post_urls')) {
                    $payload['social_post_urls'] = $social['urls'] === [] ? null : $social['urls'];
                }
                $orderItem->update($payload);
            } else {
                Log::warning('live_url column does not exist in order_items table');
            }

            if (! $heldForSiblingRevision && $order->status === 'processing') {
                $order->update(['status' => 'review']);
                $siblingHadLiveUrl = OrderItem::query()
                    ->where('order_id', $order->id)
                    ->where('id', '!=', $orderItem->id)
                    ->whereNotNull('live_url')
                    ->where('live_url', '!=', '')
                    ->exists();
                if ($siblingHadLiveUrl) {
                    OrderItem::restartAutoApproveClocksForOrder((int) $order->id);
                }
            }

            DB::commit();

            $advertiser = User::find($order->user_id);

            if (! $heldForSiblingRevision) {
                if ($advertiser && $advertiser->email) {
                    try {
                        Mail::to($advertiser->email)->send(new LiveUrlSubmitted($order, $orderItem, $site, $liveUrl));
                        Log::info('Live URL submitted email sent to advertiser', [
                            'order_id' => $order->id,
                            'advertiser_email' => $advertiser->email,
                            'order_number' => $order->order_number,
                            'live_url' => $liveUrl,
                        ]);
                    } catch (\Exception $e) {
                        Log::error('Failed to send live URL submitted email: '.$e->getMessage());
                    }
                }

                try {
                    app(InAppNotificationService::class)->notifyLiveUrlSubmitted($order, $orderItem, $site, $liveUrl);
                } catch (\Throwable $e) {
                    Log::error('Live URL saved but advertiser notification failed: '.$e->getMessage(), [
                        'order_id' => $order->id,
                        'order_item_id' => $orderItem->id,
                    ]);
                }
            }

            try {
                $packService = app(OrderPackService::class);
                if ($packService->available() && $order->order_pack_id) {
                    $pack = $packService->findForOrder($order);
                    if ($pack) {
                        $packService->notifyProgress($pack, $order, 'published');
                    }
                }
            } catch (\Throwable $e) {
                Log::warning('Pack progress notification failed: '.$e->getMessage(), [
                    'order_id' => $order->id,
                    'order_pack_id' => $order->order_pack_id,
                ]);
            }

            try {
                app(AdvertiserOrderWebhookBridge::class)->emitForItem($orderItem->fresh(), 'order.published');
            } catch (\Throwable) {
                // Advertiser webhook outbox is best-effort.
            }

            Log::info('Live URL submitted', [
                'order_item_id' => $orderItem->id,
                'order_id' => $orderItem->order_id,
                'site_id' => $site->id,
                'live_url' => $liveUrl,
                'social_post_urls' => $social['urls'],
                'held_in_processing_for_sibling_revision' => $heldForSiblingRevision,
            ]);

            try {
                $windowHours = OrderItem::autoApproveHours();
            } catch (\Throwable) {
                $windowHours = 72;
            }
            $windowDays = max(1, (int) ceil($windowHours / 24));
            $message = $heldForSiblingRevision
                ? 'Live URL saved. This order stays in progress until the advertiser sends the revised article for the other placement.'
                : "Live URL submitted successfully! The advertiser will now review your submission. The order will be auto-approved in about {$windowDays} day(s) ({$windowHours} hours) if not reviewed.";
            if (! $health['ok']) {
                $message .= ' Note: '.$health['message'];
            }
            foreach ($social['warnings'] as $warning) {
                $message .= ' Note: '.$warning;
            }

            return [
                'success' => true,
                'status' => 200,
                'message' => $message,
                'body' => [
                    'success' => true,
                    'message' => $message,
                    'live_url_check' => [
                        'ok' => $health['ok'],
                        'status' => $health['status'],
                        'message' => $health['message'],
                    ],
                    'social_post_urls' => $social['urls'],
                    'social_warnings' => $social['warnings'],
                ],
            ];
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Error submitting live URL: '.$e->getMessage());

            $message = UserFacingError::message($e, 'Failed to submit live URL. Please try again.');

            return $this->fail($message, 500);
        } finally {
            if ($suppressedOrderId) {
                $suppressor->forget($suppressedOrderId);
            }
        }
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
