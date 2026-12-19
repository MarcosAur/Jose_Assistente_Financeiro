<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class CategoryRule extends Model
{
    use HasFactory;

    public const MATCH_CONTAINS = 'contains';

    public const MATCH_EXACT = 'exact';

    protected $fillable = [
        'user_id',
        'description_normalized',
        'description_original',
        'match_type',
        'category_slug',
        'merchant_category',
    ];

    /**
     * @return array<string, string>
     */
    public static function matchTypeLabels(): array
    {
        return [
            self::MATCH_CONTAINS => 'Contém na descrição / estabelecimento',
            self::MATCH_EXACT => 'Descrição exata',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class, 'category_slug', 'slug');
    }

    public static function normalizeDescription(?string $description): string
    {
        $collapsed = preg_replace('/\s+/u', ' ', (string) $description) ?? '';

        return mb_strtolower(Str::ascii(trim($collapsed)));
    }

    public static function extractEstablishment(?string $description, ?string $merchantName = null): string
    {
        if (filled($description)) {
            $candidate = trim((string) $description);

            if (str_contains($candidate, '|')) {
                $segments = array_values(array_filter(
                    array_map('trim', explode('|', $candidate)),
                    fn (string $segment): bool => $segment !== ''
                ));

                if ($segments !== []) {
                    $candidate = end($segments);
                }
            }

            $candidate = preg_replace('/\s+\d{1,2}\/\d{1,2}$/', '', $candidate) ?? $candidate;
            $candidate = trim($candidate);

            if ($candidate !== '') {
                return $candidate;
            }
        }

        return trim((string) $merchantName);
    }

    public function matches(?string $description, ?string $merchantName = null): bool
    {
        if ($this->description_normalized === '') {
            return false;
        }

        $candidates = array_values(array_filter([
            self::normalizeDescription($description),
            self::normalizeDescription($merchantName),
        ], fn (string $text): bool => $text !== ''));

        if ($candidates === []) {
            return false;
        }

        if ($this->match_type === self::MATCH_EXACT) {
            foreach ($candidates as $text) {
                if ($text === $this->description_normalized) {
                    return true;
                }
            }

            return false;
        }

        foreach ($candidates as $text) {
            if (str_contains($text, $this->description_normalized)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  Collection<int, CategoryRule>|null  $rules
     */
    public static function findForTransaction(
        int $userId,
        ?string $description,
        ?string $merchantName = null,
        ?Collection $rules = null
    ): ?self {
        $hasDescription = self::normalizeDescription($description) !== '';
        $hasMerchant = self::normalizeDescription($merchantName) !== '';

        if (! $hasDescription && ! $hasMerchant) {
            return null;
        }

        $availableRules = $rules ?? self::query()
            ->where('user_id', $userId)
            ->get();

        foreach ($availableRules as $rule) {
            if ($rule->match_type === self::MATCH_EXACT && $rule->matches($description, $merchantName)) {
                return $rule;
            }
        }

        $containsRules = $availableRules
            ->filter(fn (self $rule): bool => $rule->match_type !== self::MATCH_EXACT)
            ->sortByDesc(fn (self $rule): int => strlen($rule->description_normalized));

        foreach ($containsRules as $rule) {
            if ($rule->matches($description, $merchantName)) {
                return $rule;
            }
        }

        return null;
    }

    public static function findForDescription(int $userId, ?string $description): ?self
    {
        return self::findForTransaction($userId, $description, null);
    }

    public function applyToExistingTransactions(bool $overwriteExisting = true, ?int $excludeTransactionId = null): int
    {
        $query = Transaction::query()
            ->where('user_id', $this->user_id);

        if ($excludeTransactionId !== null) {
            $query->where('id', '!=', $excludeTransactionId);
        }

        if (! $overwriteExisting) {
            $query->where(fn ($q) => $q->whereNull('merchant_category')->orWhere('merchant_category', ''));
        }

        $transactions = $query->get(['id', 'description', 'merchant_name', 'merchant_category', 'category_slug']);
        $matchingIds = [];

        foreach ($transactions as $tx) {
            if (
                $this->matches($tx->description, $tx->merchant_name)
                && ($tx->merchant_category !== $this->merchant_category || $tx->category_slug !== $this->category_slug)
            ) {
                $matchingIds[] = $tx->id;
            }
        }

        if ($matchingIds === []) {
            return 0;
        }

        return Transaction::query()
            ->whereIn('id', $matchingIds)
            ->update([
                'merchant_category' => $this->merchant_category,
                'category_slug' => $this->category_slug,
            ]);
    }

    /**
     * @return array{rule: ?self, updated: int}
     */
    public static function upsertRuleForCategory(
        int $userId,
        Category $category,
        string $pattern,
        string $matchType = self::MATCH_CONTAINS,
        bool $applyToExisting = true,
        bool $overwriteExisting = true
    ): array {
        $normalized = self::normalizeDescription($pattern);

        if ($normalized === '') {
            return ['rule' => null, 'updated' => 0];
        }

        $rule = self::updateOrCreate(
            [
                'user_id' => $userId,
                'description_normalized' => $normalized,
            ],
            [
                'description_original' => trim($pattern),
                'match_type' => $matchType,
                'category_slug' => $category->slug,
                'merchant_category' => $category->effectiveMerchantCategory(),
            ]
        );

        $updated = $applyToExisting
            ? $rule->applyToExistingTransactions($overwriteExisting)
            : 0;

        return ['rule' => $rule, 'updated' => $updated];
    }

    public static function upsertAndApply(
        Transaction $transaction,
        Category $category,
        ?string $pattern = null,
        string $matchType = self::MATCH_CONTAINS,
        bool $applyToExisting = true,
        bool $overwriteExisting = true
    ): int {
        $merchantCategory = $category->effectiveMerchantCategory();

        $transaction->update([
            'merchant_category' => $merchantCategory,
            'category_slug' => $category->slug,
        ]);

        $updated = 1;
        $effectivePattern = filled($pattern)
            ? trim((string) $pattern)
            : self::extractEstablishment($transaction->description, $transaction->merchant_name);
        $normalized = self::normalizeDescription($effectivePattern);

        if ($normalized === '') {
            return $updated;
        }

        $rule = self::updateOrCreate(
            [
                'user_id' => $transaction->user_id,
                'description_normalized' => $normalized,
            ],
            [
                'description_original' => $effectivePattern,
                'match_type' => $matchType,
                'category_slug' => $category->slug,
                'merchant_category' => $merchantCategory,
            ]
        );

        if ($applyToExisting) {
            $updated += $rule->applyToExistingTransactions($overwriteExisting, $transaction->id);
        }

        return $updated;
    }
}
