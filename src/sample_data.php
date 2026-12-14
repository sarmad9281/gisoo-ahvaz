<?php

declare(strict_types=1);

/**
 * داده نمونه — گیسو بیوتی (فاز ۰)
 *
 * وقتی دیتابیس در دسترس نیست (مثلاً اجرای لوکال بدون MySQL)،
 * مدل‌ها از این داده استفاده می‌کنند تا صفحات با محتوای واقعی رندر شوند.
 * این داده دقیقاً آینه database/seed.sql است.
 */

final class SampleData
{
    /** @return array<int, array<string, mixed>> */
    public static function categories(): array
    {
        return [
            ['id' => 1, 'parent_id' => null, 'name' => 'عطر و ادکلن',       'slug' => 'perfume',     'description' => 'عطرهای اورجینال زنانه و مردانه از برندهای روز دنیا', 'image' => 'icons/3d/perfume.svg',    'sort_order' => 1, 'is_active' => 1],
            ['id' => 2, 'parent_id' => null, 'name' => 'مراقبت پوست',       'slug' => 'skincare',    'description' => 'سرم، کرم، ضدآفتاب و محصولات مراقبت تخصصی پوست',   'image' => 'icons/3d/skincare.svg',   'sort_order' => 2, 'is_active' => 1],
            ['id' => 3, 'parent_id' => null, 'name' => 'مراقبت مو',         'slug' => 'haircare',    'description' => 'شامپو، ماسک، روغن و محصولات ترمیم و تقویت مو',    'image' => 'icons/3d/haircare.svg',   'sort_order' => 3, 'is_active' => 1],
            ['id' => 4, 'parent_id' => null, 'name' => 'آرایش صورت',       'slug' => 'makeup',      'description' => 'رژ لب، کرم پودر، سایه و لوازم آرایش حرفه‌ای',    'image' => 'icons/3d/makeup.svg',     'sort_order' => 4, 'is_active' => 1],
            ['id' => 5, 'parent_id' => null, 'name' => 'اکسسوری زیبایی',   'slug' => 'accessories', 'description' => 'براش، آینه، کیف آرایشی و اکسسوری‌های کاربردی',   'image' => 'icons/3d/accessories.svg','sort_order' => 5, 'is_active' => 1],
        ];
    }

