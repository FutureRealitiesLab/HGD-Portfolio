# Portfolio Hans Georg Dornhege

Eine schlichte Website für Bilder, Vita, Ausstellungen und Links. Es gibt keine Datenbank. Besucher brauchen kein Login, nur die Verwaltung zum Pflegen der Inhalte ist mit einem Passwort geschützt. Alles, was sich ändern kann, steht in einfachen Textdateien und in einem Bilderordner. Wer eine Datei ändern und hochladen kann, kann die Seite pflegen.

Die Seite zeigt alle Bilder als Vorschau. Ein Klick vergrößert ein Bild, mit den Pfeiltasten (am Handy durch Wischen oder Antippen der linken oder rechten Bildhälfte) geht es zum vorherigen oder nächsten Bild.

## Was liegt wo

```
index.php              die Seite selbst, oben stehen ein paar Einstellungen
verwalten.php          Verwaltung im Browser (siehe unten)
verwaltung-daten/      Passwort, Papierkorb und Sicherungen (geschützt)
werke/                 Bilder und je eine Textdatei dazu
  01_Mama/             optional: Unterordner werden zu Abschnitten mit Überschrift
    01_Abendlicht.jpg
    01_Abendlicht.txt
  werke-editor.html    Hilfsprogramm zum Beschriften der Bilder (siehe unten)
texte/
  vita.txt             Vita
  ausstellungen.txt    Ausstellungen
  links.txt            Links, Artikel, Literatur
fonts/                 die Schrift Noto Sans (liegt auf dem eigenen Server)
impressum.html         optional, wird in der Fußzeile verlinkt
cache/                 entsteht von selbst, nicht anfassen
```

Gibt es eine Datei in `texte` nicht oder ist sie leer, verschwindet der Menüpunkt dazu. Eine ganze Seite blendet man also aus, indem man die Datei leert oder löscht.

## Ein neues Werk hinzufügen

1. Das Bild in den Ordner `werke` legen (oder in einen Unterordner davon). Erlaubt sind JPG, PNG, WebP und GIF. Große Fotos direkt vom Handy oder aus der Kamera sind in Ordnung, die Seite verkleinert sie selbst.
2. Daneben eine Textdatei mit **genau demselben Namen** anlegen, nur mit der Endung `.txt`. Zu `abendlicht.jpg` gehört `abendlicht.txt`.
3. In die Textdatei schreiben:

```
Abendlicht
Öl auf Leinwand, 80 x 100 cm, 2019
Ein optionaler Text zum Werk, auch über mehrere Zeilen.
Hier geht der Text in der nächsten Zeile weiter.
```

Die **erste Zeile** ist der Titel, die **zweite Zeile** die Unterzeile (zum Beispiel Technik, Maße, Ort und Jahr, so wie du sie dort lesen möchtest). Beide schreibt man einfach hin, ohne "Titel:" davor. Endet die Unterzeile mit einem Jahr (`2019`, `1982/83` oder `2018 bis 2020`), steht dieses Jahr in der Bildübersicht neben dem Titel. Alles danach ist ein optionaler Text. Fehlt die Textdatei ganz, steht der Dateiname als Titel unter dem Bild. Eine Zeile wie `Serie: Licht` weiter unten erscheint unverändert unter dem Text.

Ältere Textdateien im Format `Titel: ...`, `Jahr: ...`, `Maße: ...`, `Technik: ...` funktionieren weiterhin. Das gilt, solange die erste Zeile mit einem solchen Namen beginnt.

**Einfacher mit dem Hilfsprogramm:** Die Datei `werke/werke-editor.html` per Doppelklick in Chrome oder Edge öffnen und auf "Ordner wählen" klicken (den Ordner `werke` auswählen, die Frage nach dem Schreibzugriff bestätigen). Das Programm zeigt jedes Bild groß an, darunter gibt es Felder für Titel, Unterzeile und optional eine Beschreibung. "Speichern und weiter" (oder Strg+Enter) legt die passende Textdatei neben das Bild und springt zum nächsten Bild. Bilder ohne Text sind mit einem Kreis markiert, bereits beschriebene Bilder lassen sich dort ebenfalls ändern. Neue Bilder kann man in das Fenster ziehen, sie werden in den Ordner kopiert. Das Programm läuft nur auf dem eigenen Computer und stellt keine Verbindung zum Internet her. Auf dem Webspace ist es durch die `.htaccess` in `werke` nicht abrufbar, es schadet aber auch nicht, wenn es mit hochgeladen wird. In anderen Browsern als Chrome und Edge werden die Textdateien stattdessen heruntergeladen und müssen von Hand in den Ordner gelegt werden.

