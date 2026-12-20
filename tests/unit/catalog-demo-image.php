<?php
declare(strict_types=1);
require dirname(__DIR__, 2) . '/src/helpers.php';
function checkDemo(bool $condition, string $message): void { if (!$condition) throw new RuntimeException($message); }
function config(string $key, mixed $default = null): mixed { return $default; }
foreach (['ormus', 'cyspersa', 'revival'] as $folder) checkDemo(!is_dir(dirname(__DIR__, 2).'/public/assets/img/'.$folder), 'Legacy catalog directory must not be tracked.');
foreach (['ormus', 'cyspersa', 'revival'] as $folder) {
    checkDemo(str_starts_with(asset('uploads/catalog/'.$folder.'/item-1.jpg'), '/uploads/catalog/'.$folder.'/item-1.jpg'), 'Catalog uploads must use the stable upload URL.');
}
foreach (['uploads/catalog/ormus/../bad.jpg', 'uploads/catalog/revival/a..b.jpg', 'uploads/catalog/unknown/name.jpg'] as $bad) {
    checkDemo(str_starts_with(asset($bad), '/assets/icons/3d/sparkle.svg'), 'Invalid catalog upload path must be rejected.');
}

$cases = [
    ['perfume','ادکلن','p-perfume.jpg'], ['skincare','سرم پوست','p-serum.jpg'],
    ['skincare','کرم','p-cream.jpg'], ['haircare','شامپو','p-shampoo.jpg'],
    ['haircare','روغن','p-serum.jpg'], ['makeup','رژ لب','p-lipstick.jpg'],
    ['makeup','کرم','p-cream.jpg'], ['accessories','کیف','cat-accessories.jpg'], ['unknown','محصول','p-cream.jpg'],
];
foreach ($cases as [$category,$name,$file]) {
    $product = ['category_slug'=>$category,'name'=>$name];
    checkDemo(catalog_demo_image(null, $product) === 'img/catalog/'.$file, 'Incorrect default for '.$category.'/'.$name);
    checkDemo(catalog_demo_image('', $product) === 'img/catalog/'.$file, 'Incorrect empty default.');
    checkDemo(catalog_demo_image('icons/3d/sparkle.svg', $product) === 'icons/3d/sparkle.svg', 'Sparkle must remain unchanged.');
    $upload = 'uploads/products/' . str_repeat('a', 64) . '.jpg';
    checkDemo(catalog_demo_image($upload, $product) === $upload, 'Managed image must be preserved.');
    checkDemo(catalog_demo_image('img/custom.jpg', $product) === 'img/custom.jpg', 'Custom image must be preserved.');
}
checkDemo(catalog_demo_image('icons/3d/skincare.svg', ['category_slug'=>'skincare','name'=>'سرم']) === 'img/catalog/p-serum.jpg', 'Category placeholder must use demo art.');
foreach (['perfume','skincare','haircare','makeup','accessories'] as $slug) {
    checkDemo(catalog_category_image('icons/3d/'.$slug.'.svg', $slug) === 'img/catalog/cat-'.$slug.'.jpg', 'Category icon fallback failed.');
    checkDemo(catalog_category_image('', $slug) === 'img/catalog/cat-'.$slug.'.jpg', 'Empty category fallback failed.');
    checkDemo(catalog_category_image('img/custom.jpg', $slug) === 'img/custom.jpg', 'Category custom image changed.');
}
checkDemo(catalog_category_image('icons/3d/sparkle.svg', 'unknown') === 'icons/3d/sparkle.svg', 'Unknown category should retain placeholder.');
checkDemo(catalog_category_image(null, '../../perfume') === 'icons/3d/sparkle.svg', 'Unknown category must not construct paths.');
echo "PASS: catalog demo fallback and custom image preservation.\n";