    /** @return array<int, array<string, mixed>> */
    public static function products(): array
    {
        return [
            // ---- عطر و ادکلن ----
            [
                'id' => 1, 'category_id' => 1, 'category_slug' => 'perfume', 'category_name' => 'عطر و ادکلن',
                'name' => 'ادکلن زنانه لانکوم لا وی است بل', 'slug' => 'lancome-la-vie-est-belle',
                'sku' => 'PRF-001', 'brand' => 'لانکوم',
                'short_description' => 'عطر شیرین و گلی با نت‌های زنبق، یاس و وانیل — حجم ۵۰ میل',
                'description' => 'ادکلن زنانه لانکوم لا وی است بل با رایحه‌ای شیرین، گلی و ماندگار؛ انتخابی شیک برای استفاده روزانه و مهمانی. اورجینال با ضمانت اصالت کالا.',
                'price_toman' => 4850000, 'sale_price_toman' => 3990000, 'stock' => 8,
                'is_active' => 1, 'is_featured' => 1, 'created_at' => '2026-11-20 10:00:00',
                'image' => 'icons/3d/perfume.svg',
            ],
            [
                'id' => 2, 'category_id' => 1, 'category_slug' => 'perfume', 'category_name' => 'عطر و ادکلن',
                'name' => 'عطر مردانه دیور ساواج', 'slug' => 'dior-sauvage',
                'sku' => 'PRF-002', 'brand' => 'دیور',
                'short_description' => 'عطر خنک و تند با نت‌های ترنج و فلفل سیچوان — حجم ۱۰۰ میل',
                'description' => 'دیور ساواج یکی از پرفروش‌ترین عطرهای مردانه دنیاست؛ رایحه‌ای تازه، تند و ماندگار با پخش بوی عالی. اورجینال با ضمانت اصالت کالا.',
                'price_toman' => 6200000, 'sale_price_toman' => null, 'stock' => 5,
                'is_active' => 1, 'is_featured' => 1, 'created_at' => '2026-11-15 10:00:00',
                'image' => 'icons/3d/perfume.svg',
            ],
            [
                'id' => 3, 'category_id' => 1, 'category_slug' => 'perfume', 'category_name' => 'عطر و ادکلن',
                'name' => 'ادکلن شنل کوکو مادموزیل', 'slug' => 'chanel-coco-mademoiselle',
                'sku' => 'PRF-003', 'brand' => 'شنل',
                'short_description' => 'عطر کلاسیک و شیک با نت‌های مرکبات، رز و پچولی — حجم ۵۰ میل',
                'description' => 'کوکو مادموزیل از شنل، عطری زنانه، شیک و ماندگار با ترکیبی از مرکبات، رز و وانیل است. اورجینال با ضمانت اصالت کالا.',
                'price_toman' => 5400000, 'sale_price_toman' => 4790000, 'stock' => 3,
                'is_active' => 1, 'is_featured' => 0, 'created_at' => '2026-10-28 10:00:00',
                'image' => 'icons/3d/perfume.svg',
            ],
            // ---- مراقبت پوست ----
            [
                'id' => 4, 'category_id' => 2, 'category_slug' => 'skincare', 'category_name' => 'مراقبت پوست',
                'name' => 'سرم ویتامین C لاروش پوزای', 'slug' => 'la-roche-posay-vitamin-c-serum',
                'sku' => 'SKN-001', 'brand' => 'لاروش پوزای',
                'short_description' => 'سرم روشن‌کننده و ضدلک با ویتامین C خالص — حجم ۳۰ میل',
                'description' => 'سرم ویتامین C لاروش پوزای با فرمولاسیون تخصصی، به روشن شدن پوست، کاهش لک و افزایش شفافیت کمک می‌کند. مناسب انواع پوست.',
                'price_toman' => 1850000, 'sale_price_toman' => null, 'stock' => 12,
                'is_active' => 1, 'is_featured' => 1, 'created_at' => '2026-12-01 10:00:00',
                'image' => 'icons/3d/skincare.svg',
            ],
            [
                'id' => 5, 'category_id' => 2, 'category_slug' => 'skincare', 'category_name' => 'مراقبت پوست',
                'name' => 'کرم مرطوب‌کننده نئودرم', 'slug' => 'neuderm-moisturizing-cream',
                'sku' => 'SKN-002', 'brand' => 'نئودرم',
                'short_description' => 'کرم مرطوب‌کننده عمیق با آبرسانی ۴۸ ساعته — حجم ۵۰ میل',
                'description' => 'کرم مرطوب‌کننده نئودرم با بافت سبک و جذب سریع، رطوبت پوست را تا ۴۸ ساعت حفظ می‌کند. بدون چربی و مناسب استفاده روزانه.',
                'price_toman' => 420000, 'sale_price_toman' => 336000, 'stock' => 25,
                'is_active' => 1, 'is_featured' => 0, 'created_at' => '2026-11-10 10:00:00',
                'image' => 'icons/3d/skincare.svg',
            ],
            [
                'id' => 6, 'category_id' => 2, 'category_slug' => 'skincare', 'category_name' => 'مراقبت پوست',
                'name' => 'ضدآفتاب بیودرما SPF50', 'slug' => 'bioderma-sunscreen-spf50',
                'sku' => 'SKN-003', 'brand' => 'بیودرما',
                'short_description' => 'ضدآفتاب فاقد چربی با محافظت بالا — حجم ۴۰ میل',
                'description' => 'ضدآفتاب بیودرما با SPF50 و بافت فاقد چربی، محافظت کامل در برابر اشعه‌های UVA و UVB بدون ایجاد حس چربی روی پوست.',
                'price_toman' => 980000, 'sale_price_toman' => null, 'stock' => 18,
                'is_active' => 1, 'is_featured' => 1, 'created_at' => '2026-11-25 10:00:00',
                'image' => 'icons/3d/skincare.svg',
            ],
            // ---- مراقبت مو ----
            [
                'id' => 7, 'category_id' => 3, 'category_slug' => 'haircare', 'category_name' => 'مراقبت مو',
                'name' => 'شامپو بدون سولفات لورآل', 'slug' => 'loreal-sulfate-free-shampoo',
                'sku' => 'HAR-001', 'brand' => 'لورآل',
                'short_description' => 'شامپو فاقد سولفات و پارابن برای موهای رنگ‌شده — حجم ۴۰۰ میل',
                'description' => 'شامپو بدون سولفات لورآل با فرمول ملایم، موهای رنگ‌شده و آسیب‌دیده را بدون خشکی تمیز می‌کند و ماندگاری رنگ را افزایش می‌دهد.',
                'price_toman' => 385000, 'sale_price_toman' => null, 'stock' => 30,
                'is_active' => 1, 'is_featured' => 0, 'created_at' => '2026-11-05 10:00:00',
                'image' => 'icons/3d/haircare.svg',
            ],
            [
                'id' => 8, 'category_id' => 3, 'category_slug' => 'haircare', 'category_name' => 'مراقبت مو',
                'name' => 'روغن آرگان مراکشی گارنیر', 'slug' => 'garnier-argan-oil',
                'sku' => 'HAR-002', 'brand' => 'گارنیر',
                'short_description' => 'روغن آرگان خالص برای نرمی و درخشش مو — حجم ۱۰۰ میل',
                'description' => 'روغن آرگان مراکشی گارنیر با جذب سریع و بدون چربی، موها را نرم، براق و خوش‌بو می‌کند. قابل استفاده روی موی خشک و مرطوب.',
                'price_toman' => 690000, 'sale_price_toman' => 552000, 'stock' => 14,
                'is_active' => 1, 'is_featured' => 1, 'created_at' => '2026-12-05 10:00:00',
                'image' => 'icons/3d/haircare.svg',
            ],
            [
                'id' => 9, 'category_id' => 3, 'category_slug' => 'haircare', 'category_name' => 'مراقبت مو',
                'name' => 'ماسک مو کراتینه لورآل', 'slug' => 'loreal-keratin-hair-mask',
                'sku' => 'HAR-003', 'brand' => 'لورآل',
                'short_description' => 'ماسک ترمیم‌کننده کراتینه برای موهای آسیب‌دیده — حجم ۳۰۰ میل',
                'description' => 'ماسک مو کراتینه لورآل با کراتین گیاهی، ساختار مو را بازسازی کرده و نرمی و استحکام آن را باز می‌گرداند.',
                'price_toman' => 540000, 'sale_price_toman' => null, 'stock' => 9,
                'is_active' => 1, 'is_featured' => 0, 'created_at' => '2026-10-20 10:00:00',
                'image' => 'icons/3d/haircare.svg',
            ],
            // ---- آرایش صورت ----
            [
                'id' => 10, 'category_id' => 4, 'category_slug' => 'makeup', 'category_name' => 'آرایش صورت',
                'name' => 'رژ لب مات مک', 'slug' => 'mac-matte-lipstick',
                'sku' => 'MKP-001', 'brand' => 'مک',
                'short_description' => 'رژ لب مات با ماندگاری بالا و رنگ‌دهی قوی — ۳/۵ گرم',
                'description' => 'رژ لب مات مک با رنگ‌دهی غنی و ماندگاری طولانی، بدون خشک کردن لب‌ها. اورجینال با ضمانت اصالت کالا.',
                'price_toman' => 1250000, 'sale_price_toman' => null, 'stock' => 20,
                'is_active' => 1, 'is_featured' => 1, 'created_at' => '2026-11-28 10:00:00',
                'image' => 'icons/3d/makeup.svg',
            ],
            [
                'id' => 11, 'category_id' => 4, 'category_slug' => 'makeup', 'category_name' => 'آرایش صورت',
                'name' => 'کرم پودر میبلین فیت می', 'slug' => 'maybelline-fit-me-foundation',
                'sku' => 'MKP-002', 'brand' => 'میبلین',
                'short_description' => 'کرم پودر مات با پوشش متوسط تا کامل — حجم ۳۰ میل',
                'description' => 'کرم پودر میبلین فیت می با پوشش یکدست و مات، برای پوست‌های چرب و مختلط ایده‌آل است و در طیف رنگی متنوع عرضه می‌شود.',
                'price_toman' => 720000, 'sale_price_toman' => 612000, 'stock' => 16,
                'is_active' => 1, 'is_featured' => 0, 'created_at' => '2026-11-12 10:00:00',
                'image' => 'icons/3d/makeup.svg',
            ],
            [
                'id' => 12, 'category_id' => 4, 'category_slug' => 'makeup', 'category_name' => 'آرایش صورت',
                'name' => 'پالت سایه چشم هدی بیوتی', 'slug' => 'huda-beauty-eyeshadow-palette',
                'sku' => 'MKP-003', 'brand' => 'هدی بیوتی',
                'short_description' => 'پالت ۱۸ رنگ مات و شاین با پیگمنت بالا',
                'description' => 'پالت سایه چشم هدی بیوتی با ۱۸ رنگ مات و شاین، پیگمنت بسیار بالا و ترکیب‌پذیری عالی برای آرایش‌های روزانه و مجلسی.',
                'price_toman' => 2400000, 'sale_price_toman' => null, 'stock' => 7,
                'is_active' => 1, 'is_featured' => 1, 'created_at' => '2026-12-08 10:00:00',
                'image' => 'icons/3d/makeup.svg',
            ],
            // ---- اکسسوری زیبایی ----
            [
                'id' => 13, 'category_id' => 5, 'category_slug' => 'accessories', 'category_name' => 'اکسسوری زیبایی',
                'name' => 'ست براش آرایشی ۱۲ تکه', 'slug' => 'makeup-brush-set-12',
                'sku' => 'ACC-001', 'brand' => 'گیسو',
                'short_description' => 'ست براش حرفه‌ای با موی مصنوعی نرم و کیف نگهداری',
                'description' => 'ست براش آرایشی ۱۲ تکه گیسو با موی مصنوعی فوق‌العاده نرم و دسته‌های ارگونومیک؛ شامل براش‌های صورت، چشم و لب به همراه کیف نگهداری شیک.',
                'price_toman' => 850000, 'sale_price_toman' => null, 'stock' => 22,
                'is_active' => 1, 'is_featured' => 1, 'created_at' => '2026-12-02 10:00:00',
                'image' => 'icons/3d/accessories.svg',
            ],
            [
                'id' => 14, 'category_id' => 5, 'category_slug' => 'accessories', 'category_name' => 'اکسسوری زیبایی',
                'name' => 'آینه جیبی دوطرفه', 'slug' => 'double-sided-pocket-mirror',
                'sku' => 'ACC-002', 'brand' => 'گیسو',
                'short_description' => 'آینه جیبی با بزرگنمایی دوطرفه و قاب صورتی براق',
                'description' => 'آینه جیبی دوطرفه گیسو با یک سمت معمولی و یک سمت بزرگنمایی ۲ برابر؛ سبک، مقاوم و مناسب کیف دستی.',
                'price_toman' => 290000, 'sale_price_toman' => 232000, 'stock' => 0,
                'is_active' => 1, 'is_featured' => 0, 'created_at' => '2026-10-15 10:00:00',
                'image' => 'icons/3d/accessories.svg',
            ],
            [
                'id' => 15, 'category_id' => 5, 'category_slug' => 'accessories', 'category_name' => 'اکسسوری زیبایی',
                'name' => 'کیف آرایشی چرمی', 'slug' => 'leather-makeup-bag',
                'sku' => 'ACC-003', 'brand' => 'گیسو',
                'short_description' => 'کیف آرایشی چرم مصنوعی با زیپ طلایی و آستر داخلی',
                'description' => 'کیف آرایشی چرمی گیسو با زیپ طلایی، آستر داخلی ضدلک و فضای کافی برای لوازم آرایش روزانه؛ هدیه‌ای شیک و کاربردی.',
                'price_toman' => 640000, 'sale_price_toman' => null, 'stock' => 11,
                'is_active' => 1, 'is_featured' => 0, 'created_at' => '2026-11-18 10:00:00',
                'image' => 'icons/3d/accessories.svg',
            ],
        ];
    }

