<?php
/*
 * Verwaltung für die Portfolio-Website
 * ------------------------------------
 * Aufruf: https://deine-adresse/verwalten.php
 * Bilder hochladen, beschriften, verschieben und löschen, Texte ändern, Backup.
 *
 * Erstes Einrichten: eine Datei "verwaltung-daten/einrichten.txt" mit einem selbst
 * gewählten Einrichtungswort hochladen und diese Seite aufrufen.
 * Passwort vergessen: "verwaltung-daten/zugang.php" löschen und neu einrichten.
 */

declare(strict_types=1);

const WERKE       = 'werke';
const TEXTE       = 'texte';
const DATEN       = __DIR__ . '/verwaltung-daten';
const ZUGANG      = DATEN . '/zugang.php';
const EINRICHTEN  = DATEN . '/einrichten.txt';
const PAPIERKORB  = DATEN . '/papierkorb';
const SICHERUNGEN = DATEN . '/sicherungen';
const TEMP        = DATEN . '/temp';
const ENDUNGEN    = ['jpg', 'jpeg', 'png', 'webp', 'gif'];
const SEITEN      = ['vita' => 'Vita', 'ausstellungen' => 'Ausstellungen', 'links' => 'Links'];
const MAXKANTE    = 2200;
const ALT_SCHLUESSEL = [
    'titel' => 'titel', 'title' => 'titel', 'name' => 'titel',
    'jahr' => 'jahr', 'year' => 'jahr', 'datum' => 'jahr', 'entstehungsjahr' => 'jahr',
    'maße' => 'masse', 'masse' => 'masse', 'größe' => 'masse', 'groesse' => 'masse',
    'format' => 'masse', 'abmessungen' => 'masse', 'maß' => 'masse',
    'technik' => 'technik', 'material' => 'technik', 'medium' => 'technik',
    'beschreibung' => 'text', 'text' => 'text', 'notiz' => 'text', 'anmerkung' => 'text',
];

// ---------- Nur verschlüsselt (ausgenommen der eigene Rechner) ----------
$host  = strtolower((string)preg_replace('/:\d+$/', '', $_SERVER['HTTP_HOST'] ?? ''));
$lokal = in_array($host, ['localhost', '127.0.0.1', '[::1]'], true);
$https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
    || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https'
    || ($_SERVER['SERVER_PORT'] ?? '') === '443';
if (!$https && !$lokal) {
    header('Location: https://' . $host . ($_SERVER['REQUEST_URI'] ?? '/'), true, 301);
    exit;
}

header('X-Robots-Tag: noindex, nofollow');
header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
header('Cache-Control: no-store');

ini_set('session.gc_maxlifetime', '14400');
session_name('verwaltung');
session_set_cookie_params(['path' => '/', 'secure' => $https, 'httponly' => true, 'samesite' => 'Strict']);
session_start();
if (empty($_SESSION['token'])) {
    $_SESSION['token'] = bin2hex(random_bytes(24));
}

// ---------- Hilfsfunktionen ----------
function h(string $s): string
{
    return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Legt den geschützten Datenordner an. */
function ordner_anlegen(string $pfad): void
{
    if (!is_dir($pfad) && !@mkdir($pfad, 0755, true) && !is_dir($pfad)) {
        fehler('Der Ordner ' . basename($pfad) . ' kann nicht angelegt werden (Schreibrechte).');
    }
    if (!is_file(DATEN . '/.htaccess')) {
        @file_put_contents(DATEN . '/.htaccess', "Require all denied\n");
    }
}

function fehler(string $text): never
{
    throw new RuntimeException($text);
}

function ist_bild(string $n): bool
{
    return in_array(strtolower(pathinfo($n, PATHINFO_EXTENSION)), ENDUNGEN, true);
}

/** Bereinigt einen Datei- oder Ordnernamen; Umlaute und Leerzeichen bleiben erhalten. */
function sauber(string $n): string
{
    if (!mb_check_encoding($n, 'UTF-8')) {
        fehler('Ungültiger Name.');
    }
    $n = preg_replace('~[\x00-\x1F\x7F/\\\\:*?"<>|]+~u', ' ', $n);
    $n = trim(preg_replace('/\s+/u', ' ', $n), " .");
    $n = trim(mb_substr($n, 0, 100), " .");
    if ($n === '') {
        fehler('Bitte einen Namen angeben.');
    }
    return $n;
}

function unterordner(): array
{
    $w = __DIR__ . '/' . WERKE;
    $o = array_values(array_filter(scandir($w) ?: [], fn($n) => $n[0] !== '.' && is_dir("$w/$n")));
    natcasesort($o);
    return array_values(array_reverse($o)); // wie auf der Website: höhere Zahl zuerst
}

/** Pfad eines vorhandenen Ordners ('' = Hauptordner). Nichts außerhalb von werke ist möglich. */
function werk_ordner(string $o): string
{
    if ($o === '') {
        return __DIR__ . '/' . WERKE;
    }
    if (!in_array($o, unterordner(), true)) {
        fehler('Diesen Ordner gibt es nicht (mehr).');
    }
    return __DIR__ . '/' . WERKE . '/' . $o;
}

function werk_bild(string $o, string $name): string
{
    $p = werk_ordner($o) . '/' . $name;
    if ($name === '' || $name !== basename($name) || $name[0] === '.' || !ist_bild($name) || !is_file($p)) {
        fehler('Dieses Bild gibt es nicht (mehr).');
    }
    return $p;
}

/** Vorhandene Textdatei zu einem Bild (.txt, .TXT, .Txt) oder null. */
function txt_zu(string $bild): ?string
{
    $basis = dirname($bild) . '/' . pathinfo($bild, PATHINFO_FILENAME);
    foreach (['.txt', '.TXT', '.Txt'] as $e) {
        if (is_file($basis . $e)) {
            return $basis . $e;
        }
    }
    return null;
}

/** Freier Namensstamm, damit sich weder Bilder noch Textdateien überschreiben. */
function freier_stamm(string $dir, string $stamm): string
{
    $belegt = [];
    foreach (scandir($dir) ?: [] as $n) {
        $belegt[mb_strtolower(pathinfo($n, PATHINFO_FILENAME))] = true;
    }
    $neu = $stamm;
    for ($i = 2; isset($belegt[mb_strtolower($neu)]); $i++) {
        $neu = $stamm . '_' . $i;
    }
    return $neu;
}

function lade_text(?string $datei): string
{
    if ($datei === null || !is_file($datei)) {
        return '';
    }
    $s = preg_replace('/^\xEF\xBB\xBF/', '', (string)file_get_contents($datei));
    if (!mb_check_encoding($s, 'UTF-8')) {
        $s = mb_convert_encoding($s, 'UTF-8', 'Windows-1252');
    }
    return str_replace(["\r\n", "\r"], "\n", $s);
}

function schreibe(string $datei, string $inhalt): void
{
    $tmp = $datei . '.tmp' . bin2hex(random_bytes(4));
    if (file_put_contents($tmp, $inhalt) === false || !rename($tmp, $datei)) {
        @unlink($tmp);
        fehler('Speichern fehlgeschlagen (Schreibrechte oder Speicherplatz).');
    }
}

/** Titel, Unterzeile, Beschreibung aus einer Werk-Textdatei (neues und altes Format, wie index.php). */
function lese_werk(?string $datei): array
{
    $zeilen = array_values(array_filter(array_map('trim', explode("\n", lade_text($datei))), fn($z) => $z !== ''));
    $erg = ['titel' => '', 'unterzeile' => '', 'text' => ''];
    if (!$zeilen) {
        return $erg;
    }
    $muster = '/^(\p{L}[\p{L}\p{N} _-]{0,24})\s*:\s*(.*)$/u';
    $alt = preg_match($muster, $zeilen[0], $m) && isset(ALT_SCHLUESSEL[mb_strtolower(trim($m[1]))]);
    if (!$alt) {
        $erg['titel'] = $zeilen[0];
        $erg['unterzeile'] = $zeilen[1] ?? '';
        $erg['text'] = implode("\n", array_slice($zeilen, 2));
        return $erg;
    }
    $f = [];
    $letzt = 'text';
    foreach ($zeilen as $z) {
        if (preg_match($muster, $z, $m)) {
            $k = mb_strtolower(trim($m[1]));
            $letzt = ALT_SCHLUESSEL[$k] ?? trim($m[1]);
            $z = trim($m[2]);
        }
        $f[$letzt] = isset($f[$letzt]) && $f[$letzt] !== '' ? $f[$letzt] . "\n" . $z : $z;
    }
    $erg['titel'] = $f['titel'] ?? '';
    $erg['unterzeile'] = implode(', ', array_filter([$f['technik'] ?? '', $f['masse'] ?? '', $f['jahr'] ?? ''], fn($v) => $v !== ''));
    $rest = [$f['text'] ?? ''];
    foreach ($f as $k => $v) {
        if (!in_array($k, ['titel', 'technik', 'masse', 'jahr', 'text'], true)) {
            $rest[] = "$k: $v";
        }
    }
    $erg['text'] = trim(implode("\n", $rest));
    return $erg;
}

/** Verkleinert auf höchstens MAXKANTE und speichert als JPEG (auch Schutz: nur echte Bilddaten bleiben übrig). */
function als_jpeg(string $quelle, string $ziel): void
{
    $info = @getimagesize($quelle);
    if (!$info || !in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP, IMAGETYPE_GIF], true)) {
        fehler('Das ist kein unterstütztes Bild (JPG, PNG, WebP, GIF).');
    }
    if ($info[0] * $info[1] > 80_000_000) {
        fehler('Das Bild ist zu groß.');
    }
    @ini_set('memory_limit', '1024M');
    $src = @imagecreatefromstring((string)file_get_contents($quelle));
    if (!$src) {
        fehler('Das Bild ist beschädigt.');
    }
    if ($info[2] === IMAGETYPE_JPEG && function_exists('exif_read_data')) {
        $o = (int)(@exif_read_data($quelle)['Orientation'] ?? 1);
        $winkel = [3 => 180, 6 => -90, 8 => 90][$o] ?? 0;
        if ($winkel) {
            $src = imagerotate($src, $winkel, 0);
        }
    }
    $b = imagesx($src);
    $hoehe = imagesy($src);
    $f = min(1, MAXKANTE / max($b, $hoehe));
    $nb = max(1, (int)round($b * $f));
    $nh = max(1, (int)round($hoehe * $f));
    $dst = imagecreatetruecolor($nb, $nh);
    imagefill($dst, 0, 0, imagecolorallocate($dst, 255, 255, 255));
    imagecopyresampled($dst, $src, 0, 0, 0, 0, $nb, $nh, $b, $hoehe);
    imageinterlace($dst, true);
    $tmp = $ziel . '.tmp';
    if (!imagejpeg($dst, $tmp, 90) || !rename($tmp, $ziel)) {
        @unlink($tmp);
        fehler('Das Bild konnte nicht gespeichert werden (Schreibrechte oder Speicherplatz).');
    }
}

