<?php

namespace App\Http\Controllers\Web;

use App\Badges\BadgeEngine;
use App\Cart\CartManager;
use App\Http\Controllers\Api\WalletController;
use App\Http\Controllers\Controller;
use App\Ledger\Wallet;
use App\Member\MemberDashboard;
use App\Member\MemberTables;
use App\Membership\MembershipService;
use App\Models\Address;
use App\Models\DownloadGrant;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Product;
use App\Models\User;
use App\Orders\Checkout;
use App\Orders\CheckoutExtras;
use App\Orders\OrderService;
use App\Payments\PaymentService;
use App\Pricing\PricingException;
use App\Referral\ReferralCodes;
use App\Referral\TeamView;
use App\Shop\DigitalDelivery;
use App\Shop\GiftCards;
use App\Signals\SignalAccess;
use App\Signals\SignalStats;
use App\Support\Features;
use App\Support\Phone;
use App\Support\Settings;
use App\Wallet\CashOuts;
use App\Wallet\PayoutAccounts;
use App\Wallet\WalletPayments;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** The member area: dashboard, referral, wallet, cash-out, orders. */
class AccountController extends Controller
{
    public function dashboard(Request $request, MemberDashboard $dashboard): View
    {
        /** @var User $user */
        $user = $request->user();
        $member = $user->isActiveMember();
        $chart = $request->query('chart') === 'monthly' ? 'monthly' : 'daily';

        $dash = $dashboard->for($user, $chart);

        return view('member.home', [
            'user' => $user,
            'isMember' => $member,
            'dash' => $dash,
            'wallet' => $dash['wallet'],
            'signalsLink' => $this->signalsLink($user, $member),
            'earlyAccess' => $member && Features::memberBenefit('shop.early_access')
                ? Product::query()->visibleTo(true)->where('release_at', '>', now())->with(['images', 'variants'])->limit(6)->get() : collect(),
        ]);
    }

    public function team(Request $request, TeamView $team): View|StreamedResponse
    {
        abort_if(Features::disabled('referral'), 404);
        $ref = $team->for($request->user());
        $table = MemberTables::team($request, $ref);

        return $table->wantsCsv($request) ? $table->csv() : view('member.team', ['ref' => $ref, 'table' => $table]);
    }

    public function earnings(Request $request, MemberDashboard $dashboard): View|StreamedResponse
    {
        abort_if(Features::disabled('referral'), 404);
        $user = $request->user();
        $table = MemberTables::earnings($request, $user);

        return $table->wantsCsv($request) ? $table->csv()
            : view('member.earnings', ['dash' => ['money' => $dashboard->money($user)], 'monthly' => $dashboard->monthly($user), 'table' => $table]);
    }

    public function wallet(Request $request): View|StreamedResponse
    {
        abort_if(Features::disabled('wallet'), 404);
        /** @var User $user */
        $user = $request->user();
        $cashouts = MemberTables::cashouts($request, $user);
        $money = MemberTables::money($request, $user);
        foreach ([$cashouts, $money] as $table) {
            if ($table->wantsCsv($request)) {
                return $table->csv();
            }
        }

        return view('member.wallet', [
            'user' => $user,
            'wallet' => Wallet::for($user)->summary(),
            'cashoutTable' => $cashouts,
            'moneyTable' => $money,
            'payoutAccount' => app(PayoutAccounts::class)->current($user),
        ]);
    }

    public function orders(Request $request): View|StreamedResponse
    {
        $table = MemberTables::orders($request, $request->user());
        $downloads = Features::enabled('shop.digital') ? DownloadGrant::query()->with(['file', 'order'])
            ->whereHas('order', fn ($q) => $q->where('user_id', $request->user()->id))->latest('id')->limit(50)->get()
            ->filter(fn (DownloadGrant $g) => DigitalDelivery::usable($g))->values() : collect();

        return $table->wantsCsv($request) ? $table->csv() : view('member.orders', ['table' => $table, 'downloads' => $downloads]);
    }

    /** A fresh private link to one of my downloads. */
    public function download(Request $request, DownloadGrant $grant): RedirectResponse
    {
        abort_if(Features::disabled('shop.digital') || $grant->order->user_id !== $request->user()->id || ! DigitalDelivery::usable($grant), 404);

        return redirect(DigitalDelivery::newLink($grant));
    }