    /** @return array<int, array<string, mixed>> حلقه‌های استوری نمونه؛ ساختار آماده‌ی مدیریت ادمین */
    public static function highlights(): array
    {
        return [
            [
                'id' => 1, 'title' => 'روتین پوست', 'cover_image' => 'img/stories/skincare.jpg',
                'stories' => [
                    ['image' => 'img/stories/skincare.jpg', 'alt' => 'محصولات مراقبت پوست گیسو'],
                    ['image' => 'img/hero.jpg', 'alt' => 'پیشنهادهای مراقبت و زیبایی'],
                ],
            ],
            [
                'id' => 2, 'title' => 'دنیای عطر', 'cover_image' => 'img/stories/perfume.jpg',
                'stories' => [
                    ['image' => 'img/stories/perfume.jpg', 'alt' => 'عطر و گل‌های رز'],
                    ['image' => 'img/stories/skincare.jpg', 'alt' => 'جزئیات محصولات گیسو'],
                ],
            ],
            [
                'id' => 3, 'title' => 'آرایش گیسو', 'cover_image' => 'img/stories/makeup.jpg',
                'stories' => [
                    ['image' => 'img/stories/makeup.jpg', 'alt' => 'لوازم آرایش گیسو'],
                    ['image' => 'img/promo.jpg', 'alt' => 'پیشنهاد ویژه محصولات زیبایی'],
                ],
            ],
            [
                'id' => 4, 'title' => 'پیشنهاد هفته', 'cover_image' => 'img/promo.jpg',
                'stories' => [
                    ['image' => 'img/promo.jpg', 'alt' => 'پیشنهادهای ویژه گیسو بیوتی'],
                    ['image' => 'img/stories/perfume.jpg', 'alt' => 'پیشنهادهای عطر گیسو'],
                ],
            ],
        ];
    }