function upload(string $feld): string
{
    $f = $_FILES[$feld] ?? null;
    if (!$f || !is_string($f['tmp_name']) || $f['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'])) {
        fehler('Der Upload ist fehlgeschlagen (Datei zu groß oder Verbindung unterbrochen).');
    }
    return $f['tmp_name'];
}

// ---------- Sicherung und Wiederherstellung ----------
/** Alle Inhaltsdateien: ZIP-Name => Pfad */
/** Dateiname des Bildes, das auf der Website groß oben steht (leer = keines). */
function startbild(): string
{
    $datei = __DIR__ . '/' . WERKE . '/_startbild.txt';
    return is_file($datei) ? trim(lade_text($datei)) : '';
}

function inhalte(): array
{
    $liste = [];
    foreach (array_merge([''], unterordner()) as $o) {
        $dir = werk_ordner($o);
        foreach (scandir($dir) ?: [] as $n) {
            if ($n[0] !== '.' && is_file("$dir/$n") && (ist_bild($n) || strtolower(pathinfo($n, PATHINFO_EXTENSION)) === 'txt')) {
                $liste[WERKE . '/' . ($o === '' ? '' : "$o/") . $n] = "$dir/$n";
            }
        }
    }
    $t = __DIR__ . '/' . TEXTE;
    foreach (scandir($t) ?: [] as $n) {
        if ($n[0] !== '.' && is_file("$t/$n") && (ist_bild($n) || strtolower(pathinfo($n, PATHINFO_EXTENSION)) === 'txt')) {
            $liste[TEXTE . "/$n"] = "$t/$n";
        }
    }
    return $liste;
}

function packe(string $ziel): void
{
    if (!class_exists('ZipArchive')) {
        fehler('Die PHP-Erweiterung "zip" fehlt auf dem Server.');
    }
    $zip = new ZipArchive();
    if ($zip->open($ziel, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
        fehler('Die ZIP-Datei kann nicht angelegt werden.');
    }
    foreach (inhalte() as $name => $pfad) {
        $zip->addFile($pfad, $name);
        if (ist_bild($name)) {
            $zip->setCompressionName($name, ZipArchive::CM_STORE); // Bilder sind schon komprimiert
        }
    }
    if (!$zip->close()) {
        fehler('Die ZIP-Datei konnte nicht geschrieben werden (Speicherplatz).');
    }
}

/** Sicherung des jetzigen Stands auf dem Server, die letzten drei bleiben. */
function sichern(): void
{
    ordner_anlegen(SICHERUNGEN);
    packe(SICHERUNGEN . '/sicherung-' . date('Y-m-d_H-i-s') . '.zip');
    $alle = glob(SICHERUNGEN . '/sicherung-*.zip') ?: [];
    rsort($alle);
    foreach (array_slice($alle, 3) as $alt) {
        @unlink($alt);
    }
}

function leere_ordner(string $pfad): void
{
    foreach (scandir($pfad) ?: [] as $n) {
        if ($n === '.' || $n === '..') {
            continue;
        }
        is_dir("$pfad/$n") ? leere_ordner("$pfad/$n") : @unlink("$pfad/$n");
    }
    @rmdir($pfad);
}

/** Spielt eine Sicherung ein. Erst wird alles geprüft, dann der jetzige Stand gesichert, dann ersetzt. */
function einspielen(string $zipDatei): int
{
    $zip = new ZipArchive();
    if ($zip->open($zipDatei) !== true) {
        fehler('Das ist keine lesbare ZIP-Datei.');
    }
    $muster = '~^(?:' . WERKE . '/(?:[^/\\\\.][^/\\\\]*/)?[^/\\\\.][^/\\\\]*\.(?:jpe?g|png|webp|gif|txt)'
        . '|' . TEXTE . '/[^/\\\\.][^/\\\\]*\.(?:txt|jpe?g|png|webp))$~iu';
    $eintraege = [];
    $summe = 0;
    $hatWerke = false;
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $s = $zip->statIndex($i);
        $name = $s['name'];
        if (!preg_match($muster, $name)) {
            continue; // Ordnereinträge, Mac-Beiwerk, fremde Dateien
        }
        $summe += $s['size'];
        $eintraege[$i] = $name;
        $hatWerke = $hatWerke || str_starts_with($name, WERKE . '/');
    }
    if (!$eintraege) {
        fehler('In der ZIP-Datei sind keine Bilder oder Texte (erwartet: Ordner "werke" und "texte").');
    }
    if ($summe > 2_000_000_000 || count($eintraege) > 5000) {
        fehler('Die ZIP-Datei ist zu groß.');
    }
    // alle Dateien zuerst in einen Zwischenordner, damit ein Fehler nichts beschädigt
    ordner_anlegen(TEMP);
    $zwischen = TEMP . '/neu-' . bin2hex(random_bytes(6));
    mkdir($zwischen);
    try {
        foreach ($eintraege as $i => $name) {
            $daten = $zip->getFromIndex($i);
            if ($daten === false) {
                fehler("Die Datei $name ist in der ZIP beschädigt.");
            }
            if (ist_bild($name) && !@getimagesizefromstring($daten)) {
                fehler("$name ist kein gültiges Bild.");
            }
            if (!is_dir(dirname("$zwischen/$name"))) {
                mkdir(dirname("$zwischen/$name"), 0755, true);
            }
            if (file_put_contents("$zwischen/$name", $daten) === false) {
                fehler('Nicht genug Speicherplatz.');
            }
        }
        $zip->close();
        sichern();
        if ($hatWerke) {
            foreach (inhalte() as $name => $pfad) {
                if (str_starts_with($name, WERKE . '/')) {
                    @unlink($pfad);
                }
            }
            foreach (unterordner() as $o) {
                @rmdir(werk_ordner($o)); // nur wenn leer
            }
        }
        foreach ($eintraege as $name) {
            $ziel = __DIR__ . "/$name";
            if (!is_dir(dirname($ziel))) {
                mkdir(dirname($ziel), 0755, true);
            }
            rename("$zwischen/$name", $ziel);
        }
    } finally {
        leere_ordner($zwischen);
    }
    return count($eintraege);
}

function sicherung_pfad(string $name): string
{
    if (!preg_match('/^sicherung-[\d_-]+\.zip$/', $name) || !is_file(SICHERUNGEN . '/' . $name)) {
        fehler('Diese Sicherung gibt es nicht.');
    }
    return SICHERUNGEN . '/' . $name;
}

function sende_zip(string $pfad, string $name): never
{
    header('Content-Type: application/zip');
    header('Content-Disposition: attachment; filename="' . $name . '"');
    header('Content-Length: ' . filesize($pfad));
    while (ob_get_level()) {
        ob_end_clean();
    }
    readfile($pfad);
    exit;
}

// ---------- Aktionen ----------
function p(string $k): string
{
    return is_string($_POST[$k] ?? null) ? $_POST[$k] : '';
}

