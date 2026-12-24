<?php

namespace App\Actions;

use App\Models\CategoryBudget;
use App\Models\User;
use Filament\Notifications\Notification;

class CheckCategoryBudgetAlerts
{
    /**
     * @return array<int, array{
     *     id: int,
     *     category: string,
     *     category_label: string,
     *     monthly_limit: float,
     *     spent: float,
     *     remaining: float,
     *     available: float,
     *     usage_percentage: float,
     *     status: string,
     *     notify_on_threshold: bool,
     *     alert_threshold: ?int
     * }>
     */
    public function triggeredAlerts(User $user, string $billScope = 'open', ?int $creditCardId = null): array
    {
        return CategoryBudget::summaryForScope($user->id, $billScope, $creditCardId)['alerts'];
    }

    public function sendNotifications(User $user, string $billScope = 'open', ?int $creditCardId = null): int
    {
        $alerts = $this->triggeredAlerts($user, $billScope, $creditCardId);

        foreach ($alerts as $alert) {
            $spentFormatted = $this->formatBrl($alert['spent']);
            $limitFormatted = $this->formatBrl($alert['monthly_limit']);
            $pctFormatted = number_format($alert['usage_percentage'], 1, ',', '.');

            if ($alert['status'] === 'exceeded') {
                $exceededFormatted = $this->formatBrl(abs($alert['remaining']));

                Notification::make()
                    ->danger()
                    ->title("Cota estourada: {$alert['category_label']}")
                    ->body("Gasto no cartão: {$spentFormatted} de {$limitFormatted} ({$pctFormatted}%). Excedeu {$exceededFormatted}.")
                    ->send();

                continue;
            }

            $availableFormatted = $this->formatBrl($alert['available']);

            Notification::make()
                ->warning()
                ->title("Alerta de cota: {$alert['category_label']}")
                ->body("Você já atingiu {$pctFormatted}% da cota no cartão ({$spentFormatted} de {$limitFormatted}). Ainda restam {$availableFormatted}.")
                ->send();
        }

        return count($alerts);
    }

    private function formatBrl(float $amount): string
    {
        return 'R$ '.number_format($amount, 2, ',', '.');
    }
}
