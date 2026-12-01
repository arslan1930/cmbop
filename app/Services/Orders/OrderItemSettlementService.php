<?php

namespace App\Services\Orders;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Site;
use App\Models\User;
use App\Models\Wallet;
use App\Services\CheckoutSchemaService;
use App\Services\Partners\PartnerSettlement;
use App\Services\Wallet\WalletLedgerService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Credits a publisher for a paid placement and marks the line complete.
 *
 * Shared by advertiser approval, auto-approve, and admin force-complete so
 * wallet, ledger, reserved-funds release, and idempotency stay identical.
 */
class OrderItemSettlementService
{
    public function __construct(
        private CheckoutSchemaService $schema,
        private WalletLedgerService $ledger,
        private OrderRefundService $refunds,
    ) {}

    /**
     * Caller must already hold a DB transaction with the order (and item) locked.
     *
     * @return array{
     *     credited: bool,
     *     amount: float,
     *     publisher: ?User,
     *     site: ?Site,
     *     skipped: ?string,
     *     mail: ?array{0: Order, 1: OrderItem, 2: Site, 3: User}
     * }
     */
    public function settleItem(OrderItem $item, Order $order, bool $autoApproved = false): array
    {
        $this->schema->ensureCheckoutTables();

        $alreadyPaid = $item->isPayoutComplete();
        $itemUpdate = [];
        if ($autoApproved) {
            $itemUpdate['auto_approve_triggered'] = true;
            $itemUpdate['auto_approve_at'] = Carbon::now();
        }
        $itemUpdate = array_merge($itemUpdate, $this->schema->filterExistingColumns('order_items', [
            'completed_at' => $item->completed_at ?? Carbon::now(),
            'publisher_status' => 'completed',
        ]));
        if ($itemUpdate !== []) {
            $item->forceFill($itemUpdate)->save();
        }

        $site = Site::find($item->site_id);
        if ($site) {
            try {
                Site::refreshCompletedOrdersCount((int) $site->id);
            } catch (\Throwable $e) {
                Log::warning('Settlement skipped completed_orders_count refresh', [
                    'order_id' => $order->id,
                    'site_id' => $site->id,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        $empty = [
            'credited' => false,
            'amount' => 0.0,
            'publisher' => null,
            'site' => $site,
            'skipped' => null,
            'mail' => null,
        ];

        if ($alreadyPaid) {
            $empty['skipped'] = 'already_paid';

            return $empty;
        }

        if ($item->isManagedBySlb()) {
            Log::info('Skipping publisher wallet credit for Managed by SLB settlement', [
                'order_id' => $order->id,
                'order_item_id' => $item->id,
            ]);
            $empty['skipped'] = 'managed_by_slb';

            return $empty;
        }

        $publisher = ($site && $site->publisher_id) ? User::find($site->publisher_id) : null;
        if ($publisher && class_exists(PartnerSettlement::class)
            && app(PartnerSettlement::class)->settleOnApproval($item)) {
            $empty['skipped'] = 'partner';
            $empty['publisher'] = $publisher;

            return $empty;
        }

        $publisherRoleId = Wallet::publisherRoleId();
        if (! $publisher || ! $publisherRoleId) {
            $empty['skipped'] = 'no_publisher';

            return $empty;
        }

        $credit = $item->cappedPublisherCredit();
        $publisherWallet = Wallet::lockOrCreateForRole(
            $publisher->id,
            $publisherRoleId,
            $credit['currency']
        );
        $amount = $credit['amount'];
        if ($credit['capped']) {
            Log::warning('Capping publisher payout to advertiser-paid amount', [
                'order_id' => $order->id,
                'order_item_id' => $item->id,
                'advertiser_paid' => $credit['advertiser_eur'],
                'uncapped_payout' => $credit['uncapped'],
                'publisher_currency' => $credit['currency'],
            ]);
        }
        $platformFee = $credit['platform_fee_eur'];
        $publisherWallet->credit($amount);

        $description = $autoApproved
            ? 'Publisher earnings (auto-approve) for order #'.($order->order_number ?? $order->id)
            : 'Publisher earnings for order #'.($order->order_number ?? $order->id);
        $meta = [
            'order_id' => $order->id,
            'platform_fee' => $platformFee,
            'advertiser_paid' => (float) $item->price,
        ];
        if ($autoApproved) {
            $meta['auto_approved'] = true;
        }

        try {
            $this->ledger->recordTransferIn(
                $publisherWallet,
                $amount,
                $item,
                'ORDER-ITEM-'.$item->id,
                $description,
                $meta
            );
        } catch (\Throwable $ledgerError) {
            Log::error('Settlement ledger write failed after publisher credit', [
                'order_id' => $order->id,
                'order_item_id' => $item->id,
                'error' => $ledgerError->getMessage(),
            ]);
        }

        Log::info('Payment transferred to publisher wallet', [
            'order_id' => $order->id,
            'order_item_id' => $item->id,
            'publisher_id' => $publisher->id,
            'advertiser_paid' => (float) $item->price,
            'publisher_payout' => $amount,
            'platform_fee' => $platformFee,
            'auto_approved' => $autoApproved,
        ]);

        return [
            'credited' => true,
            'amount' => $amount,
            'publisher' => $publisher,
            'site' => $site,
            'skipped' => null,
            'mail' => [$order, $item, $site, $publisher],
        ];
    }

    public function consumeReservedForOrder(Order $order): void
    {
        $advertiserRoleId = Wallet::advertiserRoleId();
        $advertiserWallet = $advertiserRoleId
            ? Wallet::lockOrCreateForRole((int) $order->user_id, (int) $advertiserRoleId)
            : null;
        if ($advertiserWallet) {
            $this->refunds->consumeReservedForSettledOrder($order, $advertiserWallet);
        }
    }

    /**
     * When every sibling line is settled, complete the order and release reserved funds.
     */
    public function completeOrderWhenAllItemsSettled(Order $order): bool
    {
        $siblings = OrderItem::query()
            ->where('order_id', $order->id)
            ->lockForUpdate()
            ->get();
        if (! $siblings->every(fn (OrderItem $item) => $this->itemIsCompleted($item))) {
            return false;
        }

        $order->update($this->schema->filterExistingColumns('orders', [
            'status' => 'completed',
            'completed_at' => Carbon::now(),
        ]));
        $this->consumeReservedForOrder($order);

        return true;
    }

    public function itemIsCompleted(OrderItem $item): bool
    {
        if ($item->auto_approve_triggered) {
            return true;
        }

        if (Schema::hasColumn('order_items', 'completed_at') && $item->completed_at) {
            return true;
        }

        return Schema::hasColumn('order_items', 'publisher_status')
            && $item->publisher_status === 'completed';
    }
}
