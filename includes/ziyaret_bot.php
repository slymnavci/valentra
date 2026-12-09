<?php
declare(strict_types=1);

/**
 * Bot istekleri ve arama motoru botu doğrulaması (ters DNS).
 *
 * Kendini bot diye tanitan istekler ziyaret sayilmiyor (ziyaret_bot_mu);
 * eskiden hic kaydedilmiyordu. Artik kim oldugu ve hangi sayfaya geldigi
 * gunluk bir dosyaya yaziliyor (onbellek/bot/GG.log, disaridan erisilemez;
 * adres yazilmiyor). Panelde: Ziyaretci raporu > Botlar.
 *
 * Googlebot, Bingbot, YandexBot ve Applebot kendini oyle tanitan her
 * istemciye inanilmiyor: arama motorlarinin yayimladigi yontemle adres
 * denetleniyor. Adresin ters DNS kaydi o motorun alan adiyla bitmeli ve o
 * adin ileri kaydi ayni adresi vermeli. Sonuc:
 *   dogrulandi    - gercekten o arama motoru,
 *   sahte         - kendini oyle tanitan baska bir program,
 *   dogrulanamadi - DNS yanit vermedi, karar verilemedi.
 * Sonuc adresin ozetiyle (adresin kendisi degil) 24 saat, karar
 * verilemediyse 1 saat saklaniyor; DNS her istekte sorulmuyor.
 */

const ZIYARET_BOT_KLASORU = __DIR__ . '/../onbellek/bot';
const ZIYARET_BOT_SAKLAMA_GUN = 90;

/** Ters DNS ile doğrulanan arama motorları ve alan adları. */
const ARAMA_BOTU_ALANLARI = [
    'Googlebot' => ['.googlebot.com', '.google.com', '.googleusercontent.com'],
    'Bingbot'   => ['.search.msn.com'],
    'YandexBot' => ['.yandex.ru', '.yandex.net', '.yandex.com'],
    'Applebot'  => ['.applebot.apple.com'],
];

/** Doğrulama sonucu kodları ve paneldeki adları. */
const BOT_DURUMLARI = [
    'dogrulandi'    => 'Doğrulandı',
    'sahte'         => 'Sahte (adres o arama motorunun değil)',
    'dogrulanamadi' => 'Doğrulanamadı (DNS yanıt vermedi)',
];

/** Paneldeki bot türleri. */
const BOT_TURLERI = [
    'dogrulanmis'   => 'Doğrulanmış arama botu',
    'sahte'         => 'Sahte arama botu',
    'dogrulanamadi' => 'Doğrulanamadı',
    'yz'            => 'Yapay zekâ botları',
    'onizleme'      => 'Bağlantı önizlemeleri',
    'diger'         => 'Diğer botlar ve betikler',
];

/** Tarayıcı kimliğinden botun okunur adı. */
function bot_adi(string $ua): string
{
    if (trim($ua) === '') {
        return 'Tanımsız (tarayıcı bilgisi yok)';
    }

    foreach ([
        'Googlebot'                    => '/Googlebot|Google-InspectionTool|GoogleOther|Storebot-Google|AdsBot-Google|Mediapartners-Google|APIs-Google|FeedFetcher-Google/i',
        'Bingbot'                      => '/bingbot|BingPreview|msnbot|adidxbot/i',
        'YandexBot'                    => '/Yandex/i',
        'Applebot'                     => '/Applebot/i',
        'DuckDuckBot'                  => '/DuckDuck/i',
        'Baidu'                        => '/Baiduspider/i',
        'Facebook / Meta'              => '/facebookexternalhit|facebookcatalog|meta-externalagent|meta-externalfetcher|Facebot/i',
        'WhatsApp önizleme'            => '/WhatsApp/i',
        'Telegram önizleme'            => '/TelegramBot/i',
        'X (Twitter)'                  => '/Twitterbot/i',
        'LinkedIn önizleme'            => '/LinkedInBot/i',
        'Skype / Teams önizleme'       => '/SkypeUriPreview|MicrosoftPreview/i',
        'ChatGPT (OpenAI)'             => '/GPTBot|ChatGPT-User|OAI-SearchBot/i',
        'Claude (Anthropic)'           => '/ClaudeBot|Claude-User|Claude-SearchBot|anthropic/i',
        'Perplexity'                   => '/Perplexity/i',
        'Gemini / Google-Extended'     => '/Google-Extended|Gemini/i',
        'Cohere'                       => '/cohere/i',
        'Ahrefs'                       => '/AhrefsBot/i',
        'Semrush'                      => '/SemrushBot/i',
        'Majestic'                     => '/MJ12bot/i',
        'Bytespider (TikTok)'          => '/Bytespider/i',
        'Amazon'                       => '/Amazonbot/i',
        'Common Crawl'                 => '/CCBot/i',
        'Petal (Huawei)'               => '/PetalBot|petalsearch/i',
        'DotBot (Moz)'                 => '/DotBot/i',
        'Internet Archive'             => '/archive\.org/i',
        'RSS okuyucu'                  => '/feed|rss/i',
        'Betik (curl, python, wget…)'  => '/curl|python|wget|Go-http|okhttp|axios|node-fetch|undici|libwww|guzzle|java\/|ruby|php\/|scrapy|httpclient|postman|insomnia/i',
        'Site izleme'                  => '/monitor|uptime|pingdom|statuscake/i',
        'Lighthouse / PageSpeed'       => '/lighthouse|PageSpeed|gtmetrix/i',
        'Görünmez tarayıcı (headless)' => '/headless|phantomjs|puppeteer|playwright|selenium/i',
    ] as $ad => $desen) {
        if (preg_match($desen, $ua) === 1) {
            return $ad;
        }
    }

    if (preg_match('/([A-Za-z][\w.-]*(?:bot|spider|crawler|crawl))/i', $ua, $m) === 1) {
        return mb_substr($m[1], 0, 40, 'UTF-8');
    }

    return 'Diğer bot';
}

