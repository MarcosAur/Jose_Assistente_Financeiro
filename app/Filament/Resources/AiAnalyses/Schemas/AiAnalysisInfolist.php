<?php

namespace App\Filament\Resources\AiAnalyses\Schemas;

use App\Models\AiAnalysis;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class AiAnalysisInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Sugestão do Consultor IA')
                    ->schema([
                        TextEntry::make('response_text')
                            ->hiddenLabel()
                            ->markdown()
                            ->prose()
                            ->placeholder('Nenhuma resposta gerada.')
                            ->columnSpanFull(),
                    ]),
                Section::make('Parâmetros Configurados')
                    ->columns(3)
                    ->collapsible()
                    ->schema([
                        TextEntry::make('target_month_label')
                            ->label('Mês Alvo'),
                        TextEntry::make('history_months')
                            ->label('Período Analisado')
                            ->formatStateUsing(fn (int $state): string => "Últimos {$state} ".($state === 1 ? 'mês' : 'meses')),
                        TextEntry::make('focus_mode_label')
                            ->label('Foco')
                            ->badge()
                            ->color('info'),
                        TextEntry::make('savings_goal')
                            ->label('Meta de Economia')
                            ->money('BRL', locale: 'pt_BR')
                            ->placeholder('-'),
                        TextEntry::make('model')
                            ->label('Modelo OpenRouter')
                            ->badge()
                            ->color('gray'),
                        TextEntry::make('created_at')
                            ->label('Gerada em')
                            ->dateTime('d/m/Y H:i'),
                        TextEntry::make('custom_instructions')
                            ->label('Instruções informadas')
                            ->placeholder('Nenhuma instrução livre informada.')
                            ->columnSpanFull(),
                        TextEntry::make('category_preferences_formatted')
                            ->label('Preferências por categoria')
                            ->state(function (AiAnalysis $record): ?string {
                                $prefs = $record->category_preferences ?? [];

                                if (! is_array($prefs) || $prefs === []) {
                                    return null;
                                }

                                $directionLabels = AiAnalysis::directionLabels();
                                $lines = [];

                                foreach ($prefs as $pref) {
                                    $cat = (string) ($pref['category'] ?? '');
                                    if ($cat === '') {
                                        continue;
                                    }
                                    $dir = $directionLabels[$pref['direction'] ?? ''] ?? ($pref['direction'] ?? '');
                                    $note = filled($pref['note'] ?? null) ? " ({$pref['note']})" : '';
                                    $lines[] = "- **{$cat}** — {$dir}{$note}";
                                }

                                return $lines !== [] ? implode("\n", $lines) : null;
                            })
                            ->markdown()
                            ->visible(fn (AiAnalysis $record): bool => filled($record->category_preferences))
                            ->columnSpanFull(),
                    ]),
                Section::make('Resumo do Histórico Enviado')
                    ->columns(4)
                    ->collapsible()
                    ->collapsed()
                    ->schema([
                        TextEntry::make('avg_income')
                            ->label('Média Mensal de Entradas')
                            ->state(fn (AiAnalysis $record): ?float => data_get($record->context_snapshot, 'averages.income'))
                            ->money('BRL', locale: 'pt_BR')
                            ->placeholder('-'),
                        TextEntry::make('avg_expense')
                            ->label('Média Mensal de Saídas')
                            ->state(fn (AiAnalysis $record): ?float => data_get($record->context_snapshot, 'averages.expense'))
                            ->money('BRL', locale: 'pt_BR')
                            ->placeholder('-'),
                        TextEntry::make('avg_bills')
                            ->label('Média de Faturas')
                            ->state(fn (AiAnalysis $record): ?float => data_get($record->context_snapshot, 'averages.credit_card_bills_total'))
                            ->money('BRL', locale: 'pt_BR')
                            ->placeholder('-'),
                        TextEntry::make('current_investments')
                            ->label('Patrimônio Investido')
                            ->state(fn (AiAnalysis $record): ?float => data_get($record->context_snapshot, 'current_position.investments_balance'))
                            ->money('BRL', locale: 'pt_BR')
                            ->placeholder('-'),
                    ]),
            ]);
    }
}
