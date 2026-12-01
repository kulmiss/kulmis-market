<?php

namespace App\Http\Controllers\Admin;

use App\Demo\Demo;
use App\Http\Controllers\Controller;
use App\Ledger\Account;
use App\Ledger\JournalEntry;
use App\Ledger\Ledger;
use App\Ledger\Wallet;
use App\Models\User;
use App\Support\TableQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class LedgerController extends Controller
{
    public function __construct(private readonly Ledger $ledger) {}

    public function entries(Request $request): JsonResponse
    {
        $request->validate(['type' => ['nullable', 'string', 'max:60'], 'user_id' => ['nullable', 'integer'], 'per_page' => ['nullable', 'integer', 'max:200']]);

        $page = JournalEntry::query()
            ->with(['postings.account:id,code,type,name,user_id'])
            ->when(! Demo::visible(), fn ($q) => $q->where('is_demo', false))
            ->when($request->input('type'), fn ($q, $v) => $q->where('type', 'like', $v.'%'))
            ->when($request->input('user_id'), fn ($q, $v) => $q->whereHas('postings.account', fn ($a) => $a->where('user_id', $v)))
            ->when($request->input('q'), fn ($q, $v) => $q->where(fn ($w) => $w->where('description', 'like', "%$v%")->orWhere('uuid', $v)))
            ->tap(fn ($q) => TableQuery::sort($q, $request, ['type' => 'type', 'when' => 'created_at']))
            ->paginate((int) $request->input('per_page', 50));

        return response()->json($page);
    }

    public function accounts(): JsonResponse
    {
        // Real money only; demo postings are shown apart (never mixed into real totals).
        // One grouped query for every shop account (was two queries per account).
        $accounts = Account::query()->whereNull('user_id')->orderBy('code')->get();
        $sums = [];
        foreach (DB::table('ledger_postings')->whereIn('ledger_account_id', $accounts->modelKeys())
            ->groupBy('ledger_account_id', 'is_demo')->selectRaw('ledger_account_id, is_demo, SUM(amount) AS total')->get() as $r) {
            $sums[(int) $r->ledger_account_id][(int) (bool) $r->is_demo] = (int) $r->total;
        }
        $showDemo = Demo::visible();
        $rows = $accounts->map(fn (Account $a) => ['code' => $a->code, 'type' => $a->type, 'name' => $a->name, 'balance' => $sums[$a->id][0] ?? 0]
            + ($showDemo ? ['demo_balance' => $sums[$a->id][1] ?? 0] : []));

        return response()->json(['data' => $rows]);
    }

    public function wallet(User $user): JsonResponse
    {
        return response()->json(['data' => Wallet::for($user)->summary()]);
    }

    /**
     * Manual correction of a member wallet. Always needs a reason and is
     * logged. Positive = credit the member, negative = debit.
     */
    public function adjust(Request $request): JsonResponse
    {
        $data = $request->validate([
            'user_id' => ['required', 'integer', 'exists:users,id'],
            'bucket' => ['required', Rule::in([Wallet::AVAILABLE, Wallet::PENDING])],
            'amount' => ['required', 'integer', 'not_in:0', 'between:-100000000,100000000'],
            'reason' => ['required', 'string', 'min:5', 'max:500'],
        ]);
        $user = User::query()->findOrFail($data['user_id']);
        $wallet = $this->ledger->userAccount($user, $data['bucket']);
        $amount = (int) $data['amount'];

        // Crediting a liability = negative posting on the wallet.
        $entry = $this->ledger->post('manual.adjustment', [
            [$wallet, -$amount],
            [Account::ADJUSTMENTS, $amount],
        ], reason: $data['reason'], actorId: $request->user()?->id, reference: $user, description: 'Wallet fixed by hand');

        return response()->json(['data' => ['entry' => $entry->uuid, 'wallet' => Wallet::for($user)->summary()]], 201);
    }
}
