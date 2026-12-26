<?php
/** Approved source bytes and passive SVGs; no runtime upload permission changes. */
$root = dirname(__DIR__);
function brand_check(bool $ok, string $reason): void {
    if (!$ok) throw new RuntimeException($reason);
}
$assets = [
    'wp-content/themes/linka-nko/assets/linka-logo.svg' => ['fa324fcb08618bc763e717bd92d5ffdb24147968e67cff750cce42777a32d2a9', 1364, 443],
    'wp-content/mu-plugins/linka-newyear/assets/partners/sovcombank.svg' => ['9f8670ef1e36aa14ce52c9a94ee79d17c769d77782b059b1d4c93efa8fec1885', 553, 84],
    'wp-content/mu-plugins/linka-newyear/assets/partners/sovcombank.png' => ['9e0f6db0bbfaea09c02fbb8b2a84e50b4e19cad01bd63a9bef610e7d9fc95e7d', 553, 84],
    'wp-content/mu-plugins/linka-newyear/assets/partners/fastprint.png' => ['f1311d3bcc4da595bf322aba73f28f9240f8577049d61055777d5acd80739c03', 1268, 1241],
    'wp-content/mu-plugins/linka-newyear/assets/partners/my-cook.png' => ['dc484d67d879e35a5159d6fe2d29127018fe04d4a300afcebab194812855f57f', 1492, 518],
];
foreach ($assets as $file => [$hash, $width, $height]) {
    brand_check(hash_file('sha256', "$root/$file") === $hash, "Approved logo changed: $file");
    if (!str_ends_with($file, '.svg')) {
        $size = getimagesize("$root/$file");
        brand_check($size && $size[0] === $width && $size[1] === $height && $size['mime'] === 'image/png', 'PNG dimensions or MIME changed.');
        continue;
    }
    $svg = file_get_contents("$root/$file");
    brand_check(!preg_match('/<!DOCTYPE|<!ENTITY/i', $svg), 'External XML declarations are forbidden.');
    $doc = new DOMDocument();
    brand_check($doc->loadXML($svg, LIBXML_NONET), 'Invalid SVG.');
    brand_check($doc->documentElement->getAttribute('width') === (string) $width
        && $doc->documentElement->getAttribute('height') === (string) $height, 'SVG dimensions changed.');
    $ids = [];
    foreach ($doc->getElementsByTagName('*') as $element) {
        brand_check(in_array($element->localName, ['svg', 'title', 'g', 'path', 'defs', 'clipPath', 'rect'], true), 'Active SVG element.');
        if ($element->hasAttribute('id')) $ids[] = $element->getAttribute('id');
    }
    foreach ($doc->getElementsByTagName('*') as $element) {
        foreach ($element->attributes as $attribute) {
            brand_check(!str_starts_with(strtolower($attribute->localName), 'on') && strtolower($attribute->localName) !== 'href', 'Active SVG attribute.');
            if (stripos($attribute->value, 'url(') !== false) {
                brand_check(preg_match('/^url\(#([a-zA-Z_][a-zA-Z0-9_.:-]*)\)$/D', $attribute->value, $match)
                    && in_array($match[1], $ids, true), 'Only verified local SVG references are allowed.');
            }
        }
    }
}
foreach (['header.php', 'footer.php'] as $file) {
    brand_check(str_contains(file_get_contents("$root/wp-content/themes/linka-nko/$file"), 'linka-logo.svg'), "Brand image is missing: $file");
}
brand_check(substr_count(file_get_contents("$root/wp-content/mu-plugins/linka-newyear/landing.php"), 'linka-logo.svg') === 2, 'Both newyear brand links must use the image.');
echo "Approved logos and passive SVG checks passed.\n";