    public function signals(Request $request): View|StreamedResponse
    {
        abort_if(Features::disabled('signals'), 404);
        $user = $request->user();
        $table = MemberTables::signals($request);
        if ($table->wantsCsv($request)) {
            return $table->csv();
        }

        $stats = app(SignalStats::class);
        $pair = $stats->validPair($request->query('pair'));

        return view('member.signals', [
            'isMember' => $user->isActiveMember(),
            'signalsLink' => $this->signalsLink($user, $user->isActiveMember()),
            'table' => $table,
            'pairs' => $stats->pairs(), 'pair' => $pair, 'totals' => $stats->totals($pair), 'months' => $stats->monthly($pair),
            'user' => $user,
        ]);
    }

    private function signalsLink(User $user, bool $member): ?string
    {
        return $member && Features::enabled('signals') ? app(SignalAccess::class)->grantMember($user)->deepLink() : null;
    }

    public function badges(Request $request, BadgeEngine $engine): View
    {
        $engine->evaluate($request->user()); // catch up right away (thresholds may have been lowered)

        return view('store.account.badges', ['badges' => $engine->progress($request->user()), 'summary' => $engine->summary($request->user())]);
    }

    /** The welcome tour was closed (skipped or finished): don't show it again. */
    public function tourSeen(Request $request): RedirectResponse|JsonResponse
    {
        $request->user()->forceFill(['welcome_tour_seen_at' => now()])->save();

        return $request->expectsJson() ? response()->json(['ok' => true]) : redirect('/account');
    }

    public function badgesSeen(Request $request, BadgeEngine $engine): RedirectResponse
    {
        $engine->markSeen($request->user());

        return back(fallback: url('/account/badges'));
    }

    /** Pay a month fully from the wallet. */
    public function payMembership(Request $request, MembershipService $memberships, WalletPayments $wallet): RedirectResponse
    {
        $request->validate(['method' => ['required', Rule::in(['wallet'])]]);
        try {
            $purchase = $memberships->newPurchase($request->user());
            $wallet->apply($purchase, $request->user(), fullOnly: true);
            if (! $purchase->fresh()->isSettled()) {
                throw new InvalidArgumentException('Not enough in your wallet. Tick "use my wallet" and transfer the rest.');
            }
        } catch (InvalidArgumentException|\RuntimeException $e) {
            return back()->withErrors(['membership' => $e->getMessage()]);
        }

        return redirect('/account')->with('status', 'Membership paid from your wallet. Welcome!');
    }

    /** Bank / Telebirr transfer with a receipt, optionally after using the wallet for part of it. */
    public function membershipProof(Request $request, MembershipService $memberships, PaymentService $payments, WalletPayments $wallet): RedirectResponse
    {
        $data = $request->validate([
            'method' => ['required', Rule::in([Payment::BANK, Payment::TELEBIRR])],
            'proof' => ['required', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:5120'],
            'reference' => ['nullable', 'string', 'max:120'],
            'use_wallet' => ['nullable', 'boolean'],
        ]);
        try {
            $purchase = $memberships->newPurchase($request->user());
            if ($request->boolean('use_wallet')) {
                $wallet->apply($purchase, $request->user());
                if ($purchase->fresh()->isSettled()) {
                    return redirect('/account')->with('status', 'Membership paid from your wallet. Welcome!');
                }
            }
            $payments->submitProof($purchase->fresh(), $data['method'], $request->file('proof'), $data['reference'] ?? null, $request->user()->phone);
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['membership' => $e->getMessage()]);
        }

        return redirect('/account')->with('status', 'Thank you! We will confirm your payment shortly.');
    }

    public function cashOut(Request $request, CashOuts $cashOuts): RedirectResponse
    {
        $data = $request->validate(['amount_birr' => ['required', 'numeric', 'min:1', 'max:1000000'], 'request_id' => ['nullable', 'string', 'max:64']]);
        // request_id is a random value in the form: a double click submits it twice, we pay once.
        $cashOuts->request($request->user(), (int) round((float) $data['amount_birr'] * 100), $data['request_id'] ?? null);

        return redirect('/account#wallet')->with('status', 'Cash-out requested. We pay within '.Settings::int('wallet.payout_days').' days.');
    }

