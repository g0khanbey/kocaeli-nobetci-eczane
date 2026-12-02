<?php

header('Access-Control-Allow-Origin: *');
header('Content-Type: application/json; charset=UTF-8');

function temizle($text) {
    $text = trim($text);
    $text = str_replace(
        ['ç', 'ğ', 'ı', 'ö', 'ş', 'ü', 'Ç', 'Ğ', 'İ', 'Ö', 'Ş', 'Ü'],
        ['c', 'g', 'i', 'o', 's', 'u', 'c', 'g', 'i', 'o', 's', 'u'],
        $text
    );
    $text = strtolower($text);
    $text = preg_replace('/\s+/', '-', $text);

    return preg_replace('/[^a-z0-9-]/', '', $text);
}

function getNobetciEczaneler($semt) {
    $semtUrl = temizle($semt);

    if ($semtUrl === '') {
        return ['error' => 'Geçerli bir ilçe adı girin.'];
    }

    $cacheKey = 'kocaeli-nobetci-eczane:' . $semtUrl;
    $cacheEnabled = function_exists('apcu_enabled') && apcu_enabled();

    if ($cacheEnabled) {
        $cacheHit = false;
        $cached = apcu_fetch($cacheKey, $cacheHit);

        if ($cacheHit) {
            return $cached;
        }
    }

    $url = 'https://www.eczaneler.gen.tr/nobetci-kocaeli-' . $semtUrl;
    $ch = curl_init();

    curl_setopt_array($ch, [
        CURLOPT_URL => $url,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_USERAGENT => 'Mozilla/5.0',
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT => 10,
        CURLOPT_FAILONERROR => true,
    ]);

    $html = curl_exec($ch);
    curl_close($ch);

    if ($html === false || trim($html) === '') {
        return ['error' => 'Sayfa çekilemedi.'];
    }

    $previousLibxmlSetting = libxml_use_internal_errors(true);
    $dom = new DOMDocument();
    $loaded = $dom->loadHTML('<?xml encoding="UTF-8"?>' . $html);
    libxml_clear_errors();
    libxml_use_internal_errors($previousLibxmlSetting);

    if (!$loaded) {
        return ['error' => 'Eczane sayfası okunamadı.'];
    }

    $xpath = new DOMXPath($dom);
    $rows = $xpath->query('//*[@id="nav-bugun"]//tr');
    $eczaneler = [];

    foreach ($rows as $row) {
        $isimNode = $xpath->query(
            './/div[contains(@class, "col-lg-3")]/a/span',
            $row
        );
        $adresNode = $xpath->query(
            './/div[contains(@class, "col-lg-6")]',
            $row
        );
        $telefonNode = $xpath->query(
            './/div[contains(@class, "col-lg-3") and contains(@class, "py-lg-2")]',
            $row
        );

        if ($isimNode->length > 0 && $adresNode->length > 0 && $telefonNode->length > 0) {
            $eczaneler[] = [
                'isim' => trim($isimNode->item(0)->textContent),
                'adres' => trim(preg_replace('/\s+/', ' ', $adresNode->item(0)->textContent)),
                'telefon' => trim($telefonNode->item(0)->textContent),
            ];
        }
    }

    if ($cacheEnabled && $eczaneler !== []) {
        apcu_store($cacheKey, $eczaneler, 300);
    }

    return $eczaneler;
}

$semt = $_GET['semt'] ?? null;

if (!is_string($semt) || trim($semt) === '') {
    $veri = ['error' => 'Semt parametresi eksik.'];
} else {
    $veri = getNobetciEczaneler($semt);
}

echo json_encode(
    $veri,
    JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_INVALID_UTF8_SUBSTITUTE
);
