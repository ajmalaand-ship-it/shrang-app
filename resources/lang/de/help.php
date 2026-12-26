<?php

return [
    'package_price' => ':credits Credits · :price',
    'topics' => [
        'getting-started' => ['title' => 'Erste Schritte', 'summary' => 'Erstelle dein Konto und deinen ersten Song.'],
        'creating-songs' => ['title' => 'Songs erstellen', 'summary' => 'Songtexte, Musikstile, Stimmen und Songdauer.'],
        'languages-and-pronunciation' => ['title' => 'Sprachen und Aussprache', 'summary' => 'Unterstützte Sprachen mit Tipps für klareren Gesang.'],
        'credits-and-payments' => ['title' => 'Credits und Zahlungen', 'summary' => 'Preise, Credit-Kauf und Rückerstattungen.'],
        'files-covers-and-reels' => ['title' => 'Dateien, Cover und Reels', 'summary' => 'Downloads, Cover, Reels und Speicherdauer.'],
        'account-and-privacy' => ['title' => 'Konto und Datenschutz', 'summary' => 'Anmelden, private Songs, Teilen und Konto löschen.'],
        'fixing-problems' => ['title' => 'Probleme beheben', 'summary' => 'Was Fehlermeldungen bedeuten und was du tun kannst.'],
    ],
    'articles' => [
        'what-is-shrang' => ['title' => 'Was ist Shrang?', 'body' => <<<'BODY'
Shrang macht aus deinen Worten Songs. Wähle zuerst die Sprache. Nutze dein Gedicht oder lass Shrang aus deiner Idee einen Text schreiben. Auch Musik ohne Gesang ist möglich.
BODY],
        'create-your-first-song' => ['title' => 'Erstelle deinen ersten Song', 'body' => <<<'BODY'
1. Öffne **Song erstellen**. Wähle die Sprache, in der dein Gedicht geschrieben ist.
2. Wähle **Schreib mir einen Songtext**, **Ich habe einen Songtext** oder **Hintergrundmusik**. Hintergrundmusik hat keinen Gesang.
3. Beschreibe kurz deine Idee oder füge dein Gedicht ein. Erscheint nach **Weiter** ein Hinweis, kannst du die Option wechseln und deinen Text behalten oder **Nein, so weiter** wählen.
4. Wähle Stil und Stimme, dann die Länge.
5. Wähle **Öffentlich** oder **Privat**. Öffentliche Songs können in Suchergebnissen erscheinen. Private Songs hörst nur du.
6. Prüfe deine Auswahl und wähle **Song erstellen**.
BODY],
        'free-credits' => ['title' => 'Kostenlose Credits beim Start', 'body' => <<<'BODY'
Dein erster kompletter Song ist kostenlos. Neue Konten können {{signup_bonus}} kostenlose Credits bekommen, wenn sie die Voraussetzungen erfüllen. Bestätige zuerst deine E-Mail-Adresse, wenn Shrang dich darum bittet. Kostenlose Credits gibt es einmal pro Person. Wenn dein Postfach sie schon bekommen hat oder dein Netzwerk das Limit erreicht hat, bekommst du möglicherweise keine. Erstelle keine zusätzlichen Konten, um mehr zu bekommen. Kostenlose Credits haben keinen Geldwert.
BODY],
        'writing-lyrics' => ['title' => 'Songtexte schreiben, die gesungen gut klingen', 'body' => <<<'BODY'
- Halte den Text kurz. Kurze Songs klingen klarer. Unter dem Textfeld findest du Hinweise zur Wortanzahl.
- Setze jede Zeile in eine eigene Zeile und lass zwischen Strophen eine Zeile frei. So kann die Stimme an den richtigen Stellen Luft holen.
- Verwende die übliche Schreibweise. Verzierungen und Dehnungszeichen werden automatisch entfernt.
- Verwende eigene Texte oder Texte, für die du eine Erlaubnis hast.
BODY],
        'write-for-me' => ['title' => 'Lass Shrang den Songtext schreiben', 'body' => <<<'BODY'
Wähle die Sprache und dann **Schreib mir einen Songtext**. Schreibe, für wen der Song ist und was du sagen möchtest. Wähle **Weiter**. Du kannst den Text vor dem Erstellen bearbeiten.
BODY],
        'paste-your-poem' => ['title' => 'Gedicht oder Songtext eintippen oder einfügen', 'body' => 'Wähle **Ich habe einen Songtext**. Gedicht oder Songtext eintippen oder einfügen. Schreib jede Zeile in eine eigene Zeile. Nutze die Schrift der Sprache, zum Beispiel für Paschtu die paschtunischen statt der lateinischen Buchstaben. Prüfe die Rechtschreibung und entferne Hinweise und Anweisungen.'],
        'birthday-song' => ['title' => 'Einen Geburtstagssong erstellen', 'body' => 'Wähle **Schreib mir einen Songtext**. Nenne den Anlass, den Namen und eure Beziehung, etwa „ein Geburtstagssong für meine Schwester Sara“. Ändere den Anlass für eine Hochzeit oder ein anderes Fest. Übernimm den Vorschlag, wenn er passt. Prüfe Text und Namen.'],
        'style-and-voice' => ['title' => 'Musikstil und Stimme wählen', 'body' => <<<'BODY'
Jede Sprache hat eigene Musikstile, etwa Ghasel oder Attan für Paschtu und Pop oder Ballade für Englisch. Mit „Shrang wählen lassen“ sucht Shrang den passenden Stil für deine Worte. Du kannst den Klang auch beschreiben, etwa „sanfter Rubab, langsam und gefühlvoll“.

Bei der Stimme kannst du Shrang wählen lassen oder eine Männerstimme, eine Frauenstimme, ein Duett oder einen Chor wählen.
BODY],
        'song-lengths' => ['title' => 'Songdauer: 30 Sekunden, 60 Sekunden oder 3 Minuten', 'body' => <<<'BODY'
- 30 Sekunden: kurz und klar, gut für soziale Medien. Etwa {{words_30}} Wörter passen hinein.
- 60 Sekunden: ein kompletter kurzer Song. Etwa {{words_60}} Wörter passen hinein.
- 3 Minuten: ein ganzer Song mit Strophen und Refrain. Etwa {{words_180}} Wörter passen hinein.

Wenn dein Songtext für die Dauer lang ist, zeigt Shrang einen Hinweis. Du kannst den Song trotzdem erstellen. Dabei könnten manche Wörter zu schnell kommen oder fehlen.
BODY],
        'background-music' => ['title' => 'Hintergrundmusik', 'body' => <<<'BODY'
Wähle **Hintergrundmusik** im Menü oder beim Erstellen eines Songs. Wähle Zweck und Stimmung, beschreibe den Klang und erstelle das Stück. Es ist ohne Gesang und kostet {{bed_music}} Credits.
BODY],
        'song-languages' => ['title' => 'In welchen Sprachen kann ich Songs erstellen?', 'body' => <<<'BODY'
Wähle die Sprache deines Gedichts. Bei einer Idee wählst du die Sprache, in der Shrang schreiben und singen soll. Über dem Textfeld kannst du sie ändern. Dein Text bleibt erhalten.
BODY],
        'pronunciation-tips' => ['title' => 'Warum werden manche Wörter falsch ausgesprochen?', 'body' => <<<'BODY'
Wir arbeiten intensiv daran, die Aussprache zu verbessern. Trotzdem kann die KI beim Singen oder Vorlesen einzelne Wörter falsch aussprechen.

- Prüfe die Rechtschreibung.
- Schreibe jeden Vers in eine eigene Zeile.
- Achte darauf, dass zwischen den Wörtern keine Leerzeichen fehlen.
- Wähle im Studio „Weiteren Song erstellen“, um es erneut zu versuchen.
BODY],
        'credit-costs' => ['title' => 'Was kostet wie viele Credits?', 'body' => <<<'BODY'
- Song, 30 Sekunden: {{song_30}} Credits
- Song, 60 Sekunden: {{song_60}} Credits
- Song, 3 Minuten: {{song_180}} Credits
- Jeder Song enthält ein Cover.
- Hintergrundmusik: {{bed_music}} Credits
- Neues Cover für einen Song: {{new_cover}} Credits
- Reel: {{reel_price}}, bis zu {{reels_per_day}} pro Tag
- **Schreib den Songtext für mich**: kostenlos

Shrang zeigt dir den Preis vor dem Bestätigen.
BODY],
        'buying-credits' => ['title' => 'Credits kaufen', 'body' => <<<'BODY'
Öffne im Menü **Credits** und wähle ein Paket:

{{packages}}

Stripe verarbeitet die Zahlung sicher. Wir sehen deine Kartendaten nicht. Die Credits werden sofort nach dem Bezahlen gutgeschrieben. Sie verfallen nicht, solange dein Konto aktiv ist. Kein Abo. Wenn du Credits gekauft hast, speichern wir deine Songs, bis du sie löschst.
BODY],
        'song-failed-credits' => ['title' => 'Mein Song ist fehlgeschlagen. Sind meine Credits weg?', 'body' => <<<'BODY'
Nein. Wenn ein Song, Cover oder Reel fehlschlägt, bekommst du deine Credits automatisch zurück. Du brauchst uns dafür nicht zu kontaktieren.

1. Öffne den Song und lies die Nachricht darunter.
2. Wähle **Erneut versuchen**. Die meisten Probleme sind vorübergehend.
3. Falls es erneut fehlschlägt, öffne den Link **So behebst du das Problem** in der Nachricht.
BODY],
        'finished-song-refunds' => ['title' => 'Warum Credits für fertige Songs nicht erstattet werden', 'body' => <<<'BODY'
Jeder Song wird mit KI erstellt und klingt anders. Wenn ein Song fertig ist, sind die Credits verbraucht. Das gilt auch, wenn dir Aussprache, Musik oder Stimme nicht gefallen. Probiere eine kürzere Dauer, einen anderen Stil oder eine andere Stimme aus oder erstelle den Song erneut.

Wenn dir versehentlich etwas berechnet wurde, schreib innerhalb von 14 Tagen an support@shrang.com.
BODY],
        'downloading-your-song' => ['title' => 'Deinen Song herunterladen', 'body' => ''],
        'file-retention' => ['title' => 'Wie lange bleiben meine Dateien gespeichert?', 'body' => 'Öffentliche Songs bleiben auf Shrang, bis du sie löschst oder auf privat stellst. Private Songs — Wenn du Credits gekauft hast, speichern wir deine Songs, bis du sie löschst. Bei kostenlosen Konten löschen wir die Songdateien, das Cover und das Reel 90 Tage nach der Erstellung oder der Umstellung auf privat. Es gilt das spätere Datum. Titel und Liedtext bleiben in deinem Konto.'],
        'cover-art' => ['title' => 'Cover', 'body' => <<<'BODY'
Bei jedem Song ist ein Cover dabei. Wenn das enthaltene Cover fehlschlägt, bleibt der Song verfügbar. Öffne ihn im **Studio** und wähle **Neues Cover**, um das enthaltene Cover kostenlos erneut zu erstellen. Wenn du schon ein Cover hast und ein anderes willst, kostet **Neues Cover** {{new_cover}} Credits. Wähle **Neues Cover verwenden** oder **Altes Cover behalten**.
BODY],
        'making-a-reel' => ['title' => 'Ein Reel erstellen', 'body' => ''],
        'signing-in' => ['title' => 'Anmelden und Passwörter', 'body' => <<<'BODY'
Du kannst dich mit deiner E-Mail-Adresse und deinem Passwort oder mit Google anmelden. Wenn du dein Passwort vergessen hast, wähle auf der Anmeldeseite **Passwort vergessen?** und folge den Schritten in der E-Mail. Schau im Spam-Ordner nach, falls du die E-Mail nicht siehst.
BODY],
        'song-privacy' => ['title' => 'Wer kann meine Songs sehen?', 'body' => ''],
        'deleting-your-account' => ['title' => 'Dein Konto löschen', 'body' => <<<'BODY'
Wenn du Credits gekauft hast, speichern wir deine Songs, bis du sie löschst. Wenn du dein Konto löschst, werden die Dateien auch vor Ablauf der 90 Tage gelöscht.

Öffne **Konto** und wähle **Mein Konto löschen**. Folge den Schritten zur Bestätigung für dein Konto und bestätige das Löschen. Dein Konto und deine Dateien werden gelöscht. Lade vorher alles herunter, was du behalten willst. Das Löschen lässt sich nicht rückgängig machen.

Wenn das Gesetz es verlangt, behalten wir grundlegende Angaben, etwa zu Zahlungen. Wir behalten auch codierte Angaben, um wiederholte Ansprüche auf kostenlose Credits zu verhindern. Mehr dazu steht in der [Datenschutzerklärung](/privacy).
BODY],
        'your-data-and-privacy' => ['title' => 'Deine Daten und dein Datenschutz', 'body' => <<<'BODY'
Wir verkaufen deine Daten nicht. Für eine Kopie deiner Daten oder um sie zu korrigieren oder zu löschen, schreib an support@shrang.com. Lies für alle Einzelheiten die [Datenschutzerklärung](/privacy). Du bestimmst, wer zuhören darf.
BODY],
        'song-taking-a-long-time' => ['title' => 'Der Song dauert lange', 'body' => <<<'BODY'
Songs dauern meist 1–2 Minuten, Cover 20–40 Sekunden und Reels 30–60 Sekunden. Wenn der Musikdienst ausgelastet ist, kann es länger dauern. Du kannst die Seite verlassen. Shrang arbeitet weiter und der Song erscheint unter „Meine Clips“. Credits werden erst verbraucht, wenn der Song fertig ist.
BODY],
        'lyrics-not-accepted' => ['title' => 'Dein Songtext wurde nicht angenommen', 'body' => <<<'BODY'
Die Musik-KI lehnt manchmal Songtexte ab, die einem bestehenden Song ähneln oder nicht erlaubte Wörter enthalten. Du bekommst deine Credits zurück. Ändere ein paar Zeilen, entferne Namen echter Personen oder Songs und versuche es erneut.

Für Songs mit 30 Sekunden eignen sich kurze Texte. Für längere Texte wähle 60 Sekunden.
BODY],
        'error-message' => ['title' => 'Ich sehe eine Fehlermeldung', 'body' => ''],
    ],
];
