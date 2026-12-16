<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CategoryRule extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'description_normalized',
        'description_original',
        'category_slug',
        'merchant_category',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public static function normalizeDescription(?string $description): string
    {
        return mb_strtolower(trim((string) $description));
    }

    public static function findForDescription(int $userId, ?string $description): ?self
    {
        $normalized = self::normalizeDescription($description);

        if ($normalized === '') {
            return null;
        }

        return self::query()
            ->where('user_id', $userId)
            ->where('description_normalized', $normalized)
            ->first();
    }

    public static function upsertAndApply(Transaction $transaction, Category $category): int
    {
        $merchantCategory = $category->pluggy_name ?: $category->title;

        $transaction->update([
            'merchant_category' => $merchantCategory,
            'category_slug' => $category->slug,
        ]);

        $updated = 1;
        $normalized = self::normalizeDescription($transaction->description);

        if ($normalized === '') {
            return $updated;
        }

        self::updateOrCreate(
            [
                'user_id' => $transaction->user_id,
                'description_normalized' => $normalized,
            ],
            [
                'description_original' => (string) $transaction->description,
                'category_slug' => $category->slug,
                'merchant_category' => $merchantCategory,
            ]
        );

        $uncategorized = Transaction::query()
            ->where('user_id', $transaction->user_id)
            ->where('id', '!=', $transaction->id)
            ->where(fn ($q) => $q->whereNull('merchant_category')->orWhere('merchant_category', ''))
            ->get(['id', 'description']);

        foreach ($uncategorized as $other) {
            if (self::normalizeDescription($other->description) === $normalized) {
                Transaction::where('id', $other->id)->update([
                    'merchant_category' => $merchantCategory,
                    'category_slug' => $category->slug,
                ]);
                $updated++;
            }
        }

        return $updated;
    }
}