/** Bot adından ve doğrulama sonucundan paneldeki tür. */
function bot_turu(string $ad, string $durum): string
{
    if (isset(ARAMA_BOTU_ALANLARI[$ad])) {
        return match ($durum) {
            'dogrulandi' => 'dogrulanmis',
            'sahte'      => 'sahte',
            default      => 'dogrulanamadi',
        };
    }

    if (in_array($ad, ['ChatGPT (OpenAI)', 'Claude (Anthropic)', 'Perplexity', 'Gemini / Google-Extended', 'Cohere', 'Common Crawl', 'Bytespider (TikTok)', 'Amazon'], true)) {
        return 'yz';
    }

    if (preg_match('/önizleme|^Facebook|^X \(Twitter\)/u', $ad) === 1) {
        return 'onizleme';
    }

    return 'diger';
}

/** Dosyaların durduğu klasör; yoksa açılır. */
function bot_klasoru(): string
{
    if (!is_dir(ZIYARET_BOT_KLASORU)) {
        @mkdir(ZIYARET_BOT_KLASORU, 0775, true);
    }

    return ZIYARET_BOT_KLASORU;
}

/**
 * Adres gerçekten o arama motorunun mu?
 *
 * @return string dogrulandi | sahte | dogrulanamadi
 */
function arama_botu_dogrula(string $bot, string $ip): string
{
    if (!isset(ARAMA_BOTU_ALANLARI[$bot]) || filter_var($ip, FILTER_VALIDATE_IP) === false) {
        return 'sahte';
    }

    $dosya   = bot_klasoru() . '/dogrulama.json';
    $anahtar = substr(hash('sha256', $bot . '|' . $ip . '|' . ziyaret_tuzu()), 0, 20);
    $bellek  = is_file($dosya) ? (json_decode((string) @file_get_contents($dosya), true) ?: []) : [];

    if (isset($bellek[$anahtar]) && (int) $bellek[$anahtar][1] > time()) {
        return (string) $bellek[$anahtar][0];
    }

    $ad    = strtolower((string) @gethostbyaddr($ip));
    // Ters kaydi yok ya da DNS calismiyor: gethostbyaddr adresin kendisini doner.
    $sonuc = $ad === '' || $ad === strtolower($ip) ? 'dogrulanamadi' : 'sahte';

    foreach (ARAMA_BOTU_ALANLARI[$bot] as $alan) {
        if ($sonuc === 'sahte' && str_ends_with($ad, $alan)) {
            $ileri = str_contains($ip, ':')
                ? array_column(@dns_get_record($ad, DNS_AAAA) ?: [], 'ipv6')
                : (@gethostbynamel($ad) ?: []);
            $sade  = static fn (string $x): string => (string) (@inet_ntop((string) @inet_pton($x)) ?: $x);
            $sonuc = in_array($sade($ip), array_map($sade, $ileri), true)
                ? 'dogrulandi'
                : ($ileri === [] ? 'dogrulanamadi' : 'sahte');
            break;
        }
    }

    $bellek = array_filter($bellek, static fn ($v): bool => is_array($v) && (int) ($v[1] ?? 0) > time());
    $bellek[$anahtar] = [$sonuc, time() + ($sonuc === 'dogrulanamadi' ? 3600 : 86400)];
    @file_put_contents($dosya, json_encode($bellek), LOCK_EX);

    return $sonuc;
}

