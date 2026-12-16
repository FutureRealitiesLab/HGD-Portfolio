<?php
/*
 * Portfolio ohne CMS
 * ------------------
 * Werke:   Bilder und je eine gleichnamige .txt-Datei in den Ordner "werke" legen.
 * Seiten:  Vita, Ausstellungen und Links stehen als einfache Textdateien im Ordner "texte".
 * Mehr dazu in README.md
 *
 * Benötigt PHP 8.0 oder neuer (mit GD für die Vorschaubilder).
 */

// ---------- Einstellungen: hier anpassen ----------
$titel           = 'Hans Georg Dornhege';
$untertitel      = 'Malerei · Zeichnung · Skulptur';
$zeigeUntertitel = false;                        // false = Untertitel ausblenden (Text bleibt hier stehen)
$werkeTitel      = 'Werke (Auswahl)';            // Überschrift über den Bildern; leer lassen = keine Überschrift
$copyright       = 'Pablo Dornhege';              // Name in der Fußzeile: © Jahr Name (leer = Titel von oben)
$email           = 'webmaster@dornhege.com';      // z. B. 'pablo@dornhege.com'
$ordner          = 'werke';                       // Ordner mit Bildern und Textdateien zu den Werken
$texte           = 'texte';                      // Ordner mit vita.txt, ausstellungen.txt und links.txt

// ---------- Ab hier muss nichts geändert werden ----------
// Nur verschlüsselt ausliefern (ausgenommen beim Ausprobieren auf dem eigenen Rechner)
$host = strtolower((string)preg_replace('/:\d+$/', '', $_SERVER['HTTP_HOST'] ?? ''));
if ($host !== '' && !in_array($host, ['localhost', '127.0.0.1', '[::1]'], true)
    && (empty($_SERVER['HTTPS']) || $_SERVER['HTTPS'] === 'off')
    && ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') !== 'https' && ($_SERVER['SERVER_PORT'] ?? '') !== '443') {
    header('Location: https://' . $host . ($_SERVER['REQUEST_URI'] ?? '/'), true, 301);
    exit;
}
const BILD_ENDUNGEN = ['jpg', 'jpeg', 'png', 'webp', 'gif'];
const GROESSEN      = ['k' => 450, 't' => 800, 'l' => 2200]; // längste Seite in Pixel: kleine Vorschau / Vorschau / Großansicht
const SEITEN        = [                          // Adresse => [Name im Menü, Datei, Art]
    'vita'          => ['Vita', 'vita.txt', 'zeitleiste'],
    'ausstellungen' => ['Ausstellungen', 'ausstellungen.txt', 'zeitleiste'],
    'links'         => ['Links', 'links.txt', 'links'],
];
const FELD_ALIAS    = [
    'title' => 'titel', 'name' => 'titel',
    'year' => 'jahr', 'datum' => 'jahr', 'entstehungsjahr' => 'jahr',
    'maße' => 'masse', 'masse' => 'masse', 'größe' => 'masse', 'groesse' => 'masse',
    'format' => 'masse', 'abmessungen' => 'masse', 'maß' => 'masse',
    'technik' => 'technik', 'material' => 'technik', 'medium' => 'technik',
    'beschreibung' => 'text', 'text' => 'text', 'notiz' => 'text', 'anmerkung' => 'text',
];

