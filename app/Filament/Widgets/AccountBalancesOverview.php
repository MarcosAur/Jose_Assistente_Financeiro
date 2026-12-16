<?php

namespace App\Filament\Widgets;

use App\Models\Account;
use App\Models\CreditCard;
use App\Models\Investment;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class AccountBalancesOverview extends StatsOverviewWidget
{
    protected function getStats(): array
    {
        $accounts = Account::query()
            ->where('user_id', auth()->id())
            ->where('is_active', true)
            ->orderBy('name')
            ->get();

        $totalBalance = $accounts->sum('balance');

        $creditCards = CreditCard::query()
            ->where('user_id', auth()->id())
            ->where('is_active', true)
            ->get();

        $totalDebt = (float) $creditCards->sum('balance');
        $totalAfterNextClosing = round($creditCards->sum(fn (CreditCard $card): float => $card->futureAfterNextClosingTotal()), 2);

        $investments = Investment::query()
            ->where('user_id', auth()->id())
            ->where('status', 'ACTIVE')
            ->get();

        $totalInvested = (float) $investments->sum('balance');

        $stats = [
            Stat::make('Saldo Total', $this->formatBrl((float) $totalBalance))
                ->description($accounts->count() . ' ' . ($accounts->count() === 1 ? 'conta ativa' : 'contas ativas'))
                ->color($totalBalance >= 0 ? 'success' : 'danger'),
            Stat::make('Total Investido', $this->formatBrl($totalInvested))
                ->description($investments->count() . ' ' . ($investments->count() === 1 ? 'ativo' : 'ativos'))
                ->color('info'),
            Stat::make('Dívidas nos Cartões', $this->formatBrl($totalDebt))
                ->description($creditCards->count() . ' ' . ($creditCards->count() === 1 ? 'cartão ativo' : 'cartões ativos'))
                ->color($totalDebt > 0 ? 'danger' : 'success'),
            Stat::make('Após Próximo Fechamento', $this->formatBrl($totalAfterNextClosing))
                ->description('Vence após o próximo fechamento')
                ->color($totalAfterNextClosing > 0 ? 'warning' : 'success'),
        ];

        foreach ($accounts as $account) {
            $description = collect([
                $account->institution,
                $account->type_label,
            ])->filter()->implode(' • ');

            $stats[] = Stat::make($account->name, $this->formatBrl((float) $account->balance))
                ->description($description ?: null)
                ->color((float) $account->balance >= 0 ? 'primary' : 'danger');
        }

        return $stats;
    }

    private function formatBrl(float $amount): string
    {
        return 'R$ ' . number_format($amount, 2, ',', '.');
    }
}
