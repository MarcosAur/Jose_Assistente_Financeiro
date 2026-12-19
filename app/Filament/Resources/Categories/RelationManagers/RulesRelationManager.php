<?php

namespace App\Filament\Resources\Categories\RelationManagers;

use App\Models\Category;
use App\Models\CategoryRule;
use Closure;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class RulesRelationManager extends RelationManager
{
    protected static string $relationship = 'rules';

    protected static ?string $title = 'Regras de Estabelecimentos';

    protected static ?string $modelLabel = 'Regra de Estabelecimento';

    protected static ?string $pluralModelLabel = 'Regras de Estabelecimentos';

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('description_original')
                    ->label('Nome do estabelecimento / termo')
                    ->placeholder('Ex: Posto Nobre, Shell, Ipiranga')
                    ->required()
                    ->maxLength(255)
                    ->helperText('Qualquer compra com este texto na descrição ou nome do estabelecimento receberá esta categoria.')
                    ->rule(fn (?CategoryRule $record): Closure => function (string $attribute, mixed $value, Closure $fail) use ($record): void {
                        $normalized = CategoryRule::normalizeDescription((string) $value);

                        if ($normalized === '') {
                            $fail('Informe um texto válido para o estabelecimento.');

                            return;
                        }

                        if ($record !== null) {
                            $exists = CategoryRule::query()
                                ->where('user_id', auth()->id())
                                ->where('description_normalized', $normalized)
                                ->where('id', '!=', $record->id)
                                ->exists();

                            if ($exists) {
                                $fail('Já existe uma regra cadastrada para este estabelecimento.');
                            }
                        }
                    }),
                Select::make('match_type')
                    ->label('Tipo de correspondência')
                    ->options(CategoryRule::matchTypeLabels())
                    ->default(CategoryRule::MATCH_CONTAINS)
                    ->required(),
                Toggle::make('apply_existing')
                    ->label('Aplicar nas transações já existentes')
                    ->default(true),
            ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('user_id', auth()->id()))
            ->defaultSort('description_original')
            ->columns([
                TextColumn::make('description_original')
                    ->label('Estabelecimento / Termo')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('match_type')
                    ->label('Correspondência')
                    ->badge()
                    ->formatStateUsing(fn (?string $state): string => $state === CategoryRule::MATCH_EXACT ? 'Exata' : 'Contém')
                    ->color(fn (?string $state): string => $state === CategoryRule::MATCH_EXACT ? 'warning' : 'info'),
                TextColumn::make('updated_at')
                    ->label('Atualizada em')
                    ->dateTime('d/m/Y H:i')
                    ->sortable(),
            ])
            ->headerActions([
                CreateAction::make()
                    ->label('Adicionar Estabelecimento')
                    ->using(function (array $data, self $livewire): CategoryRule {
                        /** @var Category $category */
                        $category = $livewire->getOwnerRecord();
                        $applyExisting = (bool) ($data['apply_existing'] ?? true);

                        $result = CategoryRule::upsertRuleForCategory(
                            (int) auth()->id(),
                            $category,
                            (string) $data['description_original'],
                            (string) ($data['match_type'] ?? CategoryRule::MATCH_CONTAINS),
                            $applyExisting,
                            true
                        );

                        Notification::make()
                            ->title('Regra de estabelecimento salva')
                            ->body($applyExisting
                                ? "{$result['updated']} " . ($result['updated'] === 1 ? 'transação existente atualizada.' : 'transações existentes atualizadas.')
                                : 'A regra será aplicada nas próximas sincronizações.')
                            ->success()
                            ->send();

                        return $result['rule'];
                    }),
                Action::make('reapplyAll')
                    ->label('Reaplicar Regras')
                    ->icon(Heroicon::OutlinedArrowPath)
                    ->color('gray')
                    ->action(function (self $livewire): void {
                        /** @var Category $category */
                        $category = $livewire->getOwnerRecord();
                        $rules = CategoryRule::query()
                            ->where('user_id', auth()->id())
                            ->where('category_slug', $category->slug)
                            ->get();

                        $totalUpdated = 0;

                        foreach ($rules as $rule) {
                            $totalUpdated += $rule->applyToExistingTransactions(true);
                        }

                        Notification::make()
                            ->title('Regras reaplicadas')
                            ->body("{$totalUpdated} " . ($totalUpdated === 1 ? 'transação atualizada.' : 'transações atualizadas.'))
                            ->success()
                            ->send();
                    }),
            ])
            ->recordActions([
                EditAction::make()
                    ->using(function (CategoryRule $record, array $data): CategoryRule {
                        /** @var Category $category */
                        $category = $this->getOwnerRecord();
                        $pattern = trim((string) $data['description_original']);
                        $normalized = CategoryRule::normalizeDescription($pattern);
                        $matchType = (string) ($data['match_type'] ?? CategoryRule::MATCH_CONTAINS);
                        $applyExisting = (bool) ($data['apply_existing'] ?? true);

                        $record->update([
                            'description_original' => $pattern,
                            'description_normalized' => $normalized,
                            'match_type' => $matchType,
                            'category_slug' => $category->slug,
                            'merchant_category' => $category->effectiveMerchantCategory(),
                        ]);

                        $updated = $applyExisting
                            ? $record->applyToExistingTransactions(true)
                            : 0;

                        Notification::make()
                            ->title('Regra atualizada')
                            ->body($applyExisting
                                ? "{$updated} " . ($updated === 1 ? 'transação existente atualizada.' : 'transações existentes atualizadas.')
                                : 'Alterações salvas para as próximas sincronizações.')
                            ->success()
                            ->send();

                        return $record;
                    }),
                DeleteAction::make(),
            ]);
    }
}
