<?php

declare(strict_types=1);

/** Public directory of active product categories. */
final class CategoriesController extends Controller
{
    public function index(): void
    {
        $this->render('pages/categories', [
            'title' => 'دسته‌بندی محصولات | گیسو بیوتی',
            'metaDescription' => 'همه دسته‌بندی‌های فعال گیسو بیوتی را ببینید و محصولات آرایشی، بهداشتی، عطر و اکسسوری موردنظرتان را پیدا کنید.',
            'canonicalUrl' => url('/categories'),
            'categories' => Category::allActive(),
        ]);
    }
}
