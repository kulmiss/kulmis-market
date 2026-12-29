<?php

namespace App\Referral;

use App\Badges\BadgeEngine;
use App\Fraud\FraudGuard;
use App\Ledger\Wallet;
use App\Member\MemberTables;
use App\Membership\Members;
use App\Models\Commission;
use App\Models\User;
use App\Support\Features;
use Illuminate\Support\Collection;

/**
 * What a member may see about their team:
 *  - Level 1: first name + last initial, joined date, active / not active
 *  - Levels 2 and 3: counts only
 *  - Earnings: totals per level
 * Never phone, email, address, purchases or anyone else's wallet.
 */
class TeamView
{
    /**
     * @param  array{pending:int, available:int, payout:int}|null  $wallet  the member's balances, if the caller has them
     * @return array<string, mixed>
     */
    public function for(User $member, ?array $wallet = null): array
    {
        app(ReferralCodes::class)->assign($member);
        $l1 = User::query()->with('membership')->where('referrer_id', $member->id)->orderByDesc('created_at')->get();
        $l2Ids = User::query()->whereIn('referrer_id', $l1->pluck('id'))->pluck('id');
        $l3Count = User::query()->whereIn('referrer_id', $l2Ids)->count();

        $earnings = Commission::query()->where('recipient_id', $member->id)->whereIn('status', [Commission::PENDING, Commission::AVAILABLE, Commission::REVERSED])
            ->selectRaw('level, SUM(amount - reversed_amount) as total')->groupBy('level')->pluck('total', 'level');

        return [
            'code' => $member->referral_code,
            'link' => url('/r/'.$member->referral_code),
            'can_change_code' => $member->referral_code_changed_at === null,
            'earning' => Members::isActive($member),
            // Earnings wait while our team checks something (shown to the member, without details).
            'under_review' => app(FraudGuard::class)->isOnHold($member),
            'team' => [
                'level1' => $l1->map(fn (User $u) => [
                    'name' => $u->publicName(),
                    'joined' => $u->created_at?->toDateString(),
                    'active' => Members::isActive($u),
                ])->values(),
                'level1_count' => $l1->count(),
                'level1_active' => $l1->filter(fn (User $u) => Members::isActive($u))->count(),
                'level2_count' => $l2Ids->count(),
                'level3_count' => $l3Count,
            ],
            'earnings_by_level' => collect([1, 2, 3])->mapWithKeys(fn ($l) => [$l => (int) ($earnings[$l] ?? 0)]),
            'wallet' => $wallet ?? Wallet::for($member)->summary(), // the caller may have it already
            'badge' => app(BadgeEngine::class)->summary($member),
            'share' => Features::enabled('referral.share_buttons') ? app(Engagement::class)->shareLinks(url('/r/'.$member->referral_code), (string) $member->referral_code) : null,
            'qr_url' => Features::enabled('referral.qr_codes') ? route('api.referral.qr') : null,
            'renews_at' => $member->membership()->first()?->current_period_end?->toIso8601String(),
        ];
    }

    /** @return Collection<int, array{type: string, from: string, payment: string, level: int, amount: int, reversed: int, status: string, available_at: string|null, created_at: string|null}> earnings history (first names of your own invites only) */
    public function history(User $member, int $limit = 50): Collection
    {
        return Commission::query()->where('recipient_id', $member->id)->where('status', '!=', Commission::SKIPPED)
            ->latest('id')->limit($limit)->get()
            ->map(fn (Commission $c) => ['type' => $c->type, 'from' => MemberTables::fromWhom($c),
                'payment' => MemberTables::earningPayment($c), 'level' => $c->level, 'amount' => $c->amount,
                'reversed' => $c->reversed_amount, 'status' => $c->status, 'available_at' => $c->available_at?->toIso8601String(),
                'created_at' => $c->created_at?->toIso8601String()]);
    }
}
