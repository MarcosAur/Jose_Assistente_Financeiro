<?php

namespace App\Filament\Resources\Categories\Schemas;

use App\Models\Category;
use Closure;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;
use Illuminate\Support\Str;

class CategoryForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('title')
                    ->label('Título')
                    ->required()
                    ->maxLength(255)
                    ->rule(fn (?Category $record): Closure => function (string $attribute, mixed $value, Closure $fail) use ($record): void {
                        $slug = Str::slug(trim((string) $value));

                        if ($slug === '') {
                            $fail('Informe um nome válido para a categoria.');

                            return;
                        }

                        $exists = Category::query()
                            ->where('slug', $slug)
                            ->when($record !== null, fn ($query) => $query->where('id', '!=', $record->id))
                            ->exists();

                        if ($exists) {
                            $fail('Já existe uma categoria com esse nome.');
                        }
                    }),
                TagsInput::make('initial_establishments')
                    ->label('Estabelecimentos para identificar automaticamente (opcional)')
                    ->placeholder('Ex: Posto Nobre, Shell, Ipiranga')
                    ->helperText('Pressione Enter após cada estabelecimento. Compras existentes e futuras nesses locais serão categorizadas automaticamente.')
                    ->dehydrated(false)
                    ->visibleOn('create')
                    ->columnSpanFull(),
                TextInput::make('slug')
                    ->label('Slug')
                    ->disabled()
                    ->visibleOn('edit'),
                TextInput::make('pluggy_name')
                    ->label('Nome original (Pluggy)')
                    ->placeholder('Categoria personalizada')
                    ->disabled()
                    ->visibleOn('edit'),
            ]);
    }
}