    /** @return array<int, array<string, mixed>> تخفیف‌های نمونه‌ی فعال با پنجره زمانی ۴۸ ساعته */
    public static function deals(): array
    {
        $products = [];
        foreach (self::products() as $product) {
            $products[(int) $product['id']] = $product;
        }

        $startsAt = time() - 3600;
        $endsAt = time() + (48 * 3600);
        $definitions = [
            ['product_id' => 1, 'discount_percent' => 18, 'sort_order' => 1],
            ['product_id' => 8, 'discount_percent' => 20, 'sort_order' => 2],
            ['product_id' => 11, 'discount_percent' => 15, 'sort_order' => 3],
            ['product_id' => 13, 'discount_percent' => 12, 'sort_order' => 4],
        ];
        $deals = [];
        foreach ($definitions as $definition) {
            $product = $products[$definition['product_id']] ?? null;
            if ($product === null || (int) $product['stock'] < 1) {
                continue;
            }
            $deals[] = array_merge($product, [
                'deal_discount_percent' => $definition['discount_percent'],
                'deal_starts_at_ts' => $startsAt,
                'deal_ends_at_ts' => $endsAt,
                'deal_sort_order' => $definition['sort_order'],
            ]);
        }
        return $deals;
    }

    /** @return array<int, array<string, mixed>> */
    public static function banners(): array
    {
        return [
            [
                'id' => 1, 'title' => 'زیبایی تو، امضای تو',
                'subtitle' => 'جدیدترین عطرها و لوازم آرایشی اورجینال با ضمانت اصالت کالا',
                'image' => 'img/hero.jpg', 'link' => '/category/perfume',
                'position' => 'hero', 'sort_order' => 1, 'is_active' => 1,
            ],
            [
                'id' => 2, 'title' => 'تا ۳۰٪ تخفیف اکسسوری زیبایی',
                'subtitle' => 'براش، آینه و کیف آرایشی — فقط تا پایان هفته',
                'image' => 'img/promo.jpg', 'link' => '/category/accessories',
                'position' => 'promo', 'sort_order' => 1, 'is_active' => 1,
            ],
        ];
    }