    public function payoutAccount(Request $request, PayoutAccounts $accounts): RedirectResponse
    {
        $data = $request->validate(WalletController::accountRules()
            + ['current_password' => ['required', 'string'], 'code' => ['nullable', 'string', 'max:32']]);
        $account = $accounts->save($request->user(), $data, $data['current_password'], $data['code'] ?? null);

        return redirect('/account#wallet')->with('status', 'Cash-out account saved. For your safety you can cash out to it from '
            .$account->usable_after->timezone(config('app.timezone'))->format('d M H:i').'.');
    }

    public function referralCode(Request $request, ReferralCodes $codes): RedirectResponse
    {
        $codes->change($request->user(), (string) $request->validate(['code' => ['required', 'string', 'max:16']])['code']);

        return redirect('/account#referral')->with('status', 'Your new code is saved.');
    }

    /** Checkout for signed-in customers (member prices, wallet). */
    public function checkout(Request $request, CartManager $carts, Checkout $checkout, WalletPayments $wallet): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $request->merge(['phone' => Phone::normalize($request->input('phone')) ?? $request->input('phone')]);
        $data = $request->validate([
            'first_name' => ['required', 'string', 'max:80'], 'last_name' => ['nullable', 'string', 'max:80'],
            'phone' => ['required', fn ($a, $v, $fail) => Phone::isValid($v) ?: $fail('Enter a valid Ethiopian mobile number.')],
            'email' => ['nullable', 'email', 'max:255'], 'city' => ['required', 'string', 'max:80'],
            'address' => ['required', 'string', 'max:500'], 'shipping_zone_id' => ['nullable', 'integer'],
            'notes' => ['nullable', 'string', 'max:1000'], 'use_wallet' => ['nullable', 'boolean'],
            'checkout_key' => ['required', 'string', 'min:16', 'max:64'],
        ]);
        $cart = $carts->find($request);
        if (! $cart) {
            return redirect('/cart');
        }
        try {
            $extra = app(CheckoutExtras::class)->collect($request, $cart, $user, $data);
            $giftCardId = $cart->gift_card_id;
            $order = $checkout->place($cart, $data, $user, $data['checkout_key'], $extra);
        } catch (PricingException $e) {
            throw ValidationException::withMessages(['cart' => $e->getMessage()]);
        }
        if ($order->wasRecentlyCreated && $giftCardId) {
            app(GiftCards::class)->apply($order, $giftCardId);
            $order->refresh();
        }
        if ($order->wasRecentlyCreated && $request->boolean('save_address') && Features::enabled('shop.saved_addresses')) {
            $this->rememberAddress($user, $data);
        }
        if ($order->wasRecentlyCreated && $request->boolean('use_wallet')) {
            $wallet->apply($order, $user);
            $order->refresh();
        }
        if ($order->wasRecentlyCreated && $order->amountDue() === 0 && $order->status === Order::PENDING_PAYMENT) {
            app(OrderService::class)->markPaid($order, 'Nothing left to pay');
            $order->refresh();
        }

        return $order->status === Order::PENDING_PAYMENT
            ? redirect('/pay/'.$order->number)
            : redirect()->route('account.orders')->with('status', 'Order '.$order->number.' is placed and paid ('.number_format($order->total / 100, $order->total % 100 === 0 ? 0 : 2).' ETB). Thank you!');
    }

    /** @param array<string, mixed> $data */
    private function rememberAddress(User $user, array $data): void
    {
        $same = Address::query()->where('user_id', $user->id)->where('city', $data['city'])->where('address', $data['address'])->exists();
        $count = Address::query()->where('user_id', $user->id)->count();
        if ($same || $count >= Address::MAX_PER_USER) {
            return;
        }
        $a = new Address(['label' => $count ? 'Address '.($count + 1) : 'Home', 'first_name' => $data['first_name'],
            'last_name' => (string) ($data['last_name'] ?? ''), 'phone' => $data['phone'], 'city' => $data['city'], 'address' => $data['address']]);
        $a->user_id = $user->id;
        $a->is_default = $count === 0;
        $a->save();
    }

    public function newCheckoutKey(): string
    {
        return (string) Str::uuid();
    }
}