**Reihenfolge:** Die Bilder erscheinen in der Reihenfolge der Dateinamen. Wer sie selbst ordnen möchte, setzt Zahlen davor (`01_`, `02_`, ...). Die Zahlen werden nicht angezeigt.

**Abschnitte:** Jeder Unterordner in `werke` wird auf der Seite zu einem eigenen Abschnitt mit dem Ordnernamen als Überschrift, zum Beispiel ein Ordner pro Künstlerin oder Künstler, oder pro Werkgruppe. Die Abschnitte stehen in umgekehrter Reihenfolge der Ordnernamen, Ordner mit der höchsten Zahl oder dem höchsten Jahr zuerst (`2019_Mama` steht vor `2005_Landschaft`). Vorangestellte Zahlen und Unterstriche werden nicht angezeigt (`02_Mama` wird zu "Mama"). Bilder direkt in `werke` stehen oben ohne Überschrift. Gibt es mindestens einen Unterordner, steht eine Sprungleiste mit den Ordnernamen über den Bildern (mit Startbild direkt darunter), ein Klick springt zum jeweiligen Abschnitt. Ohne Unterordner steht dort stattdessen die Überschrift aus `$werkeTitel` in `index.php`. Es wird nur eine Ebene Unterordner gelesen.

**Großes Startbild:** Ein Bild direkt aus `werke` kann groß als erstes erscheinen. In der Verwaltung das Bild anklicken, "Als großes Startbild zeigen" ankreuzen und speichern. Von Hand: eine Datei `werke/_startbild.txt` anlegen, die nur den Dateinamen enthält, zum Beispiel `kohle.jpg`. Es wird linksbündig so groß gezeigt, dass es ganz ins Fenster passt.

**Ein Werk entfernen:** Bild und Textdatei löschen. **Vorübergehend ausblenden:** einen Punkt an den Anfang des Dateinamens setzen (`.abendlicht.jpg`). Dateien und Ordner, die mit einem Punkt beginnen, ignoriert die Seite.

## Verwaltung im Browser

Unter `https://deine-adresse/verwalten.php` lassen sich die Inhalte direkt im Browser pflegen, auch vom Tablet oder Handy:

- **Bilder:** in das Fenster ziehen oder auswählen. Es gehen JPG, PNG, WebP, GIF, TIFF und PSD. Vor dem Hochladen öffnet sich ein Fenster: dort kann man das Bild drehen, gerade richten und zuschneiden (Rahmen ziehen), bei mehreren Bildern auch alle übrigen ohne Nachfrage hochladen. Sie werden vor dem Hochladen auf höchstens 2200 Pixel verkleinert und als JPG gespeichert. PSD-Dateien in Photoshop mit "Kompatibilität maximieren" speichern. Ein Klick auf ein Bild öffnet Titel, Unterzeile, Beschreibung und Ordner, außerdem kann man es löschen.
- **Ordner:** neu anlegen, umbenennen, leere Ordner löschen.
- **Texte:** Vita, Ausstellungen und Links samt dem Bild unter dem Text.
- **Backup:** alle Bilder und Texte als ZIP herunterladen und eine solche ZIP wiederherstellen. Vor jedem Wiederherstellen sichert der Server den bisherigen Stand selbst (die letzten drei bleiben).
- **Papierkorb:** gelöschte Bilder zurückholen.

**Wichtig:** Wird so gepflegt, ist der Stand auf dem Server das Original. Dann nur noch die Programmdateien hochladen, nicht mehr `werke` und `texte`, sonst gehen Änderungen verloren. Die großen Originalfotos extra aufbewahren.

### Einmal einrichten (IONOS oder anderer Hoster)

