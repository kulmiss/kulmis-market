<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Speed: two covering indexes on ledger lines, so the database reads the
 * index only (EXPLAIN "Using index"), measured on 174,000 lines (MySQL 8):
 * - (journal_entry_id, amount): "do the books add up?" (Money health,
 *   km:doctor) 137 ms → 35 ms.
 * - (ledger_account_id, is_demo, amount): wallet balances (every member page)
 *   76 ms → 41 ms, shop account balances 126 ms → 66 ms.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ledger_postings', function (Blueprint $t) {
            $t->index(['journal_entry_id', 'amount']);
            $t->index(['ledger_account_id', 'is_demo', 'amount']);
        });
    }

    public function down(): void
    {
        Schema::table('ledger_postings', function (Blueprint $t) {
            // MySQL let the journal_entry_id foreign key use the index below: give it its own again first.
            $t->index('journal_entry_id');
            $t->dropIndex(['journal_entry_id', 'amount']);
            $t->dropIndex(['ledger_account_id', 'is_demo', 'amount']);
        });
    }
};
