-- Gisoo Beauty sample catalog, storefront settings, story highlights, and timed homepage deals.
SET NAMES utf8mb4;

INSERT INTO `categories` (`id`,`parent_id`,`name`,`slug`,`description`,`image`,`sort_order`,`is_active`) VALUES
(1,NULL,'عطر و ادکلن','perfume','عطرهای اورجینال زنانه و مردانه از برندهای روز دنیا','icons/3d/perfume.svg',1,1),
(2,NULL,'مراقبت پوست','skincare','سرم، کرم، ضدآفتاب و محصولات مراقبت تخصصی پوست','icons/3d/skincare.svg',2,1),
(3,NULL,'مراقبت مو','haircare','شامپو، ماسک، روغن و محصولات ترمیم و تقویت مو','icons/3d/haircare.svg',3,1),
(4,NULL,'آرایش صورت','makeup','رژ لب، کرم پودر، سایه و لوازم آرایش حرفه‌ای','icons/3d/makeup.svg',4,1),
(5,NULL,'اکسسوری زیبایی','accessories','براش، آینه، کیف آرایشی و اکسسوری‌های کاربردی','icons/3d/accessories.svg',5,1)
ON DUPLICATE KEY UPDATE `name`=VALUES(`name`),`description`=VALUES(`description`),`image`=VALUES(`image`),`sort_order`=VALUES(`sort_order`),`is_active`=VALUES(`is_active`);

