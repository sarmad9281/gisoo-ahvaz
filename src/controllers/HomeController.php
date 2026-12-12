<?php

declare(strict_types=1);

/**
 * کنترلر صفحه خانه — گیسو بیوتی
 */

final class HomeController extends Controller
{
    public function index(): void
    {
        $this->render('pages/home', [
            'title'           => 'گیسو بیوتی | فروشگاه آرایشی، بهداشتی، عطر و اکسسوری',
            'categories'      => Category::allActive(),
            'featured'        => Product::featured(8),
            'newest'          => Product::newest(8),
            'heroBanner'      => Banner::byPosition('hero'),
            'promoBanner'     => Banner::byPosition('promo'),
        ]);
    }
}