    /** @return array<string, mixed> */
    public static function settings(): array
    {
        return [
            'shop_name'              => 'گیسو بیوتی',
            'shop_tagline'           => 'فروشگاه آرایشی، بهداشتی، عطر و اکسسوری',
            'shop_phone'             => '۰۶۱-۳۳۳۳۳۳۳۳',
            'shop_mobile'            => '۰۹۱۲۳۴۵۶۷۸۹',
            'shop_email'             => 'info@gisooahvaz.ir',
            'shop_address'           => 'اهواز، خیابان نادری، مجتمع تجاری گیسو، طبقه همکف',
            'shipping_ahvaz_cost'    => 50000,
            'shipping_post_cost'     => 80000,
            'payment_zarinpal'       => false,
            'payment_card_transfer'  => true,
            'sms_enabled'            => false,
            'card_number'            => '۶۰۳۷-۹۹**-****-****',
            'card_owner'             => 'گیسو بیوتی',
            'shop_instagram_url'      => 'https://instagram.com/',
            'support_fab_enabled'     => true,
            'support_phone'           => '',
            'support_whatsapp'        => '',
            'support_instagram_url'   => '',
            'shop_map_url'            => 'https://maps.google.com/?q=Ahvaz',
            'shop_about'              => 'گیسو بیوتی، همراه تو برای انتخاب محصولات زیبایی باکیفیت و خریدی مطمئن.',
        ];
    }
}
