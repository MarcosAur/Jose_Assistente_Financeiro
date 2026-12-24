<?php

namespace App\Filament\Resources\SavingsBoxes\Tables;

use App\Models\SavingsBox;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Support\Enums\Size;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\Summarizers\Sum;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Livewire\Component;

class SavingsBoxesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('priority')
            ->columns([
                TextColumn::make('priority')
                    ->label('Prioridade')
                    ->badge()
                    ->formatStateUsing(fn (int $state): string => "#{$state}")
                    ->color('info')
                    ->sortable(),
                TextColumn::make('name')
                    ->label('Caixa')
                    ->limit(25)
                    ->tooltip(fn (SavingsBox $record): string => $record->name)
                    ->searchable()
                    ->sortable()
                    ->description(fn (SavingsBox $record): ?string => filled($record->notes)
                        ? str($record->notes)->limit(50)->toString()
                        : null),
                TextColumn::make('balance')
                    ->label('Saldo Atual')
                    ->money('BRL', locale: 'pt_BR')
                    ->weight('bold')
                    ->color(fn (SavingsBox $record): string => (float) $record->balance > 0 ? 'success' : 'gray')
                    ->sortable()
                    ->summarize(
                        Sum::make()
                            ->label('Total nas Caixas')
                            ->money('BRL', locale: 'pt_BR')
                    ),
                TextColumn::make('target_amount')
                    ->label('Meta')
                    ->money('BRL', locale: 'pt_BR')
                    ->placeholder('—')
                    ->sortable(),
                TextColumn::make('progress')
                    ->label('Progresso')
                    ->badge()
                    ->state(function (SavingsBox $record): string {
                        $pct = $record->progressPercentage();

                        if ($pct === null) {
                            return '—';
                        }

                        return number_format($pct, 1, ',', '.').'%';
                    })
                    ->color(function (SavingsBox $record): string {
                        $pct = $record->progressPercentage();

                        if ($pct === null) {
                            return 'gray';
                        }

                        return match (true) {
                            $pct >= 100 => 'success',
                            $pct >= 50 => 'info',
                            default => 'warning',
                        };
                    }),
                ToggleColumn::make('is_active')
                    ->label('Ativa'),
            ])
            ->filters([
                TernaryFilter::make('is_active')
                    ->label('Status')
                    ->placeholder('Todas')
                    ->trueLabel('Ativas')
                    ->falseLabel('Inativas')
                    ->default(true),
            ])
            ->recordActions([
                Action::make('deposit')
                    ->label('Depositar')
                    ->icon(Heroicon::OutlinedPlusCircle)
                    ->color('success')
                    ->button()
                    ->size(Size::Small)
                    ->extraAttributes(['class' => 'whitespace-nowrap'])
                    ->form([
                        TextInput::make('amount')
                            ->label('Valor do depósito')
                            ->numeric()
                            ->prefix('R$')
                            ->minValue(0.01)
                            ->required(),
                        DatePicker::make('occurred_at')
                            ->label('Data')
                            ->default(fn (): string => now()->toDateString())
                            ->required(),
                        TextInput::make('description')
                            ->label('Descrição (opcional)')
                            ->maxLength(255),
                    ])
                    ->action(function (SavingsBox $record, array $data, Component $livewire): void {
                        $record->deposit(
                            (float) $data['amount'],
                            $data['description'] ?? null,
                            $data['occurred_at']
                        );

                        $livewire->dispatch('savings-box-updated');

                        Notification::make()
                            ->title('Depósito registrado')
                            ->body('R$ '.number_format((float) $data['amount'], 2, ',', '.')." adicionado em {$record->name}.")
                            ->success()
                            ->send();
                    }),
                Action::make('withdraw')
                    ->label('Sacar')
                    ->icon(Heroicon::OutlinedMinusCircle)
                    ->color('danger')
                    ->button()
                    ->size(Size::Small)
                    ->extraAttributes(['class' => 'whitespace-nowrap'])
                    ->disabled(fn (SavingsBox $record): bool => (float) $record->balance <= 0)
                    ->form([
                        TextInput::make('amount')
                            ->label('Valor do saque')
                            ->numeric()
                            ->prefix('R$')
                            ->minValue(0.01)
                            ->maxValue(fn (SavingsBox $record): float => (float) $record->balance)
                            ->required()
                            ->validationMessages([
                                'max' => 'Saldo insuficiente nesta caixa.',
                            ]),
                        DatePicker::make('occurred_at')
                            ->label('Data')
                            ->default(fn (): string => now()->toDateString())
                            ->required(),
                        TextInput::make('description')
                            ->label('Descrição (opcional)')
                            ->maxLength(255),
                    ])
                    ->action(function (SavingsBox $record, array $data, Component $livewire): void {
                        $record->withdraw(
                            (float) $data['amount'],
                            $data['description'] ?? null,
                            $data['occurred_at']
                        );

                        $livewire->dispatch('savings-box-updated');

                        Notification::make()
                            ->title('Saque registrado')
                            ->body('R$ '.number_format((float) $data['amount'], 2, ',', '.')." retirado de {$record->name}.")
                            ->success()
                            ->send();
                    }),
                ActionGroup::make([
                    Action::make('transfer')
                        ->label('Transferir')
                        ->icon(Heroicon::OutlinedArrowsRightLeft)
                        ->color('info')
                        ->disabled(fn (SavingsBox $record): bool => (float) $record->balance <= 0)
                        ->form([
                            Select::make('destination_id')
                                ->label('Caixa de destino')
                                ->options(fn (SavingsBox $record): array => SavingsBox::query()
                                    ->where('user_id', auth()->id())
                                    ->where('is_active', true)
                                    ->where('id', '!=', $record->id)
                                    ->orderBy('priority')
                                    ->pluck('name', 'id')
                                    ->all())
                                ->required(),
                            TextInput::make('amount')
                                ->label('Valor da transferência')
                                ->numeric()
                                ->prefix('R$')
                                ->minValue(0.01)
                                ->maxValue(fn (SavingsBox $record): float => (float) $record->balance)
                                ->required()
                                ->validationMessages([
                                    'max' => 'Saldo insuficiente nesta caixa.',
                                ]),
                            DatePicker::make('occurred_at')
                                ->label('Data')
                                ->default(fn (): string => now()->toDateString())
                                ->required(),
                            TextInput::make('description')
                                ->label('Descrição (opcional)')
                                ->maxLength(255),
                        ])
                        ->action(function (SavingsBox $record, array $data, Component $livewire): void {
                            $destination = SavingsBox::query()
                                ->where('user_id', auth()->id())
                                ->findOrFail((int) $data['destination_id']);

                            $record->transferTo(
                                $destination,
                                (float) $data['amount'],
                                $data['description'] ?? null,
                                $data['occurred_at']
                            );

                            $livewire->dispatch('savings-box-updated');

                            Notification::make()
                                ->title('Transferência realizada')
                                ->body('R$ '.number_format((float) $data['amount'], 2, ',', '.')." transferido de {$record->name} para {$destination->name}.")
                                ->success()
                                ->send();
                        }),
                    EditAction::make(),
                    DeleteAction::make(),
                ])
                    ->icon(Heroicon::OutlinedEllipsisVertical)
                    ->tooltip('Mais ações'),
            ]);
    }
}