INSERT INTO `products` (`id`,`category_id`,`name`,`slug`,`sku`,`description`,`short_description`,`price_toman`,`sale_price_toman`,`stock`,`brand`,`is_active`,`is_featured`,`created_at`) VALUES
(1,1,'ادکلن زنانه لانکوم لا وی است بل','lancome-la-vie-est-belle','PRF-001','ادکلن زنانه لانکوم لا وی است بل با رایحه‌ای شیرین، گلی و ماندگار؛ انتخابی شیک برای استفاده روزانه و مهمانی. اورجینال با ضمانت اصالت کالا.','عطر شیرین و گلی با نت‌های زنبق، یاس و وانیل — حجم ۵۰ میل',4850000,3990000,8,'لانکوم',1,1,'2026-11-20 10:00:00'),
(2,1,'عطر مردانه دیور ساواج','dior-sauvage','PRF-002','دیور ساواج یکی از پرفروش‌ترین عطرهای مردانه دنیاست؛ رایحه‌ای تازه، تند و ماندگار با پخش بوی عالی. اورجینال با ضمانت اصالت کالا.','عطر خنک و تند با نت‌های ترنج و فلفل سیچوان — حجم ۱۰۰ میل',6200000,NULL,5,'دیور',1,1,'2026-11-15 10:00:00'),
(3,1,'ادکلن شنل کوکو مادموزیل','chanel-coco-mademoiselle','PRF-003','کوکو مادموزیل از شنل، عطری زنانه، شیک و ماندگار با ترکیبی از مرکبات، رز و وانیل است. اورجینال با ضمانت اصالت کالا.','عطر کلاسیک و شیک با نت‌های مرکبات، رز و پچولی — حجم ۵۰ میل',5400000,4790000,3,'شنل',1,0,'2026-10-28 10:00:00'),
(4,2,'سرم ویتامین C لاروش پوزای','la-roche-posay-vitamin-c-serum','SKN-001','سرم ویتامین C لاروش پوزای با فرمولاسیون تخصصی، به روشن شدن پوست، کاهش لک و افزایش شفافیت کمک می‌کند. مناسب انواع پوست.','سرم روشن‌کننده و ضدلک با ویتامین C خالص — حجم ۳۰ میل',1850000,NULL,12,'لاروش پوزای',1,1,'2026-12-01 10:00:00'),
(5,2,'کرم مرطوب‌کننده نئودرم','neuderm-moisturizing-cream','SKN-002','کرم مرطوب‌کننده نئودرم با بافت سبک و جذب سریع، رطوبت پوست را تا ۴۸ ساعت حفظ می‌کند. بدون چربی و مناسب استفاده روزانه.','کرم مرطوب‌کننده عمیق با آبرسانی ۴۸ ساعته — حجم ۵۰ میل',420000,336000,25,'نئودرم',1,0,'2026-11-10 10:00:00'),
(6,2,'ضدآفتاب بیودرما SPF50','bioderma-sunscreen-spf50','SKN-003','ضدآفتاب بیودرما با SPF50 و بافت فاقد چربی، محافظت کامل در برابر اشعه‌های UVA و UVB بدون ایجاد حس چربی روی پوست.','ضدآفتاب فاقد چربی با محافظت بالا — حجم ۴۰ میل',980000,NULL,18,'بیودرما',1,1,'2026-11-25 10:00:00'),
(7,3,'شامپو بدون سولفات لورآل','loreal-sulfate-free-shampoo','HAR-001','شامپو بدون سولفات لورآل با فرمول ملایم، موهای رنگ‌شده و آسیب‌دیده را بدون خشکی تمیز می‌کند و ماندگاری رنگ را افزایش می‌دهد.','شامپو فاقد سولفات و پارابن برای موهای رنگ‌شده — حجم ۴۰۰ میل',385000,NULL,30,'لورآل',1,0,'2026-11-05 10:00:00'),
(8,3,'روغن آرگان مراکشی گارنیر','garnier-argan-oil','HAR-002','روغن آرگان مراکشی گارنیر با جذب سریع و بدون چربی، موها را نرم، براق و خوش‌بو می‌کند. قابل استفاده روی موی خشک و مرطوب.','روغن آرگان خالص برای نرمی و درخشش مو — حجم ۱۰۰ میل',690000,552000,14,'گارنیر',1,1,'2026-12-05 10:00:00'),
(9,3,'ماسک مو کراتینه لورآل','loreal-keratin-hair-mask','HAR-003','ماسک مو کراتینه لورآل با کراتین گیاهی، ساختار مو را بازسازی کرده و نرمی و استحکام آن را باز می‌گرداند.','ماسک ترمیم‌کننده کراتینه برای موهای آسیب‌دیده — حجم ۳۰۰ میل',540000,NULL,9,'لورآل',1,0,'2026-10-20 10:00:00'),
(10,4,'رژ لب مات مک','mac-matte-lipstick','MKP-001','رژ لب مات مک با رنگ‌دهی غنی و ماندگاری طولانی، بدون خشک کردن لب‌ها. اورجینال با ضمانت اصالت کالا.','رژ لب مات با ماندگاری بالا و رنگ‌دهی قوی — ۳/۵ گرم',1250000,NULL,20,'مک',1,1,'2026-11-28 10:00:00'),
(11,4,'کرم پودر میبلین فیت می','maybelline-fit-me-foundation','MKP-002','کرم پودر میبلین فیت می با پوشش یکدست و مات، برای پوست‌های چرب و مختلط ایده‌آل است و در طیف رنگی متنوع عرضه می‌شود.','کرم پودر مات با پوشش متوسط تا کامل — حجم ۳۰ میل',720000,612000,16,'میبلین',1,0,'2026-11-12 10:00:00'),
(12,4,'پالت سایه چشم هدی بیوتی','huda-beauty-eyeshadow-palette','MKP-003','پالت سایه چشم هدی بیوتی با ۱۸ رنگ مات و شاین، پیگمنت بسیار بالا و ترکیب‌پذیری عالی برای آرایش‌های روزانه و مجلسی.','پالت ۱۸ رنگ مات و شاین با پیگمنت بالا',2400000,NULL,7,'هدی بیوتی',1,1,'2026-12-08 10:00:00'),
(13,5,'ست براش آرایشی ۱۲ تکه','makeup-brush-set-12','ACC-001','ست براش آرایشی ۱۲ تکه گیسو با موی مصنوعی فوق‌العاده نرم و دسته‌های ارگونومیک؛ شامل براش‌های صورت، چشم و لب به همراه کیف نگهداری شیک.','ست براش حرفه‌ای با موی مصنوعی نرم و کیف نگهداری',850000,NULL,22,'گیسو',1,1,'2026-12-02 10:00:00'),
(14,5,'آینه جیبی دوطرفه','double-sided-pocket-mirror','ACC-002','آینه جیبی دوطرفه گیسو با یک سمت معمولی و یک سمت بزرگنمایی ۲ برابر؛ سبک، مقاوم و مناسب کیف دستی.','آینه جیبی با بزرگنمایی دوطرفه و قاب صورتی براق',290000,232000,0,'گیسو',1,0,'2026-10-15 10:00:00'),
(15,5,'کیف آرایشی چرمی','leather-makeup-bag','ACC-003','کیف آرایشی چرمی گیسو با زیپ طلایی، آستر داخلی ضدلک و فضای کافی برای لوازم آرایش روزانه؛ هدیه‌ای شیک و کاربردی.','کیف آرایشی چرم مصنوعی با زیپ طلایی و آستر داخلی',640000,NULL,11,'گیسو',1,0,'2026-11-18 10:00:00')
ON DUPLICATE KEY UPDATE `category_id`=VALUES(`category_id`),`name`=VALUES(`name`),`description`=VALUES(`description`),`short_description`=VALUES(`short_description`),`price_toman`=VALUES(`price_toman`),`sale_price_toman`=VALUES(`sale_price_toman`),`stock`=VALUES(`stock`),`brand`=VALUES(`brand`),`is_active`=VALUES(`is_active`),`is_featured`=VALUES(`is_featured`);

