<?php

namespace App\Filament\Resources\AiAnalyses\Schemas;

use App\Models\AiAnalysis;
use App\Models\AiSetting;
use App\Models\Category;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class AiAnalysisForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Parâmetros para o Próximo Mês')
                    ->description('Informe como você quer planejar o próximo mês para que a IA analise seus gastos com base nos seus objetivos.')
                    ->columns(2)
                    ->schema([
                        Select::make('target_month')
                            ->label('Mês Alvo')
                            ->options(fn (): array => AiAnalysis::targetMonthOptions())
                            ->default(fn (): string => now()->addMonthNoOverflow()->format('Y-m'))
                            ->required(),
                        Select::make('history_months')
                            ->label('Histórico a Analisar')
                            ->options([
                                3 => 'Últimos 3 meses',
                                6 => 'Últimos 6 meses',
                                12 => 'Últimos 12 meses',
                            ])
                            ->default(3)
                            ->required(),
                        Select::make('focus_mode')
                            ->label('Foco para o Próximo Mês')
                            ->options(AiAnalysis::focusModeLabels())
                            ->default(AiAnalysis::FOCUS_BALANCED)
                            ->required(),
                        TextInput::make('savings_goal')
                            ->label('Meta de Economia / Aporte (opcional)')
                            ->numeric()
                            ->prefix('R$')
                            ->minValue(0),
                        Textarea::make('custom_instructions')
                            ->label('O que você quer para o próximo mês? (parâmetros livres)')
                            ->rows(4)
                            ->placeholder('Ex: Esse mês quero gastar mais com lazer porque tenho um evento especial, mas quero cortar delivery e compras no cartão...')
                            ->columnSpanFull(),
                    ]),
                Section::make('Preferências por Categoria (Opcional)')
                    ->description('Defina categorias que deseja aumentar, manter, reduzir ou preservar.')
                    ->schema([
                        Repeater::make('category_preferences')
                            ->label('Ajustes desejados por categoria')
                            ->default([])
                            ->addActionLabel('Adicionar categoria')
                            ->columns(3)
                            ->columnSpanFull()
                            ->schema([
                                Select::make('category')
                                    ->label('Categoria')
                                    ->searchable()
                                    ->required()
                                    ->options(fn (): array => Category::query()
                                        ->orderBy('title')
                                        ->pluck('title', 'title')
                                        ->all()),
                                Select::make('direction')
                                    ->label('Objetivo')
                                    ->options(AiAnalysis::directionLabels())
                                    ->default(AiAnalysis::DIRECTION_INCREASE)
                                    ->required(),
                                TextInput::make('note')
                                    ->label('Detalhe / teto (opcional)')
                                    ->placeholder('Ex: até R$ 400')
                                    ->maxLength(120),
                            ]),
                    ]),
                Section::make('Modelo OpenRouter')
                    ->collapsed()
                    ->schema([
                        TextInput::make('model')
                            ->label('Modelo OpenRouter')
                            ->default(fn (): string => AiSetting::forUser(auth()->user())->effectiveModel())
                            ->datalist(array_keys(AiSetting::recommendedModels()))
                            ->helperText('Deixe o padrão configurado em Conexão OpenRouter ou informe outro ID de modelo.')
                            ->maxLength(255),
                    ]),
            ]);
    }
}
