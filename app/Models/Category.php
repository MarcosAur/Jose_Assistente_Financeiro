<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class Category extends Model
{
    use HasFactory;

    protected $fillable = [
        'slug',
        'pluggy_name',
        'title',
    ];

    /**
     * @var array<string, string>|null
     */
    private static ?array $titleCache = null;

    protected static function booted(): void
    {
        static::saved(fn () => self::clearCache());
        static::deleted(fn () => self::clearCache());
    }

    public static function clearCache(): void
    {
        self::$titleCache = null;
    }

    /**
     * @return array<string, string>
     */
    public static function defaultTranslations(): array
    {
        return [
            'Bookstore' => 'Livraria',
            'Cashback' => 'Cashback',
            'Clothing' => 'Vestuário',
            'Credit card payment' => 'Pagamento de fatura',
            'Digital services' => 'Serviços digitais',
            'Donations' => 'Doações',
            'Eating out' => 'Restaurantes',
            'Education' => 'Educação',
            'Electricity' => 'Energia elétrica',
            'Fixed income' => 'Renda fixa',
            'Food and drinks' => 'Alimentação e bebidas',
            'Food delivery' => 'Delivery de comida',
            'Gas' => 'Gás',
            'Gas stations' => 'Postos de combustível',
            'Groceries' => 'Supermercado',
            'Gyms and fitness centers' => 'Academias',
            'Houseware' => 'Casa e decoração',
            'Income' => 'Receitas',
            'Insurance' => 'Seguros',
            'Internet' => 'Internet',
            'Investments' => 'Investimentos',
            'Kids and toys' => 'Infantil e brinquedos',
            'Leisure' => 'Lazer',
            'Mobile' => 'Celular',
            'Online shopping' => 'Compras online',
            'Optometry' => 'Ótica',
            'Parking' => 'Estacionamento',
            'Pharmacy' => 'Farmácia',
            'Proceeds interests and dividends' => 'Rendimentos e dividendos',
            'Rent' => 'Aluguel',
            'Salary' => 'Salário',
            'Same person transfer' => 'Transferência entre contas',
            'Services' => 'Serviços',
            'Shopping' => 'Compras',
            'Sports goods' => 'Artigos esportivos',
            'Tax on financial operations' => 'IOF e impostos financeiros',
            'Taxi and ride-hailing' => 'Transporte por app / Táxi',
            'Telecommunications' => 'Telecomunicações',
            'Third party transfers' => 'Transferência para terceiros',
            'Tickets' => 'Ingressos',
            'Tolls and in vehicle payment' => 'Pedágio e tag veicular',
            'Transfer - PIX' => 'Transferência PIX',
            'Transfers' => 'Transferências',
            'Travel' => 'Viagens',
            'University' => 'Faculdade / Universidade',
            'Vehicle maintenance' => 'Manutenção de veículo',
            'Water' => 'Água',
        ];
    }

    public static function translate(?string $rawName): string
    {
        if (blank($rawName)) {
            return 'Sem categoria';
        }

        if (self::$titleCache === null) {
            self::$titleCache = [];

            foreach (self::query()->get(['slug', 'pluggy_name', 'title']) as $cat) {
                self::$titleCache[$cat->slug] = $cat->title;
                if (filled($cat->pluggy_name)) {
                    self::$titleCache[$cat->pluggy_name] = $cat->title;
                }
            }
        }

        $slug = Str::slug($rawName);

        return self::$titleCache[$rawName]
            ?? self::$titleCache[$slug]
            ?? self::defaultTranslations()[$rawName]
            ?? $rawName;
    }

    public static function ensureForPluggyName(?string $rawName): ?self
    {
        if (blank($rawName)) {
            return null;
        }

        $slug = Str::slug($rawName);

        return self::firstOrCreate(
            ['slug' => $slug],
            [
                'pluggy_name' => $rawName,
                'title' => self::defaultTranslations()[$rawName] ?? $rawName,
            ]
        );
    }

    public static function backfillFromTransactions(): int
    {
        $rawCategories = Transaction::query()
            ->whereNotNull('merchant_category')
            ->distinct()
            ->pluck('merchant_category');

        $updated = 0;

        foreach ($rawCategories as $raw) {
            $category = self::ensureForPluggyName($raw);

            if ($category !== null) {
                $updated += Transaction::query()
                    ->where('merchant_category', $raw)
                    ->whereNull('category_slug')
                    ->update(['category_slug' => $category->slug]);
            }
        }

        return $updated;
    }
}
