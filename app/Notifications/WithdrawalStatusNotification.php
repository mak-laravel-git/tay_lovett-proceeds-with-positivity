<?php

namespace App\Notifications;

use App\Models\WithdrawalRequest;
use App\Support\MailBrand;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * One email per step of a withdrawal: requested (pending), approved, paid, rejected.
 */
class WithdrawalStatusNotification extends TransactionalNotification
{
    /**
     * @param  bool  $refunded  For a rejection: whether money was set aside and has been given back.
     */
    public function __construct(
        public WithdrawalRequest $withdrawal,
        public bool $refunded = true,
    ) {}

    public function toMail(object $notifiable): MailMessage
    {
        $site = (string) config('app.name');
        $amount = MailBrand::money($this->withdrawal->amount_cents);

        $subject = match ($this->withdrawal->status) {
            'approved' => "Your {$amount} withdrawal was approved",
            'paid' => "Your {$amount} withdrawal was paid",
            'rejected' => "Your {$amount} withdrawal request was declined",
            default => "We received your {$amount} withdrawal request",
        };

        return (new MailMessage)
            ->subject($subject)
            ->view('emails.withdrawal', [
                'site' => $site,
                'status' => $this->withdrawal->status,
                'amount' => $amount,
                'destination' => $this->withdrawal->destination_label,
                'requestedAt' => $this->withdrawal->created_at?->format('M j, Y'),
                'paidAt' => $this->withdrawal->paid_at?->format('M j, Y'),
                'reference' => $this->withdrawal->external_reference,
                'reason' => $this->withdrawal->rejection_reason,
                'refunded' => $this->refunded,
                'walletUrl' => route('wallet'),
                'withdrawalsUrl' => route('withdrawals'),
                'number' => $this->withdrawal->id,
            ]);
    }
}
