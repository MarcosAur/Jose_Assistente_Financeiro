<?php

namespace App\Filament\Resources\SavingsBoxes\RelationManagers;

use App\Models\SavingsBox;
use App\Models\SavingsBoxMovement;
use Closure;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class MovementsRelationManager extends RelationManager
{
    protected static string $relationship = 'movements';

    protected static ?string $title = 'Histórico de Depósitos e Saques';

    protected static ?string $modelLabel = 'Movimentação';

    protected static ?string $pluralModelLabel = 'Movimentações';

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Select::make('type')
                    ->label('Tipo')
                    ->options(SavingsBoxMovement::typeLabels())
                    ->default(SavingsBoxMovement::TYPE_DEPOSIT)
                    ->live()
                    ->required(),
                TextInput::make('amount')
                    ->label('Valor')
                    ->numeric()
                    ->prefix('R$')
                    ->minValue(0.01)
                    ->required()
                    ->rule(fn (Get $get, ?SavingsBoxMovement $record): Closure => function (string $attribute, mixed $value, Closure $fail) use ($get, $record): void {
                        if ($get('type') !== SavingsBoxMovement::TYPE_WITHDRAWAL) {
                            return;
                        }

                        /** @var SavingsBox $box */
                        $box = $this->getOwnerRecord();
                        $available = (float) $box->balance;

                        if ($record !== null) {
                            $available += $record->type === SavingsBoxMovement::TYPE_WITHDRAWAL
                                ? (float) $record->amount
                                : -((float) $record->amount);
                        }

                        if (round((float) $value, 2) > round($available, 2)) {
                            $fail('Saldo insuficiente nesta caixa para o saque informado.');
                        }
                    }),
                DatePicker::make('occurred_at')
                    ->label('Data')
                    ->default(fn (): string => now()->toDateString())
                    ->required(),
                TextInput::make('description')
                    ->label('Descrição')
                    ->maxLength(255)
                    ->columnSpanFull(),
            ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('user_id', auth()->id()))
            ->defaultSort('occurred_at', 'desc')
            ->columns([
                TextColumn::make('occurred_at')
                    ->label('Data')
                    ->date('d/m/Y')
                    ->sortable(),
                TextColumn::make('type')
                    ->label('Tipo')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => SavingsBoxMovement::typeLabels()[$state] ?? $state)
                    ->color(fn (string $state): string => $state === SavingsBoxMovement::TYPE_DEPOSIT ? 'success' : 'danger'),
                TextColumn::make('amount')
                    ->label('Valor')
                    ->money('BRL', locale: 'pt_BR')
                    ->sortable(),
                TextColumn::make('description')
                    ->label('Descrição')
                    ->placeholder('—')
                    ->searchable(),
            ])
            ->headerActions([
                CreateAction::make()
                    ->label('Nova Movimentação')
                    ->mutateDataUsing(function (array $data): array {
                        $data['user_id'] = auth()->id();

                        return $data;
                    }),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ]);
    }
}