function aktion(string $a): array
{
    switch ($a) {
        case 'liste':
            $ordner = [];
            foreach (array_merge([''], unterordner()) as $o) {
                $dir = werk_ordner($o);
                $bilder = array_values(array_filter(scandir($dir) ?: [], fn($n) => $n[0] !== '.' && is_file("$dir/$n") && ist_bild($n)));
                natcasesort($bilder);
                $ordner[] = ['name' => $o, 'bilder' => array_values(array_map(
                    fn($n) => ['name' => $n, 'v' => filemtime("$dir/$n")] + lese_werk(txt_zu("$dir/$n")),
                    $bilder
                ))];
            }
            $korb = [];
            foreach (glob(PAPIERKORB . '/*/info.json') ?: [] as $i) {
                $d = json_decode((string)file_get_contents($i), true);
                if (is_array($d)) {
                    $korb[] = ['id' => basename(dirname($i))] + $d;
                }
            }
            usort($korb, fn($x, $y) => strcmp($y['id'], $x['id']));
            $sich = array_map('basename', glob(SICHERUNGEN . '/sicherung-*.zip') ?: []);
            rsort($sich);
            $texte = [];
            foreach (SEITEN as $k => $label) {
                $bild = null;
                foreach (ENDUNGEN as $e) {
                    foreach ([$e, strtoupper($e)] as $x) {
                        $f = __DIR__ . '/' . TEXTE . "/$k.$x";
                        if ($bild === null && $e !== 'gif' && is_file($f)) {
                            $bild = filemtime($f);
                        }
                    }
                }
                $texte[$k] = ['label' => $label, 'inhalt' => lade_text(__DIR__ . '/' . TEXTE . "/$k.txt"), 'bild' => $bild];
            }
            return ['ordner' => $ordner, 'startbild' => startbild(), 'papierkorb' => $korb, 'sicherungen' => $sich, 'texte' => $texte];

        case 'hochladen':
            $dir = werk_ordner(p('ordner'));
            $stamm = freier_stamm($dir, sauber(pathinfo(p('name'), PATHINFO_FILENAME)));
            als_jpeg(upload('datei'), "$dir/$stamm.jpg");
            return ['name' => "$stamm.jpg"];

        case 'startbild': // großes Bild oben auf der Website, nur aus dem Hauptordner
            $name = basename(werk_bild('', p('name')));
            if (p('an') === '1') {
                schreibe(__DIR__ . '/' . WERKE . '/_startbild.txt', "$name\n");
            } elseif (startbild() === $name) {
                @unlink(__DIR__ . '/' . WERKE . '/_startbild.txt');
            }
            return [];

        case 'speichern':
            $bild = werk_bild(p('ordner'), p('name'));
            $titel = trim(preg_replace('/\s+/u', ' ', p('titel')));
            $unter = trim(preg_replace('/\s+/u', ' ', p('unterzeile')));
            $text = trim(str_replace(["\r\n", "\r"], "\n", p('text')));
            $txt = txt_zu($bild) ?? dirname($bild) . '/' . pathinfo($bild, PATHINFO_FILENAME) . '.txt';
            if ($titel === '' && $unter === '' && $text === '') {
                if (is_file($txt)) {
                    unlink($txt);
                }
                return [];
            }
            if ($titel === '') {
                fehler('Bitte einen Titel angeben.');
            }
            if ($text !== '' && $unter === '') {
                fehler('Für eine Beschreibung braucht es auch eine Unterzeile.');
            }
            if (preg_match('/^(\p{L}[\p{L}\p{N} _-]{0,24})\s*:/u', $titel, $m) && isset(ALT_SCHLUESSEL[mb_strtolower(trim($m[1]))])) {
                fehler('Der Titel darf nicht mit "' . trim($m[1]) . ':" beginnen.');
            }
            schreibe($txt, implode("\n", array_filter([$titel, $unter, $text], fn($z) => $z !== '')) . "\n");
            return [];

        case 'verschieben':
            $bild = werk_bild(p('ordner'), p('name'));
            $ziel = werk_ordner(p('ziel'));
            if (realpath($ziel) === realpath(dirname($bild))) {
                return ['name' => basename($bild)];
            }
            $txt = txt_zu($bild);
            $stamm = freier_stamm($ziel, pathinfo($bild, PATHINFO_FILENAME));
            $neu = $stamm . '.' . pathinfo($bild, PATHINFO_EXTENSION);
            if (!rename($bild, "$ziel/$neu")) {
                fehler('Verschieben fehlgeschlagen.');
            }
            if ($txt) {
                rename($txt, "$ziel/$stamm.txt");
            }
            return ['name' => $neu];

        case 'loeschen':
            $bild = werk_bild(p('ordner'), p('name'));
            ordner_anlegen(PAPIERKORB);
            $id = date('Y-m-d_H-i-s') . '-' . bin2hex(random_bytes(3));
            mkdir(PAPIERKORB . "/$id");
            $txt = txt_zu($bild);
            $info = ['ordner' => p('ordner'), 'name' => basename($bild), 'titel' => lese_werk($txt)['titel'], 'txt' => $txt ? basename($txt) : null];
            file_put_contents(PAPIERKORB . "/$id/info.json", json_encode($info, JSON_UNESCAPED_UNICODE));
            rename($bild, PAPIERKORB . "/$id/bild");
            if ($txt) {
                rename($txt, PAPIERKORB . "/$id/text");
            }
            return [];

        case 'zurueck':
            $id = p('id');
            $q = PAPIERKORB . "/$id";
            if (!preg_match('/^[\d_-]+-[0-9a-f]+$/', $id) || !is_file("$q/info.json")) {
                fehler('Diesen Eintrag gibt es nicht.');
            }
            $d = json_decode((string)file_get_contents("$q/info.json"), true);
            $o = (string)$d['ordner'];
            if ($o !== '' && !in_array($o, unterordner(), true)) {
                mkdir(__DIR__ . '/' . WERKE . '/' . sauber($o));
            }
            $dir = werk_ordner($o);
            $name = basename((string)$d['name']);
            $stamm = freier_stamm($dir, pathinfo($name, PATHINFO_FILENAME));
            if (!ist_bild($name) || !rename("$q/bild", "$dir/$stamm." . pathinfo($name, PATHINFO_EXTENSION))) {
                fehler('Zurückholen fehlgeschlagen.');
            }
            if (is_file("$q/text")) {
                rename("$q/text", "$dir/$stamm.txt");
            }
            leere_ordner($q);
            return [];

        case 'korb_leeren':
            if (is_dir(PAPIERKORB)) {
                leere_ordner(PAPIERKORB);
            }
            return [];

        case 'ordner_neu':
            $n = sauber(p('neu'));
            $pfad = __DIR__ . '/' . WERKE . "/$n";
            if (file_exists($pfad) || !mkdir($pfad)) {
                fehler('Diesen Ordner gibt es schon.');
            }
            return ['name' => $n];

        case 'ordner_umbenennen':
            $alt = p('ordner');
            if ($alt === '') {
                fehler('Der Hauptordner kann nicht umbenannt werden.');
            }
            $von = werk_ordner($alt);
            $n = sauber(p('neu'));
            $pfad = __DIR__ . '/' . WERKE . "/$n";
            if ($n !== $alt && ((file_exists($pfad) && mb_strtolower($n) !== mb_strtolower($alt)) || !rename($von, $pfad))) {
                fehler('Umbenennen fehlgeschlagen. Gibt es den Namen schon?');
            }
            return ['name' => $n];

        case 'ordner_loeschen':
            if (p('ordner') === '') {
                fehler('Der Hauptordner kann nicht gelöscht werden.');
            }
            if (!@rmdir(werk_ordner(p('ordner')))) {
                fehler('Der Ordner ist nicht leer. Bitte zuerst die Bilder verschieben oder löschen.');
            }
            return [];

        case 'text_speichern':
        case 'seitenbild':
        case 'seitenbild_weg':
            $k = p('seite');
            if (!isset(SEITEN[$k])) {
                fehler('Unbekannte Seite.');
            }
            $t = __DIR__ . '/' . TEXTE;
            if ($a === 'text_speichern') {
                $datei = "$t/$k.txt";
                if (is_file($datei)) { // vorherige Fassung aufheben (eine je Seite)
                    ordner_anlegen(DATEN . '/textstaende');
                    copy($datei, DATEN . "/textstaende/$k.txt");
                }
                schreibe($datei, rtrim(str_replace(["\r\n", "\r"], "\n", p('inhalt'))) . "\n");
                return [];
            }
            $neu = "$t/$k.jpg.neu";
            if ($a === 'seitenbild') {
                als_jpeg(upload('datei'), $neu);
            }
            foreach (['jpg', 'jpeg', 'png', 'webp', 'JPG', 'JPEG', 'PNG', 'WEBP'] as $e) {
                if (is_file("$t/$k.$e")) {
                    unlink("$t/$k.$e");
                }
            }
            if ($a === 'seitenbild') {
                rename($neu, "$t/$k.jpg");
            }
            return [];

        case 'teil': // ein Stück einer Backup-ZIP (umgeht die Upload-Grenze des Hosters)
            ordner_anlegen(TEMP);
            $ziel = TEMP . '/upload-' . hash('sha256', session_id()) . '.zip';
            $nr = (int)p('nr');
            if ($nr === 0) {
                @unlink($ziel);
            }
            if (is_file($ziel) && filesize($ziel) > 2_000_000_000) {
                fehler('Die ZIP-Datei ist zu groß.');
            }
            file_put_contents($ziel, (string)file_get_contents(upload('datei')), FILE_APPEND);
            if (p('letzter') !== '1') {
                return [];
            }
            try {
                return ['anzahl' => einspielen($ziel)];
            } finally {
                @unlink($ziel);
            }

        case 'sicherung_einspielen':
            $kopie = TEMP . '/auswahl-' . bin2hex(random_bytes(4)) . '.zip';
            ordner_anlegen(TEMP);
            copy(sicherung_pfad(p('datei')), $kopie); // das Einspielen legt selbst eine neue Sicherung an
            try {
                return ['anzahl' => einspielen($kopie)];
            } finally {
                @unlink($kopie);
            }
    }
    fehler('Unbekannte Aktion.');
}

// ---------- Anmeldung ----------
$zugang = is_file(ZUGANG) ? (array)include ZUGANG : [];
$angemeldet = !empty($_SESSION['ok']) && $zugang && hash_equals((string)$_SESSION['ok'], hash('sha256', $zugang['hash']));
$meldung = '';