INSERT INTO `product_images` (`product_id`,`path`,`alt`,`sort_order`) VALUES
(1,'icons/3d/perfume.svg','ادکلن زنانه لانکوم لا وی است بل',1),(2,'icons/3d/perfume.svg','عطر مردانه دیور ساواج',1),(3,'icons/3d/perfume.svg','ادکلن شنل کوکو مادموزیل',1),
(4,'icons/3d/skincare.svg','سرم ویتامین C لاروش پوزای',1),(5,'icons/3d/skincare.svg','کرم مرطوب‌کننده نئودرم',1),(6,'icons/3d/skincare.svg','ضدآفتاب بیودرما',1),
(7,'icons/3d/haircare.svg','شامپو بدون سولفات لورآل',1),(8,'icons/3d/haircare.svg','روغن آرگان گارنیر',1),(9,'icons/3d/haircare.svg','ماسک مو کراتینه لورآل',1),
(10,'icons/3d/makeup.svg','رژ لب مات مک',1),(11,'icons/3d/makeup.svg','کرم پودر میبلین',1),(12,'icons/3d/makeup.svg','پالت سایه هدی بیوتی',1),
(13,'icons/3d/accessories.svg','ست براش آرایشی',1),(14,'icons/3d/accessories.svg','آینه جیبی دوطرفه',1),(15,'icons/3d/accessories.svg','کیف آرایشی چرمی',1)
ON DUPLICATE KEY UPDATE `alt`=VALUES(`alt`),`sort_order`=VALUES(`sort_order`);

INSERT INTO `banners` (`id`,`title`,`subtitle`,`image`,`link`,`position`,`sort_order`,`is_active`) VALUES
(1,'زیبایی تو، امضای تو','جدیدترین عطرها و لوازم آرایشی اورجینال با ضمانت اصالت کالا','img/hero.jpg','/category/perfume','hero',1,1),
(2,'تا ۳۰٪ تخفیف اکسسوری زیبایی','براش، آینه و کیف آرایشی — فقط تا پایان هفته','img/promo.jpg','/category/accessories','promo',1,1)
ON DUPLICATE KEY UPDATE `title`=VALUES(`title`),`subtitle`=VALUES(`subtitle`),`image`=VALUES(`image`),`link`=VALUES(`link`),`position`=VALUES(`position`),`sort_order`=VALUES(`sort_order`),`is_active`=VALUES(`is_active`);

