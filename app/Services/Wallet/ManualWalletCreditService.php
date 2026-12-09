<?php

namespace App\Services\Wallet;

use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use App\Services\InAppNotificationService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class ManualWalletCreditService
{
    public const MAX_AMOUNT = 100000.0;

    public const USER_DESCRIPTION_FALLBACK = 'Balance adjustment by SEOLinkBuildings';

    public const REFERENCE_PREFIX = 'MANUAL-CREDIT-';

    public function __construct(
        private WalletLedgerService $ledger,
        private InAppNotificationService $notifications,
    ) {}

    /**
     * Credit a wallet from the admin panel. Safe to retry with the same
     * idempotency key — a replay returns the original ledger row and does
     * not change the balance again.
     *
     * @return array{transaction: WalletTransaction, amount: float, replayed: bool, user_description: string, wallet: Wallet}
     */
    public function credit(
        Wallet $wallet,
        User $admin,
        float $amount,
        string $reason,
        ?string $userNote,
        string $idempotencyKey
    ): array {
        $amount = round($amount, 2);
        $reason = trim($reason);
        $userNote = $this->sanitizeUserNote($userNote);
        $idempotencyKey = trim($idempotencyKey);

        $this->assertCreditable($amount, $reason, $idempotencyKey);

        if (! Wallet::tableAvailable()) {
            throw ValidationException::withMessages([
                'amount' => 'Wallets are unavailable on this database.',
            ]);
        }

        try {
            $ledgerReady = Schema::hasTable('wallet_transactions');
        } catch (\Throwable) {
            $ledgerReady = false;
        }
        if (! $ledgerReady) {
            throw ValidationException::withMessages([
                'amount' => 'Funds cannot be added because the wallet ledger is missing.',
            ]);
        }

        $userDescription = $userNote !== '' ? $userNote : self::USER_DESCRIPTION_FALLBACK;
        $reference = $this->referenceFromKey($idempotencyKey);

        $result = DB::transaction(function () use ($wallet, $admin, $amount, $reason, $userNote, $userDescription, $reference) {
            $wallet = Wallet::query()->whereKey($wallet->id)->lockForUpdate()->firstOrFail();

            $existing = WalletTransaction::query()
                ->where('wallet_id', $wallet->id)
                ->where('type', WalletTransaction::TYPE_MANUAL_CREDIT)
                ->where('reference', $reference)
                ->first();
            if ($existing) {
                return [
                    'transaction' => $existing,
                    'amount' => round((float) $existing->amount, 2),
                    'replayed' => true,
                    'user_description' => (string) ($existing->description ?: $userDescription),
                    'wallet' => $wallet,
                ];
            }

            $wallet->credit($amount);

            $transaction = $this->ledger->recordManualCredit(
                $wallet,
                $amount,
                $userDescription,
                $reference,
                [
                    'kind' => 'manual_credit',
                    'credited_by' => $admin->id,
                    'reason' => $reason,
                    'user_note' => $userNote !== '' ? $userNote : null,
                ]
            );

            if (! $transaction) {
                throw ValidationException::withMessages([
                    'amount' => 'The credit could not be recorded on the wallet ledger.',
                ]);
            }

            return [
                'transaction' => $transaction,
                'amount' => $amount,
                'replayed' => false,
                'user_description' => $userDescription,
                'wallet' => $wallet,
            ];
        });

        if (! $result['replayed']) {
            $this->notifyUser($result['wallet'], $result['amount'], $result['user_description']);
        }

        return $result;
    }

    public function referenceFromKey(string $idempotencyKey): string
    {
        return self::REFERENCE_PREFIX.strtoupper(preg_replace('/[^A-Za-z0-9\-_]/', '', $idempotencyKey) ?? '');
    }

    private function assertCreditable(float $amount, string $reason, string $idempotencyKey): void
    {
        if ($amount <= 0) {
            throw ValidationException::withMessages([
                'amount' => 'Enter an amount greater than zero.',
            ]);
        }

        if ($amount > self::MAX_AMOUNT) {
            throw ValidationException::withMessages([
                'amount' => 'Amount cannot exceed €'.number_format(self::MAX_AMOUNT, 2).'.',
            ]);
        }

        $reasonLength = mb_strlen($reason);
        if ($reasonLength < 5 || $reasonLength > 500) {
            throw ValidationException::withMessages([
                'reason' => 'Please provide an internal reason between 5 and 500 characters.',
            ]);
        }

        if (strlen($idempotencyKey) < 8 || strlen($idempotencyKey) > 64) {
            throw ValidationException::withMessages([
                'idempotency_key' => 'This credit could not be confirmed. Refresh the page and try again.',
            ]);
        }
    }

    private function sanitizeUserNote(?string $userNote): string
    {
        $note = trim(strip_tags((string) $userNote));
        $note = preg_replace('/\s+/u', ' ', $note) ?? $note;

        return mb_substr($note, 0, 255);
    }

    private function notifyUser(Wallet $wallet, float $amount, string $userDescription): void
    {
        try {
            $user = $wallet->user ?: User::query()->find($wallet->user_id);
            if (! $user) {
                return;
            }

            $this->notifications->notifyManualWalletCredit($user, $wallet, $amount, $userDescription);
        } catch (\Throwable $e) {
            Log::warning('Failed to send in-app notice for admin manual wallet credit', [
                'wallet_id' => $wallet->id,
                'error' => $e->getMessage(),
            ]);
        }
    }
}