1. In der Verwaltung des Hosters prüfen: PHP 8.0 oder neuer und ein SSL-Zertifikat für die Adresse (`https://`).
2. `index.php`, `verwalten.php` und den Ordner `verwaltung-daten` (mit der versteckten Datei `.htaccess`) per SFTP hochladen.
3. Auf dem eigenen Rechner eine Textdatei `einrichten.txt` anlegen, ein selbst gewähltes Wort hineinschreiben und sie in den Ordner `verwaltung-daten` auf dem Server legen.
4. `https://deine-adresse/verwalten.php` öffnen, das Wort eingeben und ein Passwort (mindestens 10 Zeichen) festlegen. Die Datei `einrichten.txt` wird danach automatisch gelöscht.

**Passwort vergessen:** `verwaltung-daten/zugang.php` per SFTP löschen und ab Schritt 3 wiederholen.

## Vita, Ausstellungen und Links ändern

Diese Texte stehen in den drei Dateien im Ordner `texte`. Oben in jeder Datei erklären Kommentarzeilen noch einmal die Schreibweise. Es genügt ein normaler Texteditor (Editor unter Windows, TextEdit im Textmodus am Mac). Bitte als UTF-8 speichern, damit Umlaute richtig ankommen.

### Bild unter dem Text

Legt man in `texte` ein Bild mit dem Namen der Seite ab, erscheint es unter dem Text: `vita.jpg` auf der Vita-Seite, ebenso `ausstellungen.jpg` und `links.jpg`. Erlaubt sind JPG, PNG und WebP. Ohne Datei erscheint kein Bild. Die Seite verkleinert das Bild selbst.

### Vita und Ausstellungen

Eine Zeile pro Eintrag, links das Jahr, dann ein Doppelpunkt und ein Leerzeichen:

```
# Einzelausstellungen (Auswahl)
1999: „Kardinal am Meer“, Kunstverein Kaponier, Vechta
2008: „Buen Camino“, Galerie Michael Nolte, Münster

# Gruppenausstellungen (Auswahl)
1980 bis 2009: Große Düsseldorfer Kunstausstellung, Düsseldorf
```

- Eine Zeile mit `#` am Anfang ist eine Zwischenüberschrift.
- Eine Zeile ohne Jahr ist ein normaler Absatz, zum Beispiel ein einleitender Satz.
- Als "Jahr" gilt alles vor dem ersten Doppelpunkt, wenn es eine Ziffer enthält und nicht länger als etwa 25 Zeichen ist. Es kann also auch `1981/82` oder `seit 2008` dort stehen.
- Die Reihenfolge der Zeilen bleibt, wie sie in der Datei steht. Wer die neueste Ausstellung oben haben möchte, schreibt sie an den Anfang.
- Steht dasselbe Jahr in mehreren Zeilen direkt untereinander, wird es nur einmal angezeigt.
- Links im Text schreibt man so: `[Bericht in der Zeitung](https://adresse.de)`.
- Zeilen, die mit `//` beginnen, sind Notizen und werden nicht angezeigt.

### Links

Eine Zeile pro Link, die drei Teile mit einem senkrechten Strich getrennt:

```
# Artikel
Porträt in der Zeitung | https://www.beispiel.de/artikel | Tagesspiegel, 12.3.2024

# Literatur
Eckhart J. Gillen (Hrsg.): Großgörschen 35, Berlin 2014.
```

Der dritte Teil (Zusatz) ist optional. Ohne Zusatz erscheint die Webadresse. Eine Zeile ohne Adresse wird als normaler Text angezeigt, so lassen sich auch Bücher und Kataloge aufführen. Mit `//` am Zeilenanfang blendet man einen Link vorübergehend aus.

## Einstellungen

Ganz oben in `index.php` stehen die Einstellungen, jeweils mit einer Erklärung dahinter:

```php
$titel           = 'Hans Georg Dornhege';
$untertitel      = 'Malerei · Zeichnung · Skulptur';
$zeigeUntertitel = true;               // false = Untertitel ausblenden
$werkeTitel      = 'Werke (Auswahl)';  // Überschrift über den Bildern, leer = keine
$copyright       = 'Pablo Dornhege';   // Name in der Fußzeile
$email           = '';                 // z. B. 'pablo@dornhege.com', leer = kein Kontaktlink
```

Beim Bearbeiten darauf achten, dass die Anführungszeichen und das Semikolon am Zeilenende stehen bleiben.

## Auf den Webspace bringen

