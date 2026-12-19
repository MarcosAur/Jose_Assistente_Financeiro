<?php

namespace App\Filament\Actions;

use App\Models\Category;
use App\Models\CategoryRule;
use App\Models\Transaction;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;

class CategorizeTransactionAction
{
    public static function make(): Action
    {
        return Action::make('categorize')
            ->label('Categorizar')
            ->icon(Heroicon::OutlinedTag)
            ->form([
                Select::make('category_slug')
                    ->label('Categoria')
                    ->searchable()
                    ->required()
                    ->options(fn (): array => Category::query()
                        ->orderBy('title')
                        ->pluck('title', 'slug')
                        ->all())
                    ->default(fn (Transaction $record): ?string => $record->category_slug)
                    ->createOptionForm([
                        TextInput::make('title')
                            ->label('Nome da nova categoria')
                            ->required()
                            ->maxLength(255),
                    ])
                    ->createOptionUsing(fn (array $data): string => Category::createCustom((string) $data['title'])->slug),
                Toggle::make('save_rule')
                    ->label('Identificar automaticamente futuras compras deste estabelecimento')
                    ->default(true)
                    ->live(),
                TextInput::make('pattern')
                    ->label('Estabelecimento / termo para identificar')
                    ->default(fn (Transaction $record): string => CategoryRule::extractEstablishment($record->description, $record->merchant_name))
                    ->required()
                    ->visible(fn (Get $get): bool => (bool) $get('save_rule'))
                    ->helperText('Compras com este texto na descrição ou estabelecimento receberão esta categoria automaticamente.'),
                Select::make('match_type')
                    ->label('Tipo de correspondência')
                    ->options(CategoryRule::matchTypeLabels())
                    ->default(CategoryRule::MATCH_CONTAINS)
                    ->required()
                    ->visible(fn (Get $get): bool => (bool) $get('save_rule')),
                Toggle::make('apply_existing')
                    ->label('Aplicar também nas compras já existentes deste estabelecimento')
                    ->default(true)
                    ->visible(fn (Get $get): bool => (bool) $get('save_rule')),
            ])
            ->action(function (Transaction $record, array $data): void {
                $category = Category::where('slug', $data['category_slug'])->firstOrFail();

                if (! ($data['save_rule'] ?? true)) {
                    $record->update([
                        'merchant_category' => $category->effectiveMerchantCategory(),
                        'category_slug' => $category->slug,
                    ]);

                    Notification::make()
                        ->title('Transação categorizada')
                        ->body('1 transação atualizada.')
                        ->success()
                        ->send();

                    return;
                }

                $updated = CategoryRule::upsertAndApply(
                    $record,
                    $category,
                    $data['pattern'] ?? null,
                    (string) ($data['match_type'] ?? CategoryRule::MATCH_CONTAINS),
                    (bool) ($data['apply_existing'] ?? true),
                    true
                );

                Notification::make()
                    ->title('Transação categorizada')
                    ->body("{$updated} " . ($updated === 1 ? 'transação atualizada' : 'transações atualizadas') . ' e regra salva para o estabelecimento.')
                    ->success()
                    ->send();
            });
    }
}
