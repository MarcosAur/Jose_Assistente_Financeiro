<?php

namespace App\Models;

use App\Services\Reports\MonthlyReportService;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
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
        static::creating(function (Category $category): void {
            if (blank($category->slug) && filled($category->title)) {
                $category->slug = Str::slug(trim($category->title));
            }
        });

        static::updated(function (Category $category): void {
            if ($category->wasChanged('title') && $category->isCustom()) {
                Transaction::query()
                    ->where('category_slug', $category->slug)
                    ->update(['merchant_category' => $category->title]);

                CategoryRule::query()
                    ->where('category_slug', $category->slug)
                    ->update(['merchant_category' => $category->title]);

                $originalTitle = $category->getOriginal('title');
                if (filled($originalTitle)) {
                    CategoryBudget::query()
                        ->where('category', $originalTitle)
                        ->update(['category' => $category->title]);
                }
            }
        });

        static::deleting(function (Category $category): void {
            CategoryRule::query()
                ->where('category_slug', $category->slug)
                ->delete();

            $transactions = Transaction::query()
                ->where('category_slug', $category->slug)
                ->get(['id', 'category']);

            $slugByOriginal = [];

            foreach ($transactions as $tx) {
                $restoredCategory = filled($tx->category) ? $tx->category : null;
                $restoredSlug = null;

                if ($restoredCategory !== null && Str::slug($restoredCategory) !== $category->slug) {
                    if (! array_key_exists($restoredCategory, $slugByOriginal)) {
                        $slugByOriginal[$restoredCategory] = self::ensureForPluggyName($restoredCategory)?->slug;
                    }
                    $restoredSlug = $slugByOriginal[$restoredCategory];
                }

                Transaction::query()
                    ->where('id', $tx->id)
                    ->update([
                        'merchant_category' => $restoredCategory,
                        'category_slug' => $restoredSlug,
                    ]);
            }
        });

        static::saved(fn () => self::clearCache());
        static::deleted(fn () => self::clearCache());
    }

    public static function clearCache(): void
    {
        self::$titleCache = null;
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(Transaction::class, 'category_slug', 'slug');
    }

    public function rules(): HasMany
    {
        return $this->hasMany(CategoryRule::class, 'category_slug', 'slug');
    }

    public function isCustom(): bool
    {
        return blank($this->pluggy_name);
    }

    public function effectiveMerchantCategory(): string
    {
        return $this->pluggy_name ?: $this->title;
    }

    public static function createCustom(string $title): self
    {
        $cleanTitle = trim($title);
        $slug = Str::slug($cleanTitle);

        return self::firstOrCreate(
            ['slug' => $slug],
            [
                'pluggy_name' => null,
                'title' => $cleanTitle,
            ]
        );
    }

    public function spentInMonth(int $userId, ?Carbon $month = null): float
    {
        $target = ($month ?? now())->copy();
        $names = array_values(array_filter([$this->pluggy_name, $this->title]));

        $sum = Transaction::query()
            ->where('user_id', $userId)
            ->where('direction', 'DEBIT')
            ->where('transaction_type', '!=', 'investimento')
            ->whereBetween('date', [$target->copy()->startOfMonth(), $target->copy()->endOfMonth()])
            ->where(function ($query) use ($names): void {
                $query->where('category_slug', $this->slug);

                if ($names !== []) {
                    $query->orWhere(function ($legacy) use ($names): void {
                        $legacy->whereNull('category_slug')
                            ->whereIn('merchant_category', $names);
                    });
                }
            })
            ->sum(DB::raw('ABS(amount)'));

        return round((float) $sum, 2);
    }

    /**
     * @return array<string, array{total: float, count: int}>
     */
    public static function monthlySpendingSummary(int $userId, ?Carbon $month = null): array
    {
        $target = ($month ?? now())->copy();
        $nameToSlug = [];

        foreach (self::query()->get(['slug', 'pluggy_name', 'title']) as $cat) {
            $nameToSlug[$cat->title] = $cat->slug;
            if (filled($cat->pluggy_name)) {
                $nameToSlug[$cat->pluggy_name] = $cat->slug;
            }
        }

        $reportService = app(MonthlyReportService::class);

        $transactions = Transaction::query()
            ->where('user_id', $userId)
            ->whereBetween('date', [$target->copy()->startOfMonth(), $target->copy()->endOfMonth()])
            ->get(['transaction_type', 'direction', 'operation_type', 'description', 'category_slug', 'merchant_category', 'amount']);

        $summary = [];

        foreach ($transactions as $tx) {
            if ($reportService->classifyTransaction($tx) !== 'expense') {
                continue;
            }

            $slug = filled($tx->category_slug)
                ? $tx->category_slug
                : ($tx->merchant_category
                    ? ($nameToSlug[$tx->merchant_category] ?? Str::slug($tx->merchant_category))
                    : null);

            if ($slug === null || $slug === '') {
                continue;
            }

            if (! isset($summary[$slug])) {
                $summary[$slug] = ['total' => 0.0, 'count' => 0];
            }

            $summary[$slug]['total'] += abs((float) $tx->amount);
            $summary[$slug]['count']++;
        }

        foreach ($summary as $slug => $data) {
            $summary[$slug]['total'] = round($data['total'], 2);
        }

        return $summary;
    }

    /**
     * @return array<string, string>
     */
    public static function recentMonthsOptions(int $count = 12): array
    {
        $monthNames = [
            1 => 'Jan', 2 => 'Fev', 3 => 'Mar', 4 => 'Abr',
            5 => 'Mai', 6 => 'Jun', 7 => 'Jul', 8 => 'Ago',
            9 => 'Set', 10 => 'Out', 11 => 'Nov', 12 => 'Dez',
        ];

        $options = [];
        $current = now()->startOfMonth();

        for ($i = 0; $i < $count; $i++) {
            $m = $current->copy()->subMonths($i);
            $options[$m->format('Y-m')] = $monthNames[$m->month] . '/' . $m->format('y');
        }

        return $options;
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