function speichere_zugang(array $z): void
{
    ordner_anlegen(DATEN);
    schreibe(ZUGANG, '<?php return ' . var_export($z, true) . ";\n");
    if (function_exists('opcache_invalidate')) {
        opcache_invalidate(ZUGANG, true);
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($_SESSION['token'], p('token'))) {
        if ($angemeldet && !isset($_POST['form'])) {
            http_response_code(403);
            header('Content-Type: application/json');
            exit(json_encode(['ok' => false, 'fehler' => 'Die Sitzung ist abgelaufen. Bitte die Seite neu laden.']));
        }
        $meldung = 'Die Seite war zu lange offen. Bitte noch einmal versuchen.';
    } elseif (p('form') === 'einrichten' && !$zugang && is_file(EINRICHTEN)) {
        $wort = trim(lade_text(EINRICHTEN));
        if ($wort === '' || !hash_equals($wort, trim(p('wort')))) {
            sleep(2);
            $meldung = 'Das Einrichtungswort stimmt nicht.';
        } elseif (mb_strlen(p('passwort')) < 10) {
            $meldung = 'Das Passwort braucht mindestens 10 Zeichen.';
        } elseif (p('passwort') !== p('passwort2')) {
            $meldung = 'Die beiden Passwörter sind verschieden.';
        } else {
            try {
                speichere_zugang(['hash' => password_hash(p('passwort'), PASSWORD_DEFAULT), 'fehler' => []]);
                @unlink(EINRICHTEN);
                header('Location: verwalten.php');
                exit;
            } catch (RuntimeException $e) {
                $meldung = $e->getMessage();
            }
        }
    } elseif (p('form') === 'anmelden' && $zugang) {
        $wer = hash('sha256', (string)($_SERVER['REMOTE_ADDR'] ?? ''));
        $zugang['fehler'] = array_filter($zugang['fehler'] ?? [], fn($f) => $f[1] > time() - 900);
        [$anzahl] = $zugang['fehler'][$wer] ?? [0, 0];
        if ($anzahl >= 5) {
            $meldung = 'Zu viele Fehlversuche. Bitte 15 Minuten warten.';
        } elseif (password_verify(p('passwort'), $zugang['hash'])) {
            unset($zugang['fehler'][$wer]);
            speichere_zugang($zugang);
            session_regenerate_id(true);
            $_SESSION['ok'] = hash('sha256', $zugang['hash']);
            header('Location: verwalten.php');
            exit;
        } else {
            $zugang['fehler'][$wer] = [$anzahl + 1, time()];
            speichere_zugang($zugang);
            sleep(2);
            $meldung = 'Das Passwort stimmt nicht.';
        }
    } elseif (p('form') === 'abmelden') {
        $_SESSION = [];
        session_destroy();
        header('Location: verwalten.php');
        exit;
    } elseif ($angemeldet) {
        session_write_close();
        set_time_limit(600);
        ob_start();
        try {
            if (p('form') === 'backup') {
                ordner_anlegen(TEMP);
                $z = TEMP . '/backup-' . bin2hex(random_bytes(6)) . '.zip';
                register_shutdown_function(fn() => @unlink($z));
                packe($z);
                sende_zip($z, 'portfolio-backup-' . date('Y-m-d_H-i') . '.zip');
            }
            if (p('form') === 'sicherung_laden') {
                sende_zip(sicherung_pfad(p('datei')), p('datei'));
            }
            $erg = ['ok' => true] + aktion(p('aktion'));
        } catch (RuntimeException $e) {
            $erg = ['ok' => false, 'fehler' => $e->getMessage()];
        } catch (Throwable $e) {
            error_log('verwalten.php: ' . $e->getMessage());
            $erg = ['ok' => false, 'fehler' => 'Unerwarteter Fehler. Bitte die Seite neu laden.'];
        }
        ob_end_clean();
        header('Content-Type: application/json');
        echo json_encode($erg, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        exit;
    } elseif (!isset($_POST['form'])) {
        http_response_code(403);
        header('Content-Type: application/json');
        exit(json_encode(['ok' => false, 'fehler' => 'Bitte neu anmelden (Seite neu laden).']));
    }
}
$token = h($_SESSION['token']);
?><!doctype html>
<html lang="de">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<title>Verwaltung</title>
<style>
*{box-sizing:border-box}
body{margin:0;background:#fff;color:#111;font:16px/1.5 "Noto Sans","Helvetica Neue",Helvetica,Arial,sans-serif}
@font-face{font-family:"Noto Sans";src:url(fonts/noto-sans-latin-wght-normal.woff2) format("woff2");font-weight:100 900;font-display:swap}
.seite{max-width:1200px;margin:0 auto;padding:20px clamp(14px,4vw,40px) 80px}
h1{font-weight:300;font-size:28px;margin:0}
h2{font-size:13px;font-weight:500;letter-spacing:.1em;text-transform:uppercase;color:#6f6f6f;margin:32px 0 12px}
.kopf{display:flex;flex-wrap:wrap;gap:12px;align-items:center;justify-content:space-between}
button,.knopf{font:inherit;font-size:15px;background:#fff;color:#111;border:1px solid #ccc;border-radius:4px;padding:9px 16px;cursor:pointer;text-decoration:none;display:inline-block}
button:hover,.knopf:hover{border-color:#111}
button.haupt{background:#111;color:#fff;border-color:#111}
button.rot{color:#a11}
button:disabled{opacity:.4;cursor:default}
input,textarea,select{font:inherit;width:100%;border:1px solid #ccc;border-radius:4px;padding:9px 10px;background:#fff;color:#111}
textarea{resize:vertical}
label{display:block;font-size:13px;color:#6f6f6f;margin:12px 0 4px}
.reiter{display:flex;gap:24px;border-bottom:1px solid #e6e6e6;margin:24px 0;flex-wrap:wrap}
.reiter button{border:0;border-bottom:2px solid transparent;border-radius:0;padding:8px 0;color:#6f6f6f;text-transform:uppercase;letter-spacing:.1em;font-size:13px}
.reiter button[aria-selected=true]{color:#111;border-bottom-color:#111}
.reihe{display:flex;flex-wrap:wrap;gap:8px;align-items:center}
.reihe button[aria-pressed=true]{background:#111;color:#fff;border-color:#111}
.ablage{display:block;border:2px dashed #ccc;border-radius:6px;text-align:center;padding:28px 14px;margin:16px 0;color:#6f6f6f;cursor:pointer;font-size:15px}
.ablage.ueber{border-color:#111;color:#111}
.gitter{display:grid;grid-template-columns:repeat(auto-fill,minmax(150px,1fr));gap:16px}
.karte{border:0;padding:0;text-align:left;background:none;min-width:0}
.karte img{width:100%;aspect-ratio:1;object-fit:contain;background:#f1f1f1;display:block}
.karte b{display:block;font-weight:500;font-size:13px;margin-top:6px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.karte span{display:block;font-size:12px;color:#6f6f6f;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.karte.offen b{color:#a60}
dialog{border:0;border-radius:8px;padding:20px;width:min(900px,96vw);max-height:94vh;box-shadow:0 10px 50px rgba(0,0,0,.3)}
dialog::backdrop{background:rgba(0,0,0,.45)}
.zwei{display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1fr);gap:24px}
.zwei img{width:100%;max-height:70vh;object-fit:contain;background:#f1f1f1}
@media (max-width:700px){.zwei{grid-template-columns:1fr}.zwei img{max-height:35vh}}
.liste{list-style:none;padding:0;margin:0}
.liste li{display:flex;flex-wrap:wrap;gap:8px;justify-content:space-between;align-items:center;padding:8px 0;border-bottom:1px solid #e6e6e6}
#status{position:fixed;left:50%;bottom:20px;transform:translateX(-50%);background:#111;color:#fff;padding:10px 18px;border-radius:6px;font-size:14px;max-width:92vw;z-index:9}
#status.fehler{background:#a11}
dialog #dstatus{color:#a11;font-size:14px;min-height:1.5em;margin:8px 0 0}
.anmeldung{max-width:380px;margin:10vh auto}
.anmeldung button{margin-top:20px;width:100%}
.meldung{color:#a11}
.hinweis{color:#6f6f6f;font-size:14px;max-width:44em}
#seitenbild img{max-width:240px;display:block;margin-bottom:10px}
#schnitt{text-align:center}
#schnitt p{margin:0 0 10px}
.buehne{display:inline-block;position:relative;overflow:hidden;line-height:0;touch-action:none;cursor:crosshair;background:#f1f1f1;user-select:none}
.buehne canvas{max-width:100%;max-height:56vh}
.auswahl{position:absolute;border:1px solid #fff;outline:1px solid #111;box-shadow:0 0 0 9999px rgba(0,0,0,.45)}
.auswahl i{position:absolute;width:14px;height:14px;background:#fff;border:1px solid #111}
.auswahl i:nth-child(1){left:0;top:0}
.auswahl i:nth-child(2){right:0;top:0}
.auswahl i:nth-child(3){left:0;bottom:0}
.auswahl i:nth-child(4){right:0;bottom:0}
#schnitt .reihe{justify-content:center;margin-top:12px}
#schnitt label{margin:12px auto 0;max-width:340px}
#schnitt input[type=range]{border:0;padding:0;max-width:340px;display:block;margin:0 auto}
@media (max-width:700px){dialog#schnitt{padding:12px}.buehne canvas{max-height:40vh}#schnitt button{font-size:14px;padding:7px 10px}}
[hidden]{display:none!important}
</style>
</head>
<body>
<?php if (!$angemeldet): ?>
<div class="seite anmeldung">
  <h1>Verwaltung</h1>
<?php if ($meldung !== ''): ?><p class="meldung"><?= h($meldung) ?></p><?php endif; ?>
<?php if ($zugang): ?>
  <form method="post">
    <input type="hidden" name="token" value="<?= $token ?>"><input type="hidden" name="form" value="anmelden">
    <label for="pw">Passwort</label><input type="password" id="pw" name="passwort" autocomplete="current-password" required autofocus>
    <button class="haupt">Anmelden</button>
  </form>
<?php elseif (is_file(EINRICHTEN)): ?>
  <p class="hinweis">Einmaliges Einrichten: Einrichtungswort aus der hochgeladenen Datei eingeben und ein Passwort festlegen.</p>
  <form method="post">
    <input type="hidden" name="token" value="<?= $token ?>"><input type="hidden" name="form" value="einrichten">
    <label for="wort">Einrichtungswort</label><input id="wort" name="wort" required autocomplete="off">
    <label for="p1">Neues Passwort (mindestens 10 Zeichen)</label><input type="password" id="p1" name="passwort" autocomplete="new-password" minlength="10" required>
    <label for="p2">Passwort wiederholen</label><input type="password" id="p2" name="passwort2" autocomplete="new-password" minlength="10" required>
    <button class="haupt">Einrichten</button>
  </form>
<?php else: ?>
  <p class="hinweis">Noch nicht eingerichtet. Lege eine Textdatei <b>verwaltung-daten/einrichten.txt</b> mit einem selbst gewählten Wort an, lade sie per FTP hoch und lade diese Seite neu.</p>
<?php endif; ?>
</div>
<?php else: ?>
<div class="seite">
  <div class="kopf">
    <h1>Verwaltung</h1>
    <div class="reihe">
      <a class="knopf" href="./" target="_blank" rel="noopener">Website ansehen</a>
      <form method="post"><input type="hidden" name="token" value="<?= $token ?>"><input type="hidden" name="form" value="abmelden"><button>Abmelden</button></form>
    </div>
  </div>
  <div class="reiter" role="tablist">
    <button role="tab" data-r="bilder" aria-selected="true">Bilder</button>
    <button role="tab" data-r="texte">Texte</button>
    <button role="tab" data-r="sicherung">Backup</button>
    <button role="tab" data-r="korb">Papierkorb</button>
  </div>

  <section id="r-bilder">
    <div class="reihe" id="ordner"></div>
    <div class="reihe" style="margin-top:8px">
      <button id="o-neu">Neuer Ordner</button>
      <button id="o-um">Ordner umbenennen</button>
      <button id="o-weg" class="rot">Leeren Ordner löschen</button>
    </div>
    <label class="ablage" id="ablage">Bilder hierher ziehen oder antippen zum Auswählen
      <input type="file" id="dateien" accept="image/*,.tif,.tiff,.psd,.psb" multiple hidden></label>
    <div class="gitter" id="gitter"></div>
    <p class="hinweis">Die Bilder erscheinen nach Dateinamen sortiert. Unterordner stehen auf der Website umgekehrt sortiert, der mit der höchsten Jahreszahl am Anfang zuerst. Titel in Orange: noch ohne Text.</p>
  </section>

  <section id="r-texte" hidden>
    <div class="reihe" id="seitenwahl"></div>
    <label for="inhalt">Text</label>
    <textarea id="inhalt" rows="20" spellcheck="true"></textarea>
    <p class="hinweis" id="schreibweise"></p>
    <button class="haupt" id="t-speichern">Text speichern</button>
    <h2>Bild unter dem Text</h2>
    <div id="seitenbild"></div>
    <div class="reihe">
      <label class="knopf" style="margin:0;color:#111;font-size:15px">Bild wählen<input type="file" id="sbild" accept="image/*,.tif,.tiff,.psd,.psb" hidden></label>
      <button class="rot" id="sbild-weg">Bild entfernen</button>
    </div>
  </section>

  <section id="r-sicherung" hidden>
    <h2>Backup herunterladen</h2>
    <p class="hinweis">Eine ZIP-Datei mit allen Bildern und Texten.</p>
    <form method="post"><input type="hidden" name="token" value="<?= $token ?>"><input type="hidden" name="form" value="backup"><button class="haupt">Backup herunterladen</button></form>
    <h2>Backup wiederherstellen</h2>
    <p class="hinweis">Ersetzt alle Bilder und Werktexte durch den Inhalt der ZIP-Datei. Der jetzige Stand wird vorher automatisch gesichert.</p>
    <label class="knopf" style="color:#111;font-size:15px">ZIP-Datei wählen<input type="file" id="zip" accept=".zip,application/zip" hidden></label>
    <h2>Automatische Sicherungen auf dem Server</h2>
    <ul class="liste" id="sicherungen"></ul>
  </section>

  <section id="r-korb" hidden>
    <ul class="liste" id="korb"></ul>
    <p><button class="rot" id="leeren">Papierkorb endgültig leeren</button></p>
  </section>
</div>

<dialog id="dlg">
  <div class="zwei">
    <img id="d-bild" alt="">
    <div>
      <label for="d-titel">Titel</label><input id="d-titel">
      <label for="d-unter">Unterzeile (Technik, Maße, Ort, Jahr)</label><input id="d-unter">
      <label for="d-text">Beschreibung (optional)</label><textarea id="d-text" rows="5"></textarea>
      <label for="d-ordner">Ordner</label><select id="d-ordner"></select>
      <label id="d-start-zeile" style="color:#111;font-size:15px"><input type="checkbox" id="d-start" style="width:auto;margin-right:8px">Als großes Startbild zeigen</label>
      <p id="dstatus"></p>
      <div class="reihe">
        <button class="haupt" id="d-weiter">Speichern und weiter</button>
        <button id="d-speichern">Speichern</button>
        <button id="d-zu">Schließen</button>
        <button class="rot" id="d-weg">Löschen</button>
      </div>
    </div>
  </div>
</dialog>
<dialog id="schnitt">
  <p id="s-name"></p>
  <div class="buehne" id="s-buehne"><canvas id="s-bild"></canvas><div class="auswahl" id="s-auswahl"><i></i><i></i><i></i><i></i></div></div>
  <p class="hinweis" style="margin:8px auto 0">Zum Zuschneiden mit Maus oder Finger einen Rahmen über das Bild ziehen.</p>
  <label for="s-fein">Gerade richten: <span id="s-grad"></span></label><input type="range" id="s-fein" min="-10" max="10" step="0.1">
  <div class="reihe">
    <button id="s-links">Nach links drehen</button>
    <button id="s-rechts">Nach rechts drehen</button>
    <button id="s-neu">Zurücksetzen</button>
  </div>
  <div class="reihe">
    <button class="haupt" id="s-hoch">Hochladen</button>
    <button id="s-alle">Diese und alle übrigen hochladen</button>
    <button id="s-weiter">Dieses Bild auslassen</button>
    <button id="s-ab">Abbrechen</button>
  </div>
</dialog>
<div id="status" hidden></div>

<script>
(function () {
  'use strict';
  var TOKEN = <?= json_encode($_SESSION['token']) ?>;
  var daten = null, ordner = '', seite = 'vita', offen = null, uhr;
  var $ = function (id) { return document.getElementById(id); };
  var HILFE = {
    vita: 'Eine Zeile pro Eintrag: Jahr, Doppelpunkt, Leerzeichen, Text. Beispiel "1959 bis 1965: Studium". "# Text" ist eine Zwischenüberschrift. Zeilen mit // werden nicht angezeigt.',
    links: 'Eine Zeile pro Link: Titel | https://adresse | Zusatz. "# Text" ist eine Überschrift. Zeilen mit // werden nicht angezeigt.'
  };
  HILFE.ausstellungen = HILFE.vita;

  function zeige(text, fehler, bleibt) {
    var s = $('status');
    s.textContent = text; s.className = fehler ? 'fehler' : ''; s.hidden = false;
    if ($('dlg').open && fehler) $('dstatus').textContent = text;
    clearTimeout(uhr);
    if (!bleibt) uhr = setTimeout(function () { s.hidden = true; }, fehler ? 7000 : 2500);
  }

  async function api(aktion, felder, datei) {
    var f = new FormData();
    f.append('token', TOKEN); f.append('aktion', aktion);
    for (var k in felder || {}) f.append(k, felder[k]);
    if (datei) f.append('datei', datei, 'datei');
    var antwort, j;
    try {
      antwort = await fetch('verwalten.php', { method: 'POST', body: f });
      j = await antwort.json();
    } catch (e) {
      throw new Error('Keine gültige Antwort vom Server. Ist die Verbindung in Ordnung?');
    }
    if (!j.ok) throw new Error(j.fehler);
    return j;
  }

  /** Führt eine Aktion aus, meldet Fehler und lädt die Ansicht neu. */
  async function tue(fn, erfolg) {
    try { await fn(); await lade(); if (erfolg) zeige(erfolg); return true; }
    catch (e) { zeige(e.message, true); return false; }
  }

  function el(tag, text, eigenschaften) {
    var e = document.createElement(tag);
    if (text) e.textContent = text;
    Object.assign(e, eigenschaften || {});
    return e;
  }

  function werkeUrl(o, b) {
    return 'index.php?i=' + encodeURIComponent((o ? o + '/' : '') + b.name) + '&v=' + b.v;
  }

  function aktuell() {
    return daten.ordner.find(function (o) { return o.name === ordner; }) || daten.ordner[0];
  }

  async function lade() {
    daten = await api('liste');
    ordner = aktuell().name;
    zeichne();
  }

  function zeichne() {
    var o = aktuell();
    $('ordner').replaceChildren.apply($('ordner'), daten.ordner.map(function (x) {
      var b = el('button', (x.name || 'Hauptordner') + ' (' + x.bilder.length + ')');
      b.setAttribute('aria-pressed', x.name === ordner);
      b.onclick = function () { ordner = x.name; zeichne(); };
      return b;
    }));
    $('o-um').hidden = !ordner;
    $('o-weg').hidden = !ordner || o.bilder.length > 0;
    $('gitter').replaceChildren.apply($('gitter'), o.bilder.map(function (b) {
      var k = el('button', '', { className: 'karte' + (b.titel ? '' : ' offen') });
      k.append(el('img', '', { src: werkeUrl(o.name, b) + '&s=k', loading: 'lazy', alt: '' }),
        el('b', b.titel || b.name), el('span', (!o.name && daten.startbild === b.name ? 'Startbild · ' : '') + b.unterzeile));
      k.onclick = function () { oeffne(b); };
      return k;
    }));

    var t = daten.texte[seite];
    $('seitenwahl').replaceChildren.apply($('seitenwahl'), Object.keys(daten.texte).map(function (k) {
      var b = el('button', daten.texte[k].label);
      b.setAttribute('aria-pressed', k === seite);
      b.onclick = function () {
        if (textGeaendert() && !confirm('Die Änderungen an diesem Text sind nicht gespeichert. Verwerfen?')) return;
        seite = k; $('inhalt').dataset.seite = ''; zeichne();
      };
      return b;
    }));
    if ($('inhalt').dataset.seite !== seite || !textGeaendert()) {
      $('inhalt').value = $('inhalt').dataset.alt = t.inhalt;
      $('inhalt').dataset.seite = seite;
    }
    $('schreibweise').textContent = HILFE[seite];
    $('seitenbild').replaceChildren(t.bild
      ? el('img', '', { src: 'index.php?b=' + seite + '&v=' + t.bild, alt: '' })
      : el('p', 'Kein Bild.', { className: 'hinweis' }));
    $('sbild-weg').hidden = !t.bild;

    $('sicherungen').replaceChildren.apply($('sicherungen'), daten.sicherungen.length ? daten.sicherungen.map(function (n) {
      var li = el('li'), r = el('div', '', { className: 'reihe' });
      var laden = el('button', 'Herunterladen'), zurueck = el('button', 'Wiederherstellen');
      laden.onclick = function () { formular({ form: 'sicherung_laden', datei: n }); };
      zurueck.onclick = function () {
        if (confirm('Alle Bilder und Werktexte durch die Sicherung ' + n + ' ersetzen?')) {
          zeige('Stelle wieder her ...', false, true);
          tue(function () { return api('sicherung_einspielen', { datei: n }); }, 'Wiederhergestellt.');
        }
      };
      r.append(laden, zurueck);
      li.append(el('span', n.replace('sicherung-', '').replace('.zip', '').replace('_', ', ')), r);
      return li;
    }) : [el('li', 'Noch keine.')]);

    $('korb').replaceChildren.apply($('korb'), daten.papierkorb.length ? daten.papierkorb.map(function (e) {
      var li = el('li'), b = el('button', 'Zurückholen');
      b.onclick = function () { tue(function () { return api('zurueck', { id: e.id }); }, 'Zurückgeholt.'); };
      li.append(el('span', (e.titel || e.name) + (e.ordner ? ' (' + e.ordner + ')' : '') + ', gelöscht am ' + e.id.slice(0, 10)), b);
      return li;
    }) : [el('li', 'Der Papierkorb ist leer.')]);
    $('leeren').hidden = !daten.papierkorb.length;
  }

  function formular(felder) {
    var f = el('form', '', { method: 'post', action: 'verwalten.php' });
    felder.token = TOKEN;
    for (var k in felder) f.append(el('input', '', { type: 'hidden', name: k, value: felder[k] }));
    document.body.append(f); f.submit(); f.remove();
  }

  // ---------- Werk bearbeiten ----------
  function werte() { return JSON.stringify([$('d-titel').value, $('d-unter').value, $('d-text').value, $('d-ordner').value, $('d-start').checked]); }

  function oeffne(b) {
    offen = { bild: b, ordner: ordner };
    $('d-bild').src = werkeUrl(ordner, b) + '&s=t';
    $('d-titel').value = b.titel; $('d-unter').value = b.unterzeile; $('d-text').value = b.text;
    $('d-ordner').replaceChildren.apply($('d-ordner'), daten.ordner.map(function (o) {
      return el('option', o.name || 'Hauptordner', { value: o.name, selected: o.name === ordner });
    }));
    $('d-start').checked = !ordner && daten.startbild === b.name;
    $('d-start-zeile').hidden = !!ordner;
    $('d-ordner').onchange = function () { $('d-start-zeile').hidden = !!this.value; };
    $('dstatus').textContent = '';
    offen.alt = werte();
    if (!$('dlg').open) $('dlg').showModal();
  }

  async function speichereWerk(weiter) {
    var liste = aktuell().bilder.map(function (b) { return b.name; });
    var naechster = liste[liste.indexOf(offen.bild.name) + 1];
    var ziel = $('d-ordner').value;
    $('dstatus').textContent = '';
    var ok = await tue(async function () {
      await api('speichern', { ordner: offen.ordner, name: offen.bild.name, titel: $('d-titel').value, unterzeile: $('d-unter').value, text: $('d-text').value });
      if (!offen.ordner && !ziel) await api('startbild', { name: offen.bild.name, an: $('d-start').checked ? '1' : '0' });
      if (!offen.ordner && ziel && daten.startbild === offen.bild.name) await api('startbild', { name: offen.bild.name, an: '0' });
      if (ziel !== offen.ordner) await api('verschieben', { ordner: offen.ordner, name: offen.bild.name, ziel: ziel });
    }, 'Gespeichert.');
    if (!ok) return;
    var n = weiter && aktuell().bilder.find(function (b) { return b.name === naechster; });
    if (n) oeffne(n); else $('dlg').close();
  }

  function schliessen() {
    if (werte() !== offen.alt && !confirm('Die Änderungen sind nicht gespeichert. Trotzdem schließen?')) return;
    $('dlg').close();
  }

  $('d-weiter').onclick = function () { speichereWerk(true); };
  $('d-speichern').onclick = function () { speichereWerk(false); };
  $('d-zu').onclick = schliessen;
  $('dlg').addEventListener('cancel', function (e) { e.preventDefault(); schliessen(); });
  $('d-weg').onclick = async function () {
    if (!confirm('Dieses Bild in den Papierkorb legen?')) return;
    if (await tue(function () { return api('loeschen', { ordner: offen.ordner, name: offen.bild.name }); }, 'In den Papierkorb gelegt.')) $('dlg').close();
  };

  // ---------- TIFF und PSD selbst lesen (das kann der Browser nicht) ----------
  var MAXPIXEL = 150e6;

  function pruefeGroesse(b, h) {
    if (!b || !h) throw new Error('Die Datei ist beschädigt.');
    if (b * h > MAXPIXEL) throw new Error('Das Bild ist zu groß. Bitte kleiner speichern.');
  }

  // Lauflängen-Kompression, kommt in TIFF und PSD vor
  function packbits(quelle, ziel) {
    var i = 0, o = 0;
    while (i < quelle.length && o < ziel.length) {
      var n = quelle[i++];
      if (n < 128) {
        var stueck = quelle.subarray(i, i + Math.min(n + 1, ziel.length - o));
        ziel.set(stueck, o); i += n + 1; o += n + 1;
      } else if (n > 128) {
        ziel.fill(quelle[i++], o, o + 257 - n); o += 257 - n;
      }
    }
  }

  function lzw(quelle, ziel) {
    var vor = new Int32Array(4096), letzt = new Uint8Array(4096), erst = new Uint8Array(4096), lang = new Int32Array(4096);
    for (var z = 0; z < 256; z++) { letzt[z] = erst[z] = z; lang[z] = 1; }
    var puffer = 0, bits = 0, breite = 9, frei = 258, alt = -1, o = 0, i = 0;
    while (o < ziel.length) {
      while (bits < breite) {
        if (i >= quelle.length) return;
        puffer = ((puffer << 8) | quelle[i++]) & 0xffffff; bits += 8;
      }
      var code = (puffer >>> (bits - breite)) & ((1 << breite) - 1);
      bits -= breite;
      if (code === 257) return;
      if (code === 256) { breite = 9; frei = 258; alt = -1; continue; }
      if (alt >= 0 && frei < 4096) {
        vor[frei] = alt; erst[frei] = erst[alt]; letzt[frei] = code < frei ? erst[code] : erst[alt];
        lang[frei] = lang[alt] + 1; frei++;
      }
      for (var c = code, p = o + lang[code] - 1; lang[c] > 1; c = vor[c], p--) ziel[p] = letzt[c];
      ziel[o] = erst[code];
      o += lang[code]; alt = code;
      if (frei >= (1 << breite) - 1 && breite < 12) breite++;
    }
  }

  async function entzippe(quelle) {
    var strom = new Blob([quelle]).stream().pipeThrough(new DecompressionStream('deflate'));
    return new Uint8Array(await new Response(strom).arrayBuffer());
  }

  async function liesTiff(b) {
    var d = new DataView(b.buffer), le = b[0] === 0x49;
    var u16 = function (p) { return d.getUint16(p, le); }, u32 = function (p) { return d.getUint32(p, le); };
    if (u16(2) !== 42) throw new Error('Diese Art von TIFF (BigTIFF) wird nicht unterstützt. Bitte als JPG speichern.');

    var ifd = u32(4), tags = {};
    for (var i = 0, n = u16(ifd); i < n; i++) {
      var e = ifd + 2 + i * 12, groesse = { 1: 1, 3: 2, 4: 4 }[u16(e + 2)], anzahl = u32(e + 4);
      if (!groesse) continue;
      var ab = groesse * anzahl <= 4 ? e + 8 : u32(e + 8), werteliste = [];
      for (var k = 0; k < anzahl; k++) {
        werteliste.push(groesse === 1 ? b[ab + k] : groesse === 2 ? u16(ab + k * 2) : u32(ab + k * 4));
      }
      tags[u16(e)] = werteliste;
    }
    var t = function (nr, sonst) { return tags[nr] ? tags[nr][0] : sonst; };

    var w = t(256), h = t(257), spp = t(277, 1), tiefe = t(258, 1), kompr = t(259, 1), farbart = t(262, 1);
    var getrennt = t(284, 1) === 2, kacheln = !!tags[324];
    var grund = { 0: 1, 1: 1, 2: 3, 3: 1, 5: 4 }[farbart];
    pruefeGroesse(w, h);
    if ([1, 5, 8, 32946, 32773].indexOf(kompr) < 0 || !grund || spp < grund ||
        [1, 8, 16].indexOf(tiefe) < 0 || (tiefe === 1 && spp !== 1) || t(266, 1) !== 1) {
      throw new Error('Diese Art von TIFF wird nicht unterstützt. Bitte mit LZW-Kompression oder als JPG speichern.');
    }

    var bb = kacheln ? t(322) : w, bh = kacheln ? t(323) : Math.min(t(278, h), h);
    var orte = tags[kacheln ? 324 : 273], laengen = tags[kacheln ? 325 : 279];
    var quer = Math.ceil(w / bb), hoch = Math.ceil(h / bh);
    var je = getrennt ? 1 : spp, zeile = Math.ceil(bb * je * tiefe / 8);
    var werte = new Uint8Array(w * h * spp);

    for (var ebene = 0; ebene < (getrennt ? spp : 1); ebene++) {
      for (var ky = 0; ky < hoch; ky++) {
        for (var kx = 0; kx < quer; kx++) {
          var nr = ebene * quer * hoch + ky * quer + kx;
          var reihen = kacheln ? bh : Math.min(bh, h - ky * bh);
          var teil = b.subarray(orte[nr], orte[nr] + laengen[nr]);
          var roh = new Uint8Array(zeile * reihen);
          if (kompr === 1) roh.set(teil.subarray(0, roh.length));
          else if (kompr === 5) lzw(teil, roh);
          else if (kompr === 32773) packbits(teil, roh);
          else roh.set((await entzippe(teil)).subarray(0, roh.length));

          var rd = new DataView(roh.buffer);
          for (var y = 0; y < reihen; y++) {
            var r = y * zeile;
            if (t(317, 1) === 2) { // Differenzen zum linken Nachbarn zurückrechnen
              if (tiefe === 8) for (var x = je; x < zeile; x++) roh[r + x] += roh[r + x - je];
              if (tiefe === 16) for (var x2 = je; x2 < bb * je; x2++) {
                rd.setUint16(r + x2 * 2, rd.getUint16(r + x2 * 2, le) + rd.getUint16(r + (x2 - je) * 2, le), le);
              }
            }
            var zy = ky * bh + y;
            if (zy >= h) break;
            for (var sx = 0; sx < bb && kx * bb + sx < w; sx++) {
              var ziel = (zy * w + kx * bb + sx) * spp + (getrennt ? ebene : 0);
              for (var s = 0; s < je; s++) {
                var q = sx * je + s;
                werte[ziel + s] = tiefe === 8 ? roh[r + q]
                  : tiefe === 16 ? roh[r + q * 2 + (le ? 1 : 0)]
                  : ((roh[r + (q >> 3)] >> (7 - (q & 7))) & 1) * 255;
              }
            }
          }
        }
      }
    }

    var bild = new ImageData(w, h), aus = bild.data, karte = tags[320], stufen = 1 << tiefe;
    var alpha = spp > grund ? t(338, 0) : 0; // 1 = vorverrechnet, 2 = normale Transparenz
    for (var p = 0, j = 0; p < w * h; p++, j += spp) {
      var rot, gruen, blau, a = alpha ? werte[j + grund] : 255;
      if (farbart === 2) { rot = werte[j]; gruen = werte[j + 1]; blau = werte[j + 2]; }
      else if (farbart === 5) {
        var k0 = (255 - werte[j + 3]) / 255;
        rot = (255 - werte[j]) * k0; gruen = (255 - werte[j + 1]) * k0; blau = (255 - werte[j + 2]) * k0;
      } else if (farbart === 3) {
        rot = karte[werte[j]] >> 8; gruen = karte[stufen + werte[j]] >> 8; blau = karte[2 * stufen + werte[j]] >> 8;
      } else { rot = gruen = blau = farbart === 0 ? 255 - werte[j] : werte[j]; }
      if (alpha === 1) { rot += 255 - a; gruen += 255 - a; blau += 255 - a; a = 255; }
      aus[p * 4] = rot; aus[p * 4 + 1] = gruen; aus[p * 4 + 2] = blau; aus[p * 4 + 3] = a;
    }
    return { pixel: bild, winkel: { 3: 180, 6: 90, 8: 270 }[t(274, 1)] || 0 };
  }

  // Gelesen wird die Gesamtansicht, die Photoshop mit in die Datei schreibt (nicht die einzelnen Ebenen)
  function liesPsd(b) {
    var d = new DataView(b.buffer);
    var version = d.getUint16(4), kanaele = d.getUint16(12), h = d.getUint32(14), w = d.getUint32(18);
    var tiefe = d.getUint16(22), modus = d.getUint16(24), farben = { 1: 1, 3: 3, 4: 4 }[modus];
    var andere = 'Diese Art von PSD wird nicht unterstützt. Bitte in Photoshop als RGB oder als JPG speichern.';
    if ((version !== 1 && version !== 2) || !farben || (tiefe !== 8 && tiefe !== 16)) throw new Error(andere);
    pruefeGroesse(w, h);

    var pos = 26;
    pos += 4 + d.getUint32(pos);
    var ende = pos + 4 + d.getUint32(pos);
    for (var p = pos + 4; p + 12 <= ende; ) { // Zusatzangaben durchgehen
      var kennung = d.getUint16(p + 4), feld = p + 6 + ((b[p + 6] + 2) & ~1), laenge = d.getUint32(feld);
      if (kennung === 1057 && b[feld + 8] === 0) {
        throw new Error('Diese PSD enthält keine Gesamtansicht. Bitte in Photoshop mit "Kompatibilität maximieren" speichern.');
      }
      p = feld + 4 + laenge + (laenge & 1);
    }
    pos = ende;
    pos += version === 2 ? 8 + d.getUint32(pos) * 4294967296 + d.getUint32(pos + 4) : 4 + d.getUint32(pos);

    var kompr = d.getUint16(pos);
    pos += 2;
    if (kompr > 1) throw new Error(andere);
    var zeile = w * tiefe / 8, roh = new Uint8Array(zeile), werte = new Uint8Array(w * h * farben);
    var tabelle = pos, breit = version === 2 ? 4 : 2;
    if (kompr === 1) pos += kanaele * h * breit;
    for (var k = 0; k < farben; k++) {
      for (var y = 0; y < h; y++) {
        if (kompr === 1) {
          var nr = tabelle + (k * h + y) * breit, n = breit === 4 ? d.getUint32(nr) : d.getUint16(nr);
          packbits(b.subarray(pos, pos + n), roh);
          pos += n;
        } else {
          roh.set(b.subarray(pos, pos + zeile));
          pos += zeile;
        }
        for (var x = 0; x < w; x++) werte[(y * w + x) * farben + k] = roh[x * tiefe / 8];
      }
    }

    var bild = new ImageData(w, h), aus = bild.data;
    for (var i = 0, j = 0; i < w * h; i++, j += farben) {
      var rot = werte[j], gruen = rot, blau = rot;
      if (modus === 3) { gruen = werte[j + 1]; blau = werte[j + 2]; }
      if (modus === 4) { // CMYK steht in PSD umgekehrt: 255 = keine Farbe
        var s = werte[j + 3] / 255;
        rot = werte[j] * s; gruen = werte[j + 1] * s; blau = werte[j + 2] * s;
      }
      aus[i * 4] = rot; aus[i * 4 + 1] = gruen; aus[i * 4 + 2] = blau; aus[i * 4 + 3] = 255;
    }
    return { pixel: bild, winkel: 0 };
  }

  async function liesDatei(datei) {
    var kopf = String.fromCharCode.apply(null, new Uint8Array(await datei.slice(0, 4).arrayBuffer()));
    var tiff = ['II*\0', 'MM\0*', 'II+\0', 'MM\0+'].indexOf(kopf) >= 0;
    if (!tiff && kopf !== '8BPS') {
      try { return { bild: await createImageBitmap(datei, { imageOrientation: 'from-image' }), winkel: 0 }; }
      catch (e) { throw new Error(datei.name + ': Dieses Format kann der Browser nicht lesen. Bitte als JPG speichern.'); }
    }
    try {
      var b = new Uint8Array(await datei.arrayBuffer());
      var gelesen = tiff ? await liesTiff(b) : liesPsd(b);
      return { bild: await createImageBitmap(gelesen.pixel), winkel: gelesen.winkel };
    } catch (e) {
      // eigene Meldungen durchreichen, technische Fehler verständlich machen
      var text = e.name === 'Error' ? e.message : 'Die Datei konnte nicht gelesen werden. Bitte als JPG speichern.';
      throw new Error(datei.name + ': ' + text);
    }
  }

  // ---------- Drehen und Zuschneiden ----------
  // Maße des Bildes nach dem Drehen (umschließendes Rechteck)
  function gedreht(bild, grad) {
    var r = grad * Math.PI / 180, c = Math.abs(Math.cos(r)), s = Math.abs(Math.sin(r));
    return { b: bild.width * c + bild.height * s, h: bild.width * s + bild.height * c };
  }

  // Zeichnet den Ausschnitt (Anteile 0 bis 1) des gedrehten Bildes, längste Seite höchstens "kante"
  function zeichneBild(c, bild, grad, aus, kante) {
    var g0 = gedreht(bild, grad);
    var f = Math.min(1, kante / Math.max(aus.b * g0.b, aus.h * g0.h));
    c.width = Math.max(1, Math.round(aus.b * g0.b * f));
    c.height = Math.max(1, Math.round(aus.h * g0.h * f));
    var g = c.getContext('2d');
    g.fillStyle = '#fff'; g.fillRect(0, 0, c.width, c.height);
    g.imageSmoothingQuality = 'high';
    g.translate((0.5 - aus.x) * g0.b * f, (0.5 - aus.y) * g0.h * f);
    g.rotate(grad * Math.PI / 180);
    g.drawImage(bild, -bild.width * f / 2, -bild.height * f / 2, bild.width * f, bild.height * f);
  }

  // Größter Ausschnitt ohne weiße Ecken nach dem Geraderichten
  function ohneEcken(bild, viertel, fein) {
    var quer = viertel % 180 !== 0, w = quer ? bild.height : bild.width, h = quer ? bild.width : bild.height;
    var r = Math.abs(fein) * Math.PI / 180, c = Math.cos(r), s = Math.sin(r);
    var k = Math.min(w / (w * c + h * s), h / (w * s + h * c));
    var g = gedreht(bild, viertel + fein), b = w * k / g.b, hh = h * k / g.h;
    return { x: (1 - b) / 2, y: (1 - hh) / 2, b: b, h: hh };
  }

  /** Zeigt das Fenster zum Drehen und Zuschneiden. Antwort: was tun, mit welchem Winkel und Ausschnitt. */
  async function bearbeite(q, name, nummer, anzahl) {
    var klein = q.bild, gross = Math.max(q.bild.width, q.bild.height);
    if (gross > 1600) {
      klein = await createImageBitmap(q.bild, { resizeWidth: Math.max(1, Math.round(q.bild.width * 1600 / gross)), resizeHeight: Math.max(1, Math.round(q.bild.height * 1600 / gross)), resizeQuality: 'high' });
    }
    var viertel, fein, aus;
    var voll = function () { return { x: 0, y: 0, b: 1, h: 1 }; };
    function rahmen() {
      var st = $('s-auswahl').style;
      st.left = aus.x * 100 + '%'; st.top = aus.y * 100 + '%'; st.width = aus.b * 100 + '%'; st.height = aus.h * 100 + '%';
    }
    function male() {
      zeichneBild($('s-bild'), klein, viertel + fein, voll(), 1200);
      $('s-fein').value = fein;
      $('s-grad').textContent = fein.toFixed(1).replace('.', ',') + ' Grad';
      rahmen();
    }
    function zurueck() { viertel = q.winkel; fein = 0; aus = voll(); male(); }
    function drehe(um) {
      viertel = (viertel + um + 360) % 360;
      aus = fein ? ohneEcken(q.bild, viertel, fein) : voll();
      male();
    }
    $('s-links').onclick = function () { drehe(-90); };
    $('s-rechts').onclick = function () { drehe(90); };
    $('s-neu').onclick = zurueck;
    $('s-fein').oninput = function () {
      fein = Number(this.value);
      aus = fein ? ohneEcken(q.bild, viertel, fein) : voll();
      male();
    };

    // Rahmen ziehen: an den Ecken ändern, innen verschieben, sonst neu aufziehen
    var zug = null, buehne = $('s-buehne');
    function punkt(e) {
      var r = buehne.getBoundingClientRect();
      var grenze = function (v) { return Math.min(1, Math.max(0, v)); };
      return { x: grenze((e.clientX - r.left) / r.width), y: grenze((e.clientY - r.top) / r.height), b: r.width, h: r.height };
    }
    buehne.onpointerdown = function (e) {
      var p = punkt(e), ecke = null;
      [[0, 0], [1, 0], [0, 1], [1, 1]].forEach(function (k) {
        if (Math.abs(p.x - aus.x - k[0] * aus.b) * p.b < 24 && Math.abs(p.y - aus.y - k[1] * aus.h) * p.h < 24) ecke = k;
      });
      var innen = p.x > aus.x && p.x < aus.x + aus.b && p.y > aus.y && p.y < aus.y + aus.h && (aus.b < 0.999 || aus.h < 0.999);
      if (ecke) zug = { fx: aus.x + (1 - ecke[0]) * aus.b, fy: aus.y + (1 - ecke[1]) * aus.h };
      else if (innen) zug = { dx: p.x - aus.x, dy: p.y - aus.y };
      else zug = { fx: p.x, fy: p.y };
      zug.vorher = aus;
      buehne.setPointerCapture(e.pointerId);
      e.preventDefault();
    };
    buehne.onpointermove = function (e) {
      if (!zug) return;
      var p = punkt(e);
      if (zug.dx !== undefined) {
        aus = { x: Math.min(1 - aus.b, Math.max(0, p.x - zug.dx)), y: Math.min(1 - aus.h, Math.max(0, p.y - zug.dy)), b: aus.b, h: aus.h };
      } else {
        aus = { x: Math.min(p.x, zug.fx), y: Math.min(p.y, zug.fy), b: Math.abs(p.x - zug.fx), h: Math.abs(p.y - zug.fy) };
      }
      rahmen();
    };
    buehne.onpointerup = buehne.onpointercancel = function (e) {
      if (!zug) return;
      var p = punkt(e);
      if (aus.b * p.b < 20 || aus.h * p.h < 20) { aus = zug.vorher; rahmen(); } // versehentlicher Klick
      zug = null;
    };

    $('s-name').textContent = name + (anzahl > 1 ? ' (Bild ' + nummer + ' von ' + anzahl + ')' : '');
    $('s-alle').hidden = $('s-weiter').hidden = nummer === anzahl;
    $('status').hidden = true;
    zurueck();
    var dlg = $('schnitt');
    var was = await new Promise(function (fertig) {
      var wahl = 'abbrechen';
      [['s-hoch', 'hochladen'], ['s-alle', 'alle'], ['s-weiter', 'auslassen'], ['s-ab', 'abbrechen']].forEach(function (k) {
        $(k[0]).onclick = function () { wahl = k[1]; dlg.close(); };
      });
      dlg.onclose = function () { fertig(wahl); }; // auch Esc
      dlg.showModal();
    });
    if (klein !== q.bild) klein.close();
    return { was: was, winkel: viertel + fein, aus: aus };
  }

  // ---------- Hochladen: erst im Browser verkleinern ----------
  function alsJpeg(bild, winkel, aus) {
    var c = el('canvas');
    zeichneBild(c, bild, winkel, aus, <?= MAXKANTE ?>);
    return new Promise(function (ok) { c.toBlob(ok, 'image/jpeg', 0.92); });
  }

  var laeuft = false;
  async function ladeHoch(dateien) {
    var liste = Array.from(dateien), fehler = [], gut = 0, ziel = ordner, fragen = true;
    if (laeuft || !liste.length) return;
    laeuft = true;
    for (var i = 0; i < liste.length; i++) {
      var q = null;
      try {
        zeige('Öffne Bild ' + (i + 1) + ' von ' + liste.length + ' ...', false, true);
        q = await liesDatei(liste[i]);
        var e = { winkel: q.winkel, aus: { x: 0, y: 0, b: 1, h: 1 } };
        if (fragen) e = await bearbeite(q, liste[i].name, i + 1, liste.length);
        if (e.was === 'abbrechen') break;
        if (e.was === 'auslassen') continue;
        if (e.was === 'alle') fragen = false;
        zeige('Lade Bild ' + (i + 1) + ' von ' + liste.length + ' hoch ...', false, true);
        await api('hochladen', { ordner: ziel, name: liste[i].name }, await alsJpeg(q.bild, e.winkel, e.aus));
        gut++;
      } catch (err) { fehler.push(err.message); }
      finally { if (q) q.bild.close(); }
    }
    laeuft = false;
    await lade();
    if (fehler.length) zeige(gut + ' hochgeladen. ' + fehler[0], true);
    else zeige(gut + ' hochgeladen.');
  }

  $('dateien').onchange = function () { ladeHoch(this.files).then(function () { $('dateien').value = ''; }); };
  ['dragover', 'drop'].forEach(function (art) {
    window.addEventListener(art, function (e) { e.preventDefault(); });
  });
  $('ablage').ondragover = function () { this.classList.add('ueber'); };
  $('ablage').ondragleave = function () { this.classList.remove('ueber'); };
  $('ablage').ondrop = function (e) { this.classList.remove('ueber'); ladeHoch(e.dataTransfer.files); };

  // ---------- Ordner ----------
  async function ordnerAktion(aktion, frage, vorgabe) {
    var n = prompt(frage, vorgabe);
    if (!n) return;
    try {
      var j = await api(aktion, { ordner: ordner, neu: n });
      ordner = j.name; await lade();
    } catch (e) { zeige(e.message, true); }
  }
  $('o-neu').onclick = function () { ordnerAktion('ordner_neu', 'Name des neuen Ordners (z. B. "2012 - Titel der Serie"):', ''); };
  $('o-um').onclick = function () { ordnerAktion('ordner_umbenennen', 'Neuer Name:', ordner); };
  $('o-weg').onclick = function () {
    if (confirm('Ordner "' + ordner + '" löschen?')) tue(function () { return api('ordner_loeschen', { ordner: ordner }); });
  };

  // ---------- Texte ----------
  function textGeaendert() {
    var t = $('inhalt');
    return t.dataset.alt !== undefined && t.value !== t.dataset.alt;
  }
  $('t-speichern').onclick = function () {
    tue(async function () {
      await api('text_speichern', { seite: seite, inhalt: $('inhalt').value });
      $('inhalt').dataset.alt = $('inhalt').value;
    }, 'Text gespeichert.');
  };
  $('sbild').onchange = function () {
    var d = this.files[0], feld = this, fuer = seite;
    if (!d) return;
    (async function () {
      var q = null;
      try {
        q = await liesDatei(d);
        var e = await bearbeite(q, d.name, 1, 1);
        if (e.was === 'hochladen') {
          var bild = await alsJpeg(q.bild, e.winkel, e.aus);
          await tue(function () { return api('seitenbild', { seite: fuer }, bild); }, 'Bild gespeichert.');
        }
      } catch (err) { zeige(err.message, true); }
      finally { if (q) q.bild.close(); feld.value = ''; }
    })();
  };
  $('sbild-weg').onclick = function () {
    if (confirm('Das Bild dieser Seite entfernen?')) tue(function () { return api('seitenbild_weg', { seite: seite }); });
  };
  window.addEventListener('beforeunload', function (e) { if (textGeaendert()) e.preventDefault(); });

  // ---------- Backup und Papierkorb ----------
  $('zip').onchange = async function () {
    var d = this.files[0], feld = this;
    if (!d || !confirm('Alle Bilder und Werktexte durch den Inhalt von ' + d.name + ' ersetzen?')) { feld.value = ''; return; }
    var stueck = 1024 * 1024, anzahl = Math.max(1, Math.ceil(d.size / stueck));
    await tue(async function () {
      for (var i = 0; i < anzahl; i++) {
        zeige('Lade Backup hoch: ' + Math.round(100 * i / anzahl) + ' %', false, true);
        await api('teil', { nr: i, letzter: i === anzahl - 1 ? '1' : '0' }, d.slice(i * stueck, (i + 1) * stueck));
      }
    }, 'Backup wiederhergestellt.');
    feld.value = '';
  };
  $('leeren').onclick = function () {
    if (confirm('Alle Bilder im Papierkorb endgültig löschen? Das lässt sich nicht rückgängig machen.')) tue(function () { return api('korb_leeren'); });
  };

  // ---------- Reiter ----------
  document.querySelectorAll('[data-r]').forEach(function (b) {
    b.onclick = function () {
      document.querySelectorAll('[data-r]').forEach(function (x) {
        x.setAttribute('aria-selected', x === b);
        $('r-' + x.dataset.r).hidden = x !== b;
      });
    };
  });

  lade().catch(function (e) { zeige(e.message, true); });
})();
</script>
<?php endif; ?>
</body>
</html>