function h(string $s): string
{
    return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Text mit Links der Form [Text](https://adresse), sonst alles maskiert. */
function inline(string $s): string
{
    return preg_replace_callback(
        '/\[([^\]]+)\]\((https?:\/\/[^)\s]+)\)/u',
        fn($m) => '<a href="' . $m[2] . '" target="_blank" rel="noopener noreferrer">' . $m[1] . '</a>',
        h($s)
    );
}

function ist_bild(string $datei): bool
{
    return in_array(strtolower(pathinfo($datei, PATHINFO_EXTENSION)), BILD_ENDUNGEN, true);
}

/** "01_Abendlicht_am_See" wird zu "Abendlicht am See" */
function schoen(string $name): string
{
    $name = preg_replace('/^\d{1,3}[\s._-]+/', '', $name);
    return trim(str_replace('_', ' ', $name));
}

/** Liest eine Textdatei als UTF-8 (auch wenn sie aus dem Windows-Editor stammt). */
function lade_text(string $datei): string
{
    $inhalt = (string)file_get_contents($datei);
    $inhalt = preg_replace('/^\xEF\xBB\xBF/', '', $inhalt);
    if (!mb_check_encoding($inhalt, 'UTF-8')) {
        $inhalt = mb_convert_encoding($inhalt, 'UTF-8', 'Windows-1252');
    }
    return $inhalt;
}

/** Zeilen einer Seiten-Textdatei ohne Leerzeilen und ohne //-Notizen. */
function lese_zeilen(string $datei): array
{
    if (!is_file($datei)) {
        return [];
    }
    $out = [];
    foreach (preg_split('/\R/u', lade_text($datei)) as $z) {
        $z = trim($z);
        if ($z !== '' && !str_starts_with($z, '//')) {
            $out[] = $z;
        }
    }
    return $out;
}

/** Vita / Ausstellungen: "# Überschrift", "Jahr: Text" oder freier Absatz. */
function parse_zeitleiste(array $zeilen): array
{
    $out = [];
    foreach ($zeilen as $z) {
        if (preg_match('/^#+\s*(.+)$/u', $z, $m)) {
            $out[] = ['t' => 'h', 'text' => $m[1]];
        } elseif (preg_match('/^([^:]{1,25}?)\s*:\s+(.+)$/u', $z, $m) && preg_match('/\d/', $m[1])) {
            $out[] = ['t' => 'zeile', 'jahr' => $m[1], 'text' => $m[2]];
        } else {
            $out[] = ['t' => 'p', 'text' => $z];
        }
    }
    return $out;
}

/** Links: "Titel | Adresse | Zusatz", "# Überschrift" oder freier Text (z. B. Literatur). */
function parse_links(array $zeilen): array
{
    $out = [];
    foreach ($zeilen as $z) {
        if (preg_match('/^#+\s*(.+)$/u', $z, $m)) {
            $out[] = ['t' => 'h', 'text' => $m[1]];
            continue;
        }
        [$titel, $url, $zusatz] = array_pad(array_map('trim', explode('|', $z)), 3, '');
        if ($url === '' && preg_match('~^(https?://|www\.)\S+$~i', $titel)) { // nur eine Adresse
            [$url, $titel] = [$titel, ''];
        }
        if (preg_match('~^www\.~i', $url)) {
            $url = 'https://' . $url;
        }
        if ($url !== '' && preg_match('~^https?://[^\s]+$~i', $url)) {
            $host = preg_replace('/^www\./i', '', (string)parse_url($url, PHP_URL_HOST));
            $out[] = ['t' => 'link', 'titel' => $titel !== '' ? $titel : $host, 'url' => $url, 'zusatz' => $zusatz !== '' ? $zusatz : $host];
        } else {
            $out[] = ['t' => 'p', 'text' => $z];
        }
    }
    return $out;
}

function exif_ausrichtung(string $pfad): int
{
    if (!function_exists('exif_read_data')) {
        return 1;
    }
    $e = @exif_read_data($pfad);
    return (int)($e['Orientation'] ?? 1);
}

/** WebP spart bei Bildern etwa ein Drittel gegenüber JPEG, braucht aber GD mit WebP-Unterstützung. */
function webp_moeglich(): bool
{
    return function_exists('imagewebp') && !empty(gd_info()['WebP Support']);
}

/** Erzeugt (und merkt sich) eine verkleinerte WebP-Version (ohne WebP-Unterstützung: JPEG). Gibt den Pfad zurück oder null. */
function verkleinert(string $pfad, int $max): ?string
{
    if (!function_exists('imagecreatetruecolor')) {
        return null;
    }
    $cache = __DIR__ . '/cache';
    if (!is_dir($cache) && !@mkdir($cache, 0755, true)) {
        return null;
    }
    $webp = webp_moeglich();
    $gross = $max > 1000;
    $ziel = $cache . '/' . md5($pfad . '|' . filemtime($pfad) . '|' . $max) . ($webp ? '.webp' : '.jpg');
    if (is_file($ziel)) {
        return $ziel;
    }
    @ini_set('memory_limit', '1024M');
    $info = @getimagesize($pfad);
    if (!$info) {
        return null;
    }
    $quelle = match ($info[2]) {
        IMAGETYPE_JPEG => @imagecreatefromjpeg($pfad),
        IMAGETYPE_PNG  => @imagecreatefrompng($pfad),
        IMAGETYPE_GIF  => @imagecreatefromgif($pfad),
        IMAGETYPE_WEBP => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($pfad) : false,
        default        => false,
    };
    if (!$quelle) {
        return null;
    }
    if ($info[2] === IMAGETYPE_JPEG) {
        $drehung = [3 => 180, 6 => -90, 8 => 90][exif_ausrichtung($pfad)] ?? 0;
        if ($drehung) {
            $quelle = imagerotate($quelle, $drehung, 0) ?: $quelle;
        }
    }
    $w = imagesx($quelle);
    $hoehe = imagesy($quelle);
    $f = min(1, $max / max($w, $hoehe));
    $nw = max(1, (int)round($w * $f));
    $nh = max(1, (int)round($hoehe * $f));
    $bild = imagecreatetruecolor($nw, $nh);
    imagefill($bild, 0, 0, imagecolorallocate($bild, 255, 255, 255));
    imagecopyresampled($bild, $quelle, 0, 0, 0, 0, $nw, $nh, $w, $hoehe);
    $tmp = $ziel . '.' . getmypid() . '.tmp';
    if ($webp) {
        $ok = imagewebp($bild, $tmp, $gross ? 85 : 78);
    } else {
        imageinterlace($bild, true);
        $ok = imagejpeg($bild, $tmp, $gross ? 86 : 80);
    }
    if (!$ok || !@rename($tmp, $ziel)) {
        @unlink($tmp);
        return null;
    }
    return $ziel;
}

/**
 * Liest die gleichnamige .txt-Datei zu einem Bild.
 * Zeile 1 = Titel, Zeile 2 = Unterzeile (beides ohne Schlüssel), danach optional Freitext
 * und Zeilen der Form "Schlüssel: Wert". Beginnt die Datei mit einem bekannten Schlüssel
 * (zum Beispiel "Titel: ..."), gilt das ältere Format nur mit Schlüsseln.
 */
function lese_info(string $bild): array
{
    $stamm = preg_replace('/\.[^.]+$/', '', $bild);
    $txt = null;
    foreach (['.txt', '.TXT', '.Txt'] as $endung) {
        if (is_file($stamm . $endung)) {
            $txt = $stamm . $endung;
            break;
        }
    }
    if ($txt === null) {
        return [];
    }
    $zeilen = array_values(array_filter(
        array_map('trim', preg_split('/\R/u', lade_text($txt))),
        fn($z) => $z !== ''
    ));
    $felder = [];
    $aktuell = null;
    $schluessel = '/^(\p{L}[\p{L}\p{N} _-]{0,24})\s*:\s*(.*)$/u';
    $alt = isset($zeilen[0]) && preg_match($schluessel, $zeilen[0], $m)
        && in_array(FELD_ALIAS[mb_strtolower(trim($m[1]))] ?? mb_strtolower(trim($m[1])), ['titel', 'jahr', 'masse', 'technik', 'text'], true);
    if (!$alt) {
        $felder['titel'] = array_shift($zeilen) ?? '';
        if ($zeilen) {
            $felder['untertitel'] = array_shift($zeilen);
        }
    }
    foreach ($zeilen as $zeile) {
        if (preg_match($schluessel, $zeile, $m)) {
            $k = mb_strtolower(trim($m[1]));
            $k = FELD_ALIAS[$k] ?? $k;
            $felder[$k] = trim($m[2]);
            $aktuell = $k;
        } else {
            // Zeile ohne Schlüssel: gehört zum vorherigen Feld (oder ist freier Text)
            $aktuell ??= 'text';
            $felder[$aktuell] = isset($felder[$aktuell]) && $felder[$aktuell] !== ''
                ? $felder[$aktuell] . "\n" . $zeile
                : $zeile;
        }
    }
    return $felder;
}

function sammle(string $verz, string $basis, string $katOrdner): array
{
    $namen = scandir($verz) ?: [];
    natcasesort($namen);
    $out = [];
    foreach ($namen as $n) {
        $p = $verz . DIRECTORY_SEPARATOR . $n;
        if ($n[0] === '.' || !is_file($p) || !ist_bild($p)) {
            continue;
        }
        $info = @getimagesize($p);
        if (!$info || $info[0] < 1 || $info[1] < 1) {
            continue;
        }
        [$bw, $bh] = $info;
        if ($info[2] === IMAGETYPE_JPEG && in_array(exif_ausrichtung($p), [5, 6, 7, 8], true)) {
            [$bw, $bh] = [$bh, $bw];
        }
        $f = lese_info($p);
        $meta = ($f['untertitel'] ?? '') !== ''
            ? [$f['untertitel']]
            : array_filter([$f['jahr'] ?? '', $f['masse'] ?? '', $f['technik'] ?? ''], fn($v) => $v !== '');
        $jahr = $f['jahr'] ?? '';
        if ($jahr === '' && preg_match('~(?<![\d/])((?:1[5-9]|20)\d{2}(?:\s*(?:/|bis)\s*\d{2,4})?)\s*$~u', $f['untertitel'] ?? '', $jm)) {
            $jahr = $jm[1]; // endet die Unterzeile mit einem Jahr, zeigt die Übersicht es neben dem Titel
        }
        $text = [];
        if (!empty($f['text'])) {
            $text[] = $f['text'];
        }
        foreach ($f as $k => $v) {
            if ($v !== '' && !in_array($k, ['titel', 'untertitel', 'jahr', 'masse', 'technik', 'text'], true)) {
                $text[] = mb_convert_case($k, MB_CASE_TITLE) . ': ' . $v;
            }
        }
        $out[] = [
            'rel'   => str_replace(DIRECTORY_SEPARATOR, '/', substr($p, strlen($basis) + 1)),
            'v'     => filemtime($p),
            'ratio' => round($bw / $bh, 4),
            'bw'    => $bw,
            'bh'    => $bh,
            'titel' => ($f['titel'] ?? '') !== '' ? $f['titel'] : schoen(pathinfo($n, PATHINFO_FILENAME)),
            'jahr'  => $jahr,
            'meta'  => implode(' · ', $meta),
            'text'  => implode("\n", $text),
            'kat'   => $katOrdner === '' ? '' : schoen($katOrdner),
        ];
    }
    return $out;
}

/** Ein Werk im Raster oder, mit $hero, das große Startbild. Beide öffnen die Großansicht. */
function werk_html(array $w, bool $hero = false): void
{
    $bildUrl = fn(string $s) => '?' . h(http_build_query(['i' => $w['rel'], 's' => $s, 'v' => $w['v']]));
    $laenge = max($w['bw'], $w['bh']);
    $srcset = [];
    if ($laenge > GROESSEN['k']) { // mehrere Größen, der Browser nimmt die passende (Breiten ohne Hochskalieren)
        foreach ($hero ? ['k', 't', 'l'] : ['k', 't'] as $s) {
            $srcset[] = $bildUrl($s) . ' ' . (int)round($w['bw'] * min(1, GROESSEN[$s] / $laenge)) . 'w';
        }
    }
    $sizes = $hero ? 'min(92vw, 1404px, calc(75vh * ' . $w['ratio'] . '))'
        : '(max-width:600px) 100vw, calc(' . $w['ratio'] . ' * clamp(150px, 21vw, 260px) * 1.15)';
?>
    <a class="item<?= $hero ? ' hero' : '' ?>" href="<?= $bildUrl('l') ?>" style="--r:<?= $w['ratio'] ?>"
       data-titel="<?= h($w['titel']) ?>"
       data-meta="<?= h($w['meta']) ?>" data-text="<?= h($w['text']) ?>">
      <img src="<?= $bildUrl($hero ? 'l' : 't') ?>"<?php if ($srcset): ?> srcset="<?= implode(', ', $srcset) ?>" sizes="<?= $sizes ?>"<?php endif; ?> alt="<?= h($w['titel']) ?>"<?= $hero ? ' fetchpriority="high"' : ' loading="lazy"' ?> decoding="async">
      <figcaption><b title="<?= h($w['titel']) ?>"><?= h($w['titel']) ?></b><span><?= h($w['jahr']) ?></span></figcaption>
    </a>
<?php
}

/** Seitenbild: texte/<seite>.jpg (auch jpeg, png, webp), z. B. texte/vita.jpg. Gibt den Pfad oder null zurück. */
function seitenbild(string $key, string $texte): ?string
{
    foreach (['jpg', 'jpeg', 'png', 'webp'] as $e) {
        foreach ([$e, strtoupper($e)] as $x) {
            $p = __DIR__ . '/' . $texte . '/' . $key . '.' . $x;
            if (is_file($p)) {
                return $p;
            }
        }
    }
    return null;
}

// ---------- Bildauslieferung: ?i=Pfad&s=t|l (Werke) oder ?b=Seite (Seitenbild aus texte) ----------
$basis = realpath(__DIR__ . '/' . $ordner);

if (isset($_GET['i']) || isset($_GET['b'])) {
    if (isset($_GET['b'])) {
        $bk = is_string($_GET['b']) ? $_GET['b'] : '';
        $pfad = isset(SEITEN[$bk]) ? seitenbild($bk, $texte) : null;
        if ($pfad) {
            $pfad = realpath($pfad);
        }
        $_GET['s'] = 'l';
    } else {
        $rel = is_string($_GET['i']) ? $_GET['i'] : '';
        $pfad = ($basis && $rel !== '' && !str_contains($rel, "\0")) ? realpath($basis . '/' . $rel) : false;
        if ($pfad && !str_starts_with($pfad, $basis . DIRECTORY_SEPARATOR)) {
            $pfad = false;
        }
    }
    if (!$pfad || !is_file($pfad) || !ist_bild($pfad)) {
        http_response_code(404);
        exit('Nicht gefunden');
    }
    $s = is_string($_GET['s'] ?? null) ? $_GET['s'] : 't';
    $datei = verkleinert($pfad, GROESSEN[$s] ?? GROESSEN['t']);
    if ($datei) {
        $mime = str_ends_with($datei, '.webp') ? 'image/webp' : 'image/jpeg';
    } else {
        $datei = $pfad;
        $mime = @getimagesize($pfad)['mime'] ?? 'application/octet-stream';
    }
    header('Content-Type: ' . $mime);
    header('Content-Length: ' . filesize($datei));
    header('Cache-Control: public, max-age=2592000');
    readfile($datei);
    exit;
}

// ---------- Seiten (Vita, Ausstellungen, Links) einlesen ----------
$bloecke = [];
foreach (SEITEN as $key => [$label, $datei, $art]) {
    $zeilen = lese_zeilen(__DIR__ . '/' . $texte . '/' . $datei);
    $b = $art === 'links' ? parse_links($zeilen) : parse_zeitleiste($zeilen);
    if ($b) {
        $bloecke[$key] = $b;
    }
}
$aktiv = is_string($_GET['seite'] ?? null) ? $_GET['seite'] : 'werke';
if (!isset($bloecke[$aktiv])) {
    $aktiv = 'werke';
}

// ---------- Werke einlesen (nur auf der Startseite) ----------
$werke = [];
if ($aktiv === 'werke' && $basis) {
    $werke = sammle($basis, $basis, '');
    $unter = array_filter(
        scandir($basis) ?: [],
        fn($n) => $n[0] !== '.' && is_dir($basis . DIRECTORY_SEPARATOR . $n)
    );
    natcasesort($unter);
    $unter = array_reverse($unter); // Unterordner absteigend: höhere Zahl (Jahr) zuerst
    foreach ($unter as $n) {
        $werke = array_merge($werke, sammle($basis . DIRECTORY_SEPARATOR . $n, $basis, $n));
    }
}
// Großes Startbild: Der Dateiname eines Bildes aus dem Hauptordner steht in werke/_startbild.txt
$hero = null;
if ($werke && is_file($basis . '/_startbild.txt')) {
    $name = trim(lade_text($basis . '/_startbild.txt'));
    foreach ($werke as $nr => $w) {
        if ($w['rel'] === $name && !str_contains($name, '/')) {
            $hero = $w;
            array_splice($werke, $nr, 1);
            break;
        }
    }
}
$gruppen = []; // Rubrikname => Werke, Bilder ohne Rubrik zuerst
foreach ($werke as $w) {
    $gruppen[$w['kat']][] = $w;
}
$seitenbild = $aktiv !== 'werke' ? seitenbild($aktiv, $texte) : null;
$seitenbildInfo = $seitenbild ? @getimagesize($seitenbild) : false;
$impressum = is_file(__DIR__ . '/impressum.html');
$seitentitel = $aktiv === 'werke' ? $titel : SEITEN[$aktiv][0] . ' · ' . $titel;
?>
<!doctype html>
<html lang="de">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="color-scheme" content="light">
<title><?= h($seitentitel) ?></title>
<meta name="description" content="<?= h($titel . ($untertitel !== '' ? ', ' . $untertitel : '')) ?>">
<link rel="preload" href="fonts/noto-sans-latin-wght-normal.woff2" as="font" type="font/woff2" crossorigin>
<style>
@font-face{font-family:"Noto Sans";font-style:normal;font-weight:100 900;font-display:swap;src:url(fonts/noto-sans-latin-wght-normal.woff2) format("woff2-variations"),url(fonts/noto-sans-latin-wght-normal.woff2) format("woff2");unicode-range:U+0000-00FF,U+0131,U+0152-0153,U+02BB-02BC,U+02C6,U+02DA,U+02DC,U+0304,U+0308,U+0329,U+2000-206F,U+20AC,U+2122,U+2191,U+2193,U+2212,U+2215,U+FEFF,U+FFFD}
@font-face{font-family:"Noto Sans";font-style:normal;font-weight:100 900;font-display:swap;src:url(fonts/noto-sans-latin-ext-wght-normal.woff2) format("woff2-variations"),url(fonts/noto-sans-latin-ext-wght-normal.woff2) format("woff2");unicode-range:U+0100-02BA,U+02BD-02C5,U+02C7-02CC,U+02CE-02D7,U+02DD-02FF,U+0304,U+0308,U+0329,U+1D00-1DBF,U+1E00-1E9F,U+1EF2-1EFF,U+2020,U+20A0-20AB,U+20AD-20C0,U+2113,U+2C60-2C7F,U+A720-A7FF}
:root{--bg:#fff;--fg:#111;--mut:#6f6f6f;--line:#e6e6e6;--ph:#f1f1f1;--h:clamp(150px,21vw,260px)}
*{box-sizing:border-box}
html{-webkit-text-size-adjust:100%}
@media (prefers-reduced-motion:no-preference){html{scroll-behavior:smooth}}
body{margin:0;background:var(--bg);color:var(--fg);font:400 16px/1.6 "Noto Sans","Helvetica Neue",Helvetica,Arial,sans-serif;-webkit-font-smoothing:antialiased}
a{color:inherit}
header,main,footer{max-width:1500px;margin:0 auto;padding-left:clamp(16px,4vw,48px);padding-right:clamp(16px,4vw,48px)}
header{padding-top:clamp(32px,6vw,80px);padding-bottom:28px}
h1{font-weight:300;font-size:clamp(28px,4.2vw,48px);line-height:1.15;letter-spacing:-.01em;margin:0}
h1 a{text-decoration:none}
.sub{color:var(--mut);margin:.6em 0 0;letter-spacing:.03em}
.seiten{display:flex;flex-wrap:wrap;gap:4px 28px;margin-top:30px}
.seiten a{font-size:13px;font-weight:500;letter-spacing:.1em;text-transform:uppercase;text-decoration:none;color:var(--mut);padding:3px 0;border-bottom:1px solid transparent}
.seiten a:hover{color:var(--fg)}
.seiten a[aria-current=page]{color:var(--fg);border-bottom-color:var(--fg)}
.js body{padding-top:var(--kopf,0)}
.js header{--p:0;position:fixed;top:0;left:0;right:0;z-index:5;background:var(--bg);border-bottom:1px solid rgba(230,230,230,var(--p));padding-top:calc(clamp(32px,6vw,80px) + (14px - clamp(32px,6vw,80px)) * var(--p));padding-bottom:calc(28px + (12px - 28px) * var(--p))}
.js h1{font-size:calc(clamp(28px,4.2vw,48px) + (min(30px,clamp(28px,4.2vw,48px) * .8) - clamp(28px,4.2vw,48px)) * var(--p))}
.js .sub{overflow:hidden;max-height:calc(3em * (1 - var(--p)));opacity:calc(1 - var(--p) * 1.5);margin-top:calc(.6em * (1 - var(--p)))}
.js .seiten{margin-top:calc(30px + (8px - 30px) * var(--p))}
@media (min-width:601px){.js .kopf-nav{position:sticky;top:var(--kopfh,0px);z-index:4;background:var(--bg);margin:0 0 1.2em;padding:.8em 0 .7em;border-bottom:1px solid var(--line)}}
/* Startbild: ganz sichtbar, so breit wie Platz ist, aber nie höher als das Fenster (--hoehe setzt das Script) */
.hero{width:min(100%,calc(var(--hoehe,calc(100vh - 320px)) * var(--r)));margin-bottom:clamp(32px,5vw,64px)}
.gruppe+.gruppe{margin-top:64px}
.rubrik{font-size:13px;font-weight:500;letter-spacing:.1em;text-transform:uppercase;color:var(--fg);margin:0 0 20px}
.galerie{display:flex;flex-wrap:wrap;gap:clamp(14px,2vw,28px)}
.galerie::after{content:"";flex-grow:1000000}
.item{min-width:0;flex-grow:calc(var(--r)*100);flex-shrink:1;flex-basis:calc(var(--r)*var(--h));color:inherit;text-decoration:none;display:block}
.item img{display:block;width:100%;height:auto;aspect-ratio:var(--r);background:var(--ph);transition:opacity .25s}
.item:hover img,.item:focus-visible img{opacity:.88}
.item:focus-visible{outline:2px solid var(--fg);outline-offset:4px}
.item figcaption{display:flex;justify-content:space-between;gap:1em;padding-top:8px;font-size:13px;color:var(--mut)}
.item figcaption b{font-weight:400;color:var(--fg);flex:1;min-width:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.item figcaption span{flex:none}
.leer{color:var(--mut);max-width:34em;padding:40px 0}
main{padding-bottom:64px}
/* Textseiten */
.text{max-width:860px;margin-left:0}
.kopf,.text h2{font-size:13px;font-weight:500;letter-spacing:.1em;text-transform:uppercase;color:var(--mut);margin:2.4em 0 1em;padding-bottom:.6em;border-bottom:1px solid var(--line)}
.kopf{margin:0 0 1.2em}
.kopf-nav{display:flex;flex-wrap:wrap;gap:.4em 2em;margin-bottom:2em}
.kopf-nav a{color:inherit;text-decoration:none}
.kopf-nav a:hover,.kopf-nav a:focus-visible{color:var(--fg)}
.gruppe{scroll-margin-top:24px}
.js .gruppe{scroll-margin-top:var(--anker,120px)}
.text>h2:first-child,.zeit>h2:first-child{margin-top:0}
.text p{margin:0 0 .9em;max-width:44em}
.text a{text-decoration:underline;text-decoration-color:#b5b5b5;text-underline-offset:3px}
.text a:hover{text-decoration-color:var(--fg)}
.seitenbild{max-width:860px;margin:3em 0 0}
.seitenbild img{display:block;width:100%;height:auto;background:var(--ph)}
.zeit{display:grid;grid-template-columns:9.5em minmax(0,1fr);column-gap:clamp(16px,3vw,40px);row-gap:.75em}
.zeit h2{grid-column:1/-1;margin:2.4em 0 .4em}
.zeit p{grid-column:1/-1;margin:0}
.jahr{color:var(--mut);font-variant-numeric:tabular-nums}
.link{display:flex;flex-wrap:wrap;align-items:baseline;gap:0 1em}
.link a{font-size:17px}
.link span{font-size:14px;color:var(--mut)}
footer{padding-top:40px;padding-bottom:48px;font-size:13px;color:var(--mut);display:flex;gap:24px;flex-wrap:wrap}
/* Großansicht */
.lb{position:fixed;inset:0;z-index:10;background:#fff;display:none;grid-template-rows:minmax(0,1fr) auto}
.lb.offen{display:grid}
.buehne{position:relative}
.rahmen{position:absolute;inset:56px clamp(56px,7vw,100px) 8px}
.rahmen img{width:100%;height:100%;object-fit:contain;opacity:0;transition:opacity .25s}
.btn{position:absolute;display:grid;place-items:center;width:56px;height:56px;border:0;background:none;color:var(--fg);cursor:pointer;opacity:.5;transition:opacity .2s;padding:0}
.btn:hover,.btn:focus-visible{opacity:1}
.btn svg{width:28px;height:28px;stroke:currentColor;fill:none;stroke-width:1.2}
.prev{left:clamp(0px,1.5vw,20px);top:50%;margin-top:-28px}
.next{right:clamp(0px,1.5vw,20px);top:50%;margin-top:-28px}
.zu{right:clamp(4px,1.5vw,20px);top:4px}
.zaehler{position:absolute;left:clamp(16px,2.5vw,32px);top:18px;font-size:13px;letter-spacing:.08em;color:var(--mut)}
.cap{text-align:center;max-width:760px;margin:0 auto;padding:10px 24px 28px}
.cap-t{font-size:20px;font-weight:400;line-height:1.3}
.cap-m{font-size:14px;color:var(--mut);margin-top:2px}
.cap-x{font-size:14px;margin-top:8px;white-space:pre-line}
.cap-m:empty,.cap-x:empty{display:none}
@media (max-width:600px){
  .prev,.next{display:none}.rahmen{inset:52px 10px 4px}
  .zeit{grid-template-columns:1fr;row-gap:0}
  .zeit .jahr{margin-top:1em}
  .zeit .jahr.gleich{display:none}
  .zeit h2{margin:2em 0 .8em}
}
</style>
</head>
<body>
<script>document.documentElement.className='js'</script>
<?php
// Geschenkverpackung: nur am 16.12.2026 auf der Startseite. Zum Ansehen an anderen Tagen: ?geschenk
$heute = (new DateTime('now', new DateTimeZone('Europe/Berlin')))->format('Y-m-d');
if ($aktiv === 'werke' && ($heute === '2026-12-16' || isset($_GET['geschenk']))):
?>
<style>
.geschenk{display:none;position:fixed;inset:0;z-index:20;overflow:hidden;cursor:pointer}
.js .geschenk{display:block}
.papier{position:absolute;inset:0;background-color:#f4efe6;background-image:radial-gradient(circle,#c9a45c 2.5px,transparent 3px),radial-gradient(circle,#c9a45c 1.5px,transparent 2px);background-size:56px 56px,56px 56px;background-position:0 0,28px 28px}
.band{position:absolute;background:linear-gradient(var(--richtung),#8e1220,#c4202f 35%,#d93a45 50%,#c4202f 65%,#8e1220);box-shadow:0 3px 14px rgba(0,0,0,.18)}
.band.hoch{--richtung:90deg;top:0;bottom:0;left:50%;width:clamp(44px,7vmin,84px);transform:translateX(-50%)}
.band.quer{--richtung:180deg;left:0;right:0;top:50%;height:clamp(44px,7vmin,84px);transform:translateY(-50%)}
.schleife{position:absolute;left:50%;top:50%;width:min(86vw,62vmin,520px);transform:translate(-50%,-42%);filter:drop-shadow(0 8px 14px rgba(0,0,0,.25))}
.papier,.band,.schleife{transition:transform 2.6s cubic-bezier(.55,0,1,.45),opacity 1.8s ease 1s}
.geschenk.weg{pointer-events:none}
.weg .papier{opacity:0;transition:opacity 2.2s ease .8s}
.weg .schleife{transform:translate(-50%,110vh) rotate(28deg)}
.weg .band.hoch{transform:translate(-50%,105%)}
.weg .band.quer{transform:translateY(60vh) rotate(-7deg);opacity:0}
@media (prefers-reduced-motion:reduce){.weg .schleife{transform:translate(-50%,-42%);opacity:0}.weg .band.hoch{transform:translateX(-50%);opacity:0}.weg .band.quer{transform:translateY(-50%)}}
</style>
<div class="geschenk" id="geschenk" aria-hidden="true">
  <div class="papier"></div>
  <div class="band hoch"></div>
  <div class="band quer"></div>
  <svg class="schleife" viewBox="0 0 400 300">
    <defs><linearGradient id="rot" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#e0444f"/><stop offset="1" stop-color="#9d1523"/></linearGradient></defs>
    <path fill="url(#rot)" d="M188 132C160 170 130 215 96 262l38-6 14 34c22-55 42-100 66-148z"/>
    <path fill="url(#rot)" d="M212 132c28 38 58 83 92 130l-38-6-14 34c-22-55-42-100-66-148z"/>
    <path fill="url(#rot)" d="M196 122C150 55 70 20 38 52S30 160 72 170s92-18 124-48z"/>
    <path fill="url(#rot)" d="M204 122c46-67 126-102 158-70s8 108-34 118-92-18-124-48z"/>
    <path fill="#7d0f1b" d="M178 118C142 82 96 62 80 80s-6 58 20 62 52-10 78-24z"/>
    <path fill="#7d0f1b" d="M222 118c36-36 82-56 98-38s6 58-20 62-52-10-78-24z"/>
    <rect x="166" y="94" width="68" height="58" rx="20" fill="url(#rot)"/>
  </svg>
</div>
<script>
(function () {
  var g = document.getElementById('geschenk'), ab = Date.now() + 1800, start = null, finger = null; // vorher passiert nichts
  // nur einmal pro Besuch (außer beim Ansehen mit ?geschenk)
  try {
    if (sessionStorage.getItem('ausgepackt') && location.search.indexOf('geschenk') < 0) { g.remove(); return; }
  } catch (e) {}
  var arten = ['mousemove', 'click', 'wheel', 'touchmove', 'keydown', 'scroll', 'devicemotion'];
  function packeAus(e) {
    if (Date.now() < ab) return; // erst soll man die Schleife sehen
    if (e.type === 'touchmove') { // Wischen erst ab einem Stück Weg
      var t = e.touches[0];
      finger = finger || [t.clientX, t.clientY];
      if (Math.abs(t.clientX - finger[0]) + Math.abs(t.clientY - finger[1]) < 80) return;
    }
    if (e.type === 'mousemove') { // nur eine deutliche Mausbewegung zählt
      start = start || [e.clientX, e.clientY];
      if (Math.abs(e.clientX - start[0]) + Math.abs(e.clientY - start[1]) < 250) return;
    }
    if (e.type === 'devicemotion') { // Handy schütteln oder kippen
      var a = e.acceleration;
      if (!a || Math.abs(a.x) + Math.abs(a.y) + Math.abs(a.z) < 9) return;
    }
    arten.forEach(function (n) { window.removeEventListener(n, packeAus); });
    g.classList.add('weg');
    setTimeout(function () { g.remove(); }, 3400);
    try { sessionStorage.setItem('ausgepackt', '1'); } catch (x) {}
  }
  arten.forEach(function (n) { window.addEventListener(n, packeAus, { passive: true }); });
})();
</script>
<?php endif; ?>
<header>
  <h1><a href="?"><?= h($titel) ?></a></h1>
<?php if ($zeigeUntertitel && $untertitel !== ''): ?>
  <p class="sub"><?= h($untertitel) ?></p>
<?php endif; ?>
<?php if ($bloecke): ?>
  <nav class="seiten" aria-label="Seiten">
    <a href="?"<?= $aktiv === 'werke' ? ' aria-current="page"' : '' ?>>Werke</a>
<?php foreach (SEITEN as $key => [$label]): if (!isset($bloecke[$key])) continue; ?>
    <a href="?seite=<?= h($key) ?>"<?= $aktiv === $key ? ' aria-current="page"' : '' ?>><?= h($label) ?></a>
<?php endforeach; ?>
  </nav>
<?php endif; ?>
</header>
<script>
(function () {
  var k = document.querySelector('header'), bahn = 260; // nach so vielen Pixeln Scrollen ist der Kopf ganz klein
  var gross = 0; // Höhe des großen Kopfes
  function setze() {
    // Mit Sprungleiste beginnt das Verkleinern erst, wenn diese oben unter dem Kopf ankommt
    var m = document.getElementById('nav-marke');
    var start = m ? Math.max(0, m.getBoundingClientRect().top + window.pageYOffset - gross) : 0;
    var p = Math.min(1, Math.max(0, (window.pageYOffset - start) / bahn));
    k.style.setProperty('--p', p.toFixed(3));
    document.body.style.setProperty('--kopfh', k.offsetHeight + 'px');
  }
  function mass() { // Platz für den festen Kopf (großer Zustand) und Ankerabstand (kleiner Zustand)
    var alt = k.style.getPropertyValue('--p') || '0';
    k.style.setProperty('--p', '0');
    gross = k.offsetHeight;
    document.body.style.setProperty('--kopf', gross + 'px');
    k.style.setProperty('--p', '1');
    var n = document.querySelector('.kopf-nav');
    document.body.style.setProperty('--anker', (k.offsetHeight + (n && getComputedStyle(n).position === 'sticky' ? n.offsetHeight : 0) + 16) + 'px');
    k.style.setProperty('--p', alt);
    setze();
  }
  mass();
  window.addEventListener('scroll', setze, { passive: true });
  window.addEventListener('resize', mass);
  window.addEventListener('load', mass); // dann stehen auch Startbild und Sprungleiste
  if (document.fonts && document.fonts.ready) document.fonts.ready.then(mass);
})();
</script>

<main>
<?php if ($aktiv === 'werke'): ?>
<?php if (!$werke && !$hero): ?>
  <p class="leer">Noch keine Bilder vorhanden. Lege Bilddateien (JPG, PNG oder WebP) in den Ordner „<?= h($ordner) ?>“ und je eine gleichnamige Textdatei dazu, siehe README.md.</p>
<?php else: ?>
<?php if ($hero): werk_html($hero, true); ?>
  <script>
  (function () {
    var bild = document.querySelector('.hero');
    function passe() { // Höhe, die unter Kopf und Rubrikzeile im Fenster frei ist
      var unterschrift = bild.querySelector('figcaption').offsetHeight;
      var frei = window.innerHeight - (bild.getBoundingClientRect().top + window.pageYOffset) - unterschrift - 16;
      bild.style.setProperty('--hoehe', Math.max(220, frei) + 'px');
    }
    passe();
    window.addEventListener('resize', passe);
    if (document.fonts && document.fonts.ready) document.fonts.ready.then(passe);
  })();
  </script>
<?php endif; ?>
<?php if (array_diff(array_keys($gruppen), [''])): // Sprungleiste nur für die Unterordner ?>
  <div id="nav-marke"></div>
  <nav class="kopf kopf-nav" aria-label="Abschnitte">
<?php foreach (array_keys($gruppen) as $n => $rubrik): if ($rubrik === '') continue; ?>
    <a href="#abschnitt-<?= $n ?>"><?= h((string) $rubrik) ?></a>
<?php endforeach; ?>
  </nav>
<?php elseif ($werkeTitel !== ''): ?>
  <h2 class="kopf"><?= h($werkeTitel) ?></h2>
<?php endif; ?>
<?php foreach (array_keys($gruppen) as $n => $rubrik): $gruppe = $gruppen[$rubrik]; ?>
  <section class="gruppe" id="abschnitt-<?= $n ?>">
<?php if ($rubrik !== ''): ?>
    <h3 class="rubrik"><?= h((string) $rubrik) ?></h3>
<?php endif; ?>
  <div class="galerie">
<?php foreach ($gruppe as $w) { werk_html($w); } ?>
  </div>
  </section>
<?php endforeach; ?>
<?php endif; ?>
<?php elseif (SEITEN[$aktiv][2] === 'zeitleiste'): ?>
  <div class="text zeit">
<?php $vorher = null; foreach ($bloecke[$aktiv] as $b): ?>
<?php if ($b['t'] === 'h'): $vorher = null; ?>
    <h2><?= h($b['text']) ?></h2>
<?php elseif ($b['t'] === 'zeile'):
    $gleich = $vorher !== null && $vorher === $b['jahr']; // gleiches Jahr wie die Zeile davor: nur einmal zeigen
    $vorher = $b['jahr']; ?>
    <div class="jahr<?= $gleich ? ' gleich' : '' ?>"><?= $gleich ? '' : h($b['jahr']) ?></div>
    <div><?= inline($b['text']) ?></div>
<?php else: $vorher = null; ?>
    <p><?= inline($b['text']) ?></p>
<?php endif; ?>
<?php endforeach; ?>
  </div>
<?php else: ?>
  <div class="text">
<?php foreach ($bloecke[$aktiv] as $b): ?>
<?php if ($b['t'] === 'h'): ?>
    <h2><?= h($b['text']) ?></h2>
<?php elseif ($b['t'] === 'link'): ?>
    <p class="link"><a href="<?= h($b['url']) ?>" target="_blank" rel="noopener noreferrer"><?= h($b['titel']) ?></a><span><?= h($b['zusatz']) ?></span></p>
<?php else: ?>
    <p><?= inline($b['text']) ?></p>
<?php endif; ?>
<?php endforeach; ?>
  </div>
<?php endif; ?>
<?php if ($seitenbildInfo): ?>
  <figure class="seitenbild"><img src="?b=<?= h($aktiv) ?>&amp;v=<?= (int)filemtime($seitenbild) ?>" width="<?= (int)$seitenbildInfo[0] ?>" height="<?= (int)$seitenbildInfo[1] ?>" alt="" loading="lazy"></figure>
<?php endif; ?>
</main>

<footer>
<?php if ($email !== ''): ?>
  <a href="mailto:<?= h($email) ?>"><?= h($email) ?></a>
<?php endif; ?>
<?php if ($impressum): ?>
  <a href="impressum.html">Impressum</a>
<?php endif; ?>
  <span>© <?= date('Y') ?> <?= h($copyright !== '' ? $copyright : $titel) ?></span>
</footer>

<?php if ($aktiv === 'werke' && ($werke || $hero)): ?>
<div class="lb" id="lb" role="dialog" aria-modal="true" aria-label="Großansicht">
  <div class="buehne">
    <div class="zaehler" id="zaehler"></div>
    <button class="btn zu" id="zu" type="button" aria-label="Schließen"><svg viewBox="0 0 28 28"><path d="M6 6l16 16M22 6L6 22"/></svg></button>
    <button class="btn prev" id="prev" type="button" aria-label="Vorheriges Bild"><svg viewBox="0 0 28 28"><path d="M18 4L8 14l10 10"/></svg></button>
    <button class="btn next" id="next" type="button" aria-label="Nächstes Bild"><svg viewBox="0 0 28 28"><path d="M10 4l10 10-10 10"/></svg></button>
    <div class="rahmen"><img id="bild" alt=""></div>
  </div>
  <div class="cap">
    <div class="cap-t" id="cap-t"></div>
    <div class="cap-m" id="cap-m"></div>
    <div class="cap-x" id="cap-x"></div>
  </div>
</div>

<script>
(() => {
  const items = [...document.querySelectorAll('.item')];
  const $ = id => document.getElementById(id);
  const lb = $('lb'), bild = $('bild');
  let liste = [], i = 0, zuletzt = null;

  function zeige() {
    const el = liste[i];
    bild.style.opacity = 0;
    bild.onload = () => { bild.style.opacity = 1; };
    bild.src = el.href;
    bild.alt = el.dataset.titel;
    $('cap-t').textContent = el.dataset.titel;
    $('cap-m').textContent = el.dataset.meta;
    $('cap-x').textContent = el.dataset.text;
    $('zaehler').textContent = (i + 1) + ' / ' + liste.length;
    // Nachbarn vorladen
    [i + 1, i - 1].forEach(k => { new Image().src = liste[(k + liste.length) % liste.length].href; });
  }
  function weiter(d) {
    if (liste.length < 2) return;
    i = (i + d + liste.length) % liste.length;
    zeige();
  }
  function oeffnen(el) {
    liste = items;
    i = liste.indexOf(el);
    zuletzt = document.activeElement;
    lb.classList.add('offen');
    document.documentElement.style.overflow = 'hidden';
    zeige();
    $('zu').focus({preventScroll: true});
  }
  function schliessen() {
    lb.classList.remove('offen');
    document.documentElement.style.overflow = '';
    bild.removeAttribute('src');
    if (zuletzt) zuletzt.focus({preventScroll: true});
  }

  items.forEach(el => el.addEventListener('click', e => {
    if (e.metaKey || e.ctrlKey || e.shiftKey) return;
    e.preventDefault();
    oeffnen(el);
  }));
  $('zu').onclick = schliessen;
  $('prev').onclick = () => weiter(-1);
  $('next').onclick = () => weiter(1);
  // Antippen / Anklicken: linke Bildhälfte = zurück, rechte Bildhälfte = weiter
  const richtung = e => { const r = bild.getBoundingClientRect(); return e.clientX - r.left < r.width / 2 ? -1 : 1; };
  bild.addEventListener('click', e => weiter(richtung(e)));
  bild.addEventListener('mousemove', e => { bild.style.cursor = richtung(e) < 0 ? 'w-resize' : 'e-resize'; });
  lb.addEventListener('click', e => { if (e.target.closest('.cap, .buehne') === e.target) schliessen(); });

  document.addEventListener('keydown', e => {
    if (!lb.classList.contains('offen')) return;
    if (e.key === 'ArrowRight') { e.preventDefault(); weiter(1); }
    else if (e.key === 'ArrowLeft') { e.preventDefault(); weiter(-1); }
    else if (e.key === 'Escape') schliessen();
  });

  // Wischen auf dem Handy
  let sx = 0, sy = 0;
  lb.addEventListener('touchstart', e => { sx = e.touches[0].clientX; sy = e.touches[0].clientY; }, {passive: true});
  lb.addEventListener('touchend', e => {
    const dx = e.changedTouches[0].clientX - sx, dy = e.changedTouches[0].clientY - sy;
    if (Math.abs(dx) > 50 && Math.abs(dx) > Math.abs(dy)) weiter(dx < 0 ? 1 : -1);
  }, {passive: true});
})();
</script>
<?php endif; ?>
</body>
</html>