/**
 * Bot isteğini günlüğe yazar: saat, ad, doğrulama, adres yolu.
 * Adres (IP) yazılmaz. Sayfayı asla bozmaz.
 */
function bot_kaydet(): void
{
    try {
        $ad    = bot_adi((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''));
        $durum = isset(ARAMA_BOTU_ALANLARI[$ad]) ? arama_botu_dogrula($ad, ziyaret_adresi()) : '';
        $yol   = mb_substr((string) ($_SERVER['REQUEST_URI'] ?? '/'), 0, 200, 'UTF-8');
        $temiz = static fn (string $s): string => str_replace(["\t", "\n", "\r"], ' ', $s);

        @file_put_contents(
            bot_klasoru() . '/' . date('Y-m-d') . '.log',
            date('H:i:s') . "\t" . $temiz($ad) . "\t" . $durum . "\t" . $temiz($yol) . "\n",
            FILE_APPEND | LOCK_EX
        );

        // Eski gunler: yaklasik yuzde birlik ihtimalle temizlenir.
        if (random_int(1, 100) === 1) {
            $sinir = date('Y-m-d', strtotime('-' . ZIYARET_BOT_SAKLAMA_GUN . ' days'));

            foreach (glob(bot_klasoru() . '/*.log') ?: [] as $f) {
                if (basename($f, '.log') < $sinir) {
                    @unlink($f);
                }
            }
        }
    } catch (Throwable $e) {
        // Sessizce gec.
    }
}

/**
 * Aralıktaki bot istekleri.
 *
 * @return array{toplam:int, turler:array<string,int>, botlar:list<array{ad:string,tur:string,istek:int,durumlar:array<string,int>,son:string}>, sayfalar:list<array{yol:string,istek:int}>, gunler:array<string,int>}
 */
function bot_ozeti(string $bas, string $bit): array
{
    $sonuc = ['toplam' => 0, 'turler' => array_fill_keys(array_keys(BOT_TURLERI), 0), 'botlar' => [], 'sayfalar' => [], 'gunler' => []];
    $botlar = [];
    $sayfalar = [];
    $gun = new DateTimeImmutable($bas);
    $son = new DateTimeImmutable($bit);

    for (; $gun <= $son; $gun = $gun->modify('+1 day')) {
        $g = $gun->format('Y-m-d');
        $dosya = ZIYARET_BOT_KLASORU . '/' . $g . '.log';
        $sonuc['gunler'][$g] = 0;

        if (!is_file($dosya) || ($tutamac = @fopen($dosya, 'rb')) === false) {
            continue;
        }

        while (($satir = fgets($tutamac)) !== false) {
            $p = explode("\t", rtrim($satir, "\n"));

            if (count($p) < 4) {
                continue;
            }

            [$saat, $ad, $durum, $yol] = $p;
            $tur = bot_turu($ad, $durum);
            $sonuc['toplam']++;
            $sonuc['gunler'][$g]++;
            $sonuc['turler'][$tur]++;

            $botlar[$ad] ??= ['ad' => $ad, 'tur' => $tur, 'istek' => 0, 'durumlar' => [], 'son' => ''];
            $botlar[$ad]['istek']++;
            $botlar[$ad]['son'] = $g . ' ' . $saat;

            if ($durum !== '') {
                $botlar[$ad]['durumlar'][$durum] = ($botlar[$ad]['durumlar'][$durum] ?? 0) + 1;
            }

            // Hangi sayfalari tariyorlar: yalnizca dogrulanmis arama botlari.
            if ($tur === 'dogrulanmis') {
                $sayfalar[$yol] = ($sayfalar[$yol] ?? 0) + 1;
            }
        }

        fclose($tutamac);
    }

    usort($botlar, static fn (array $x, array $y): int => $y['istek'] <=> $x['istek']);
    arsort($sayfalar);
    $sonuc['botlar'] = array_values($botlar);

    foreach (array_slice($sayfalar, 0, 30, true) as $yol => $n) {
        $sonuc['sayfalar'][] = ['yol' => (string) $yol, 'istek' => $n];
    }

    return $sonuc;
}
