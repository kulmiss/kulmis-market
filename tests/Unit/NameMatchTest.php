<?php

namespace Tests\Unit;

use App\Models\User;
use App\Wallet\CashOuts;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** The cash-out account name must be the member's own name, in Latin or Ethiopic (Ge'ez) letters. */
class NameMatchTest extends TestCase
{
    /** @return array<string, array{string, string, string, bool}> */
    public static function names(): array
    {
        return [
            'latin' => ['Abebe', 'Kebede', 'ABEBE KEBEDE', true],
            'latin with a middle name' => ['Abebe', 'Kebede', 'Abebe Tesfaye Kebede', true],
            'accents' => ['Abébé', 'Kebede', 'Abebe Kebede', true],
            'amharic' => ['አበበ', 'ከበደ', 'አበበ ከበደ', true],
            'amharic, other order' => ['አበበ', 'ከበደ', 'ከበደ አበበ', true],
            'amharic, someone else' => ['አበበ', 'ከበደ', 'ሰላም ታደሰ', false],
            'amharic first name only' => ['አበበ', '', 'አበበ ከበደ', true],
            'latin, someone else' => ['Abebe', 'Kebede', 'Someone Else', false],
            'empty account name' => ['አበበ', 'ከበደ', '', false],
        ];
    }

    #[DataProvider('names')]
    public function test_account_name_must_be_the_members_own(string $first, string $last, string $account, bool $ok): void
    {
        $this->assertSame($ok, CashOuts::nameMatches(new User(['first_name' => $first, 'last_name' => $last]), $account));
    }
}
