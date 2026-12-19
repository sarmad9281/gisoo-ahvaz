<?php
declare(strict_types=1);
require dirname(__DIR__, 2) . '/src/models/ProductVariant.php';
$ref = new ReflectionClass(ProductVariant::class);
$method = $ref->getMethod('emptySummary');
$method->setAccessible(true);
$summary = $method->invoke(null);
if (!is_array($summary) || ($summary['default_variant_id'] ?? 1) !== 0 || ($summary['has_variants'] ?? true) !== false) {
    throw new RuntimeException('Empty card summary must have no default variant.');
}
if (($summary['default_stock'] ?? 1) !== 0) {
    throw new RuntimeException('Empty card summary default stock must be 0.');
}
echo "PASS: variant default card summary keys.\n";
