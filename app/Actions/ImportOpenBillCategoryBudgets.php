<?php

namespace App\Actions;

use App\Models\Category;
use App\Models\CategoryBudget;
use App\Models\Transaction;
use App\Models\User;

class ImportOpenBillCategoryBudgets
{
    public function import(User $user): int
    {
        $transactions = Transaction::query()
            ->creditCardExpenses($user->id, 'open')
            ->get(['category_slug', 'merchant_category']);

        if ($transactions->isEmpty()) {
            return 0;
        }

        $categoriesBySlug = Category::query()
            ->get(['slug', 'pluggy_name', 'title'])
            ->keyBy('slug');

        $existingCategories = CategoryBudget::query()
            ->where('user_id', $user->id)
            ->pluck('category')
            ->flip()
            ->all();

        $created = 0;

        foreach ($transactions as $tx) {
            $categoryKey = null;

            if (filled($tx->category_slug) && $categoriesBySlug->has($tx->category_slug)) {
                $categoryKey = $categoriesBySlug->get($tx->category_slug)->effectiveMerchantCategory();
            } elseif (filled($tx->merchant_category)) {
                $categoryKey = $tx->merchant_category;
            }

            if (blank($categoryKey) || isset($existingCategories[$categoryKey])) {
                continue;
            }

            CategoryBudget::create([
                'user_id' => $user->id,
                'category' => $categoryKey,
                'monthly_limit' => 0,
                'notify_on_threshold' => true,
                'alert_threshold' => 80,
                'is_active' => true,
            ]);

            $existingCategories[$categoryKey] = true;
            $created++;
        }

        return $created;
    }
}