INSERT INTO `homepage_highlights` (`id`,`title`,`cover_image`,`sort_order`,`is_active`) VALUES
(1,'روتین پوست','img/stories/skincare.jpg',1,1),
(2,'دنیای عطر','img/stories/perfume.jpg',2,1),
(3,'آرایش گیسو','img/stories/makeup.jpg',3,1),
(4,'پیشنهاد هفته','img/promo.jpg',4,1)
ON DUPLICATE KEY UPDATE `title`=VALUES(`title`),`cover_image`=VALUES(`cover_image`),`sort_order`=VALUES(`sort_order`),`is_active`=VALUES(`is_active`);

INSERT INTO `homepage_stories` (`highlight_id`,`image_path`,`alt_text`,`sort_order`,`is_active`) VALUES
(1,'img/stories/skincare.jpg','محصولات مراقبت پوست گیسو',1,1),
(1,'img/hero.jpg','پیشنهادهای مراقبت و زیبایی',2,1),
(2,'img/stories/perfume.jpg','عطر و گل‌های رز',1,1),
(2,'img/promo.jpg','پیشنهادهای ویژه عطر',2,1),
(3,'img/stories/makeup.jpg','لوازم آرایش گیسو',1,1),
(3,'img/stories/skincare.jpg','درخشش و مراقبت روزانه',2,1),
(4,'img/promo.jpg','پیشنهادهای ویژه گیسو بیوتی',1,1),
(4,'img/stories/perfume.jpg','پیشنهادهای عطر گیسو',2,1)
ON DUPLICATE KEY UPDATE `alt_text`=VALUES(`alt_text`),`sort_order`=VALUES(`sort_order`),`is_active`=VALUES(`is_active`);

INSERT INTO `homepage_deals` (`product_id`,`discount_percent`,`starts_at`,`ends_at`,`sort_order`,`is_active`) VALUES
(1,18,DATE_SUB(CURRENT_TIMESTAMP, INTERVAL 2 HOUR),DATE_ADD(CURRENT_TIMESTAMP, INTERVAL 48 HOUR),1,1),
(8,20,DATE_SUB(CURRENT_TIMESTAMP, INTERVAL 2 HOUR),DATE_ADD(CURRENT_TIMESTAMP, INTERVAL 48 HOUR),2,1),
(11,15,DATE_SUB(CURRENT_TIMESTAMP, INTERVAL 2 HOUR),DATE_ADD(CURRENT_TIMESTAMP, INTERVAL 48 HOUR),3,1),
(13,12,DATE_SUB(CURRENT_TIMESTAMP, INTERVAL 2 HOUR),DATE_ADD(CURRENT_TIMESTAMP, INTERVAL 48 HOUR),4,1)
ON DUPLICATE KEY UPDATE `discount_percent`=VALUES(`discount_percent`),`starts_at`=VALUES(`starts_at`),`ends_at`=VALUES(`ends_at`),`sort_order`=VALUES(`sort_order`),`is_active`=VALUES(`is_active`);

INSERT INTO `settings` (`key`,`value_json`) VALUES
('shop_name','"گیسو بیوتی"'),
('shop_tagline','"فروشگاه آرایشی، بهداشتی، عطر و اکسسوری"'),
('shop_phone','"۰۶۱-۳۳۳۳۳۳۳۳"'),
('shop_mobile','"۰۹۱۲۳۴۵۶۷۸۹"'),
('shop_email','"info@gisooahvaz.ir"'),
('shop_address','"اهواز، خیابان نادری، مجتمع تجاری گیسو، طبقه همکف"'),
('shipping_ahvaz_cost','50000'),
('shipping_post_cost','80000'),
('shipping_ahvaz_method','"snapp_courier_same_day_or_24h"'),
('shipping_nationwide_method','"post"'),
('payment_zarinpal','false'),
('payment_card_transfer','true'),
('sms_enabled','false'),
('card_number','"۶۰۳۷-۹۹**-****-****"'),
('card_owner','"گیسو بیوتی"'),
('shop_instagram_url','"https://instagram.com/"'),
('shop_map_url','"https://maps.google.com/?q=Ahvaz"'),
('shop_about','"گیسو بیوتی، همراه تو برای انتخاب محصولات زیبایی باکیفیت و خریدی مطمئن."')
ON DUPLICATE KEY UPDATE `value_json`=VALUES(`value_json`);
