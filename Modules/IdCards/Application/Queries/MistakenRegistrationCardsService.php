<?php

declare(strict_types=1);

namespace Modules\IdCards\Application\Queries;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\IdCards\Contracts\Data\CardStatus;
use Modules\IdCards\Contracts\MistakenRegistrationCards;

final class MistakenRegistrationCardsService implements MistakenRegistrationCards
{
    /** Rows that show a card was printed, handed over or used ("table:column" naming the card). */
    private const CARD_TRACES = [
        'card_print_batch_items:id_card_id', 'id_card_print_snapshots:id_card_id', 'card_issuances:id_card_id', 'card_verifications:id_card_id',
        'nfc_credentials:id_card_id', 'card_replacements:new_card_id', 'card_replacements:old_card_id',
    ];

    public function hasHistory(string $employeeId): bool
    {
        // Until a card leaves "waiting for print", the request and its unprinted card are part of the mistaken registration.
        if (DB::table('id_cards')->where('employee_id', $employeeId)->where('status', '!=', CardStatus::PendingPrint->value)->exists()) {
            return true;
        }
        $cardIds = DB::table('id_cards')->where('employee_id', $employeeId)->pluck('id');
        if ($cardIds->isEmpty()) {
            return false;
        }
        foreach (self::CARD_TRACES as $reference) {
            [$table, $column] = explode(':', $reference);
            if (Schema::hasTable($table) && DB::table($table)->whereIn($column, $cardIds)->exists()) {
                return true;
            }
        }

        return false;
    }

    public function untie(string $employeeId): void
    {
        DB::table('id_cards')->where('employee_id', $employeeId)->update(['card_request_id' => null, 'previous_card_id' => null]);
    }

    public function remove(string $employeeId): array
    {
        $this->untie($employeeId);

        return [
            'card_requests' => DB::table('card_requests')->where('employee_id', $employeeId)->delete(),
            'cards' => DB::table('id_cards')->where('employee_id', $employeeId)->delete(),
        ];
    }
}