Der Webspace braucht PHP 8.0 oder neuer mit der GD-Erweiterung. Das bieten fast alle Hoster an, im Zweifel beim Hoster nachsehen.

1. Den ganzen Ordner (ohne `cache`, falls vorhanden) auf den Webspace hochladen, per FTP-Programm (zum Beispiel FileZilla) oder über den Dateimanager des Hosters. Wenn möglich SFTP oder FTPS verwenden, weil klassisches FTP das Passwort unverschlüsselt überträgt.
2. Danach die Adresse im Browser öffnen. Die Seite sollte sofort da sein.
3. Später genügt es, nur die geänderten Dateien hochzuladen: neue Bilder samt Textdatei in `werke`, geänderte Texte in `texte`.

Beim ersten Aufruf legt die Seite den Ordner `cache` an und erzeugt darin verkleinerte Bilder. Dafür braucht sie Schreibrechte im Hauptordner. Der erste Aufruf mit vielen neuen Bildern dauert deshalb etwas länger, danach geht es schnell. Man kann `cache` jederzeit löschen, er baut sich neu auf.

**Die Originale sind geschützt:** Die Seite liefert nur verkleinerte Fassungen aus. Auf Apache-Servern sorgt die Datei `werke/.htaccess` zusätzlich dafür, dass die Originalbilder nicht direkt über ihre Adresse abrufbar sind.

**Impressum:** Wird die Seite öffentlich betrieben und werden Werke verkauft, ist in Deutschland in der Regel ein Impressum nötig. Eine Datei `impressum.html` neben `index.php` wird automatisch in der Fußzeile verlinkt. Eine rechtliche Beratung ersetzt das nicht.

## Wenn etwas nicht klappt

| Problem | Meist hilft das |
|---|---|
| Ein Bild erscheint nicht | Endung prüfen (JPG, PNG, WebP, GIF), Dateiname darf nicht mit einem Punkt beginnen, Datei muss im Ordner `werke` oder einem direkten Unterordner liegen (tiefer verschachtelte Ordner werden nicht gelesen). |
| Titel oder Unterzeile fehlen unter dem Bild | Die Textdatei muss genau so heißen wie das Bild, nur mit `.txt`. Erste Zeile Titel, zweite Zeile Unterzeile. |
| Umlaute sind kaputt | Die Textdatei als UTF-8 speichern. Dateien aus dem Windows-Editor (ANSI) werden ebenfalls erkannt. |
| Eine Zeile in Vita oder Ausstellungen steht nicht in der Jahresspalte | Nach dem Doppelpunkt muss ein Leerzeichen folgen, und vor dem Doppelpunkt muss eine Ziffer stehen. |
| Ein Menüpunkt fehlt | Die Datei in `texte` fehlt, ist leer oder enthält nur Notizzeilen mit `//`. |
| Neues Bild ist nach dem Hochladen noch nicht zu sehen | Die Seite im Browser neu laden (Strg+F5 oder Cmd+Shift+R). |
| Die Vorschaubilder laden sehr langsam | Vermutlich fehlen Schreibrechte für den Ordner `cache`, oder GD ist nicht aktiviert. Dann liefert die Seite die großen Originale aus. Beim Hoster nachfragen. |
| Ein Bild bleibt grau | Die Datei ist beschädigt oder für den Arbeitsspeicher des Servers zu groß. Das Bild verkleinern (zum Beispiel auf 6000 Pixel Kantenlänge) und neu hochladen. |
| Die ganze Seite ist weiß oder zeigt eine Fehlermeldung | Fast immer eine zu alte PHP-Version. PHP 8.0 oder neuer einstellen, das geht meist im Kundenbereich des Hosters. |

## Lokal ausprobieren

Auf einem Computer mit installiertem PHP: im Ordner `php -S localhost:8000` eingeben und `http://localhost:8000` im Browser öffnen.

## Schrift und Datenschutz

Die Schrift Noto Sans (Lizenz: SIL Open Font License, Text im Ordner `fonts`) liegt auf dem eigenen Server. Die Seite lädt nichts von Google oder anderen Diensten nach, setzt keine Cookies und benutzt keine Statistik.

## Weiterentwicklung

Eine ausführliche technische Beschreibung für Entwicklerinnen, Entwickler und KI-Assistenten steht in `CLAUDE.md`.
