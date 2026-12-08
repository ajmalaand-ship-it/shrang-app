<?php

return [
    'package_price' => ':credits Credits · :price',
    'topics' => [
        'getting-started' => ['title' => 'Erste Schritte', 'summary' => 'Erstelle dein Konto und deinen ersten Song.'],
        'creating-songs' => ['title' => 'Songs erstellen', 'summary' => 'Songtexte, Musikstile, Stimmen und Songdauer.'],
        'languages-and-pronunciation' => ['title' => 'Sprachen und Aussprache', 'summary' => 'Unterstützte und experimentelle Sprachen, mit Tipps für klareren Gesang.'],
        'credits-and-payments' => ['title' => 'Credits und Zahlungen', 'summary' => 'Preise, Credit-Kauf und Rückerstattungen.'],
        'files-covers-and-reels' => ['title' => 'Dateien, Cover und Reels', 'summary' => 'Downloads, Cover, Reels und Speicherdauer.'],
        'account-and-privacy' => ['title' => 'Konto und Datenschutz', 'summary' => 'Anmelden, private Songs, Teilen und Konto löschen.'],
        'fixing-problems' => ['title' => 'Probleme beheben', 'summary' => 'Was Fehlermeldungen bedeuten und was du tun kannst.'],
    ],
    'articles' => [
        'what-is-shrang' => ['title' => 'Was ist Shrang?', 'body' => <<<'BODY'
Shrang macht aus deinen Worten Songs. Füge ein Gedicht oder einen Songtext ein. Oder beschreibe eine Idee und lass Shrang den Songtext schreiben. Wähle dann eine Sprache, einen Musikstil und eine Stimme. In 1–2 Minuten hast du einen fertigen Song mit Cover. Du kannst auch kurze Reels zum Teilen erstellen.

Shrang funktioniert auf dem Handy und am Computer in vielen Sprachen.
BODY],
        'create-your-first-song' => ['title' => 'Erstelle deinen ersten Song', 'body' => <<<'BODY'
1. Erstelle ein Konto oder melde dich an. Wähle **Song erstellen**.
2. Wähle die Sprache deines Songs.
3. Füge deinen Songtext ein oder wähle **Schreib den Songtext für mich** und beschreibe deine Idee.
4. Wähle einen Musikstil und eine Stimme oder lass Shrang wählen.
5. Wähle eine verfügbare Dauer: 30 Sekunden, 60 Sekunden oder 3 Minuten.
6. Prüfe deine Auswahl und wähle **Song erstellen**.

Du kannst die Seite verlassen, während Shrang arbeitet. Öffne den fertigen Song unter **Meine Clips**.
BODY],
        'free-credits' => ['title' => 'Kostenlose Credits beim Start', 'body' => <<<'BODY'
Neue Konten können {{signup_bonus}} kostenlose Credits bekommen, wenn sie die Voraussetzungen erfüllen. Bestätige zuerst deine E-Mail-Adresse, wenn Shrang dich darum bittet. Kostenlose Credits gibt es einmal pro Person. Wenn dein Postfach sie schon bekommen hat oder dein Netzwerk das Limit erreicht hat, bekommst du möglicherweise keine. Erstelle keine zusätzlichen Konten, um mehr zu bekommen. Kostenlose Credits haben keinen Geldwert.
BODY],
        'writing-lyrics' => ['title' => 'Songtexte schreiben, die gesungen gut klingen', 'body' => <<<'BODY'
- Halte den Text kurz. Kurze Songs klingen klarer. Unter dem Textfeld findest du Hinweise zur Wortanzahl.
- Setze jede Zeile in eine eigene Zeile und lass zwischen Strophen eine Zeile frei. So kann die Stimme an den richtigen Stellen Luft holen.
- Verwende die übliche Schreibweise. Verzierungen und Dehnungszeichen werden automatisch entfernt.
- Verwende eigene Texte oder Texte, für die du eine Erlaubnis hast.
BODY],
        'write-for-me' => ['title' => 'Lass Shrang den Songtext schreiben', 'body' => <<<'BODY'
Wähle beim Songtext **Schreib den Songtext für mich**. Beschreibe deine Idee, etwa „Frühling in Dschalalabad“ oder „ein Hochzeitslied für meinen Bruder“. Wähle die Schaltfläche zum Schreiben des Songtexts in deiner gewählten Sprache. Shrang schreibt den Songtext in dieser Sprache. Vor dem Erstellen kannst du ihn bearbeiten. Das Schreiben ist kostenlos.
BODY],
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
Hintergrundmusik ist Musik ohne Gesang für Erzählungen, Podcasts, Videos und soziale Medien. Wähle im ersten Schritt auf der Seite „Erstellen“ **Stattdessen Hintergrundmusik erstellen**. Beschreibe die Stimmung und erstelle die Musik. Das kostet {{bed_music}} Credits.
BODY],
        'song-languages' => ['title' => 'In welchen Sprachen kann ich Songs erstellen?', 'body' => <<<'BODY'
Shrang kann in vielen Sprachen singen: Paschtu, Dari, Farsi, Urdu, Arabisch, Hindi, Englisch, Spanisch, Französisch, Deutsch, Portugiesisch, Japanisch und Koreanisch. Wähle die Sprache im ersten Schritt beim Erstellen. Einige Sprachen sind als „Experimentell“ markiert. Mehr dazu steht im nächsten Artikel.
BODY],
        'experimental-languages' => ['title' => 'Was bedeutet „Experimentell“?', 'body' => <<<'BODY'
{{experimental_music_ai}} In anderen Sprachen, etwa Paschtu, Dari, Urdu und Arabisch, hilft Shrang mit eigenen Aussprachewerkzeugen nach. Die Ergebnisse sind oft sehr gut, können aber stärker schwanken. Deshalb sind 60-Sekunden- und 3-Minuten-Songs in diesen Sprachen als „Experimentell“ markiert. Für das klarste Ergebnis wähle 30 Sekunden.
BODY],
        'pronunciation-tips' => ['title' => 'Warum werden manche Wörter falsch ausgesprochen?', 'body' => <<<'BODY'
Die Gesangsstimme kommt von einer KI. Sie liest manchmal ein Wort falsch, besonders bei experimentellen Sprachen und langen Songs. Das kann helfen:

- Wähle eine kürzere Dauer.
- Verwende die übliche Schreibweise.
- Halte die Zeilen kurz und lass zwischen Strophen eine Zeile frei.
- Versuche es erneut. Jeder Song klingt anders.

Wir verbessern die Aussprache laufend, Wort für Wort.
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

Stripe verarbeitet die Zahlung sicher. Wir sehen deine Kartendaten nicht. Die Credits werden sofort nach dem Bezahlen gutgeschrieben. Sie verfallen nicht, solange dein Konto aktiv ist. Kein Abo.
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
        'file-retention' => ['title' => 'Wie lange bleiben meine Dateien gespeichert?', 'body' => <<<'BODY'
Shrang dient zum Erstellen von Musik. Deine Songs, Cover und Reels kannst du {{keep_days}} Tage nach der Erstellung herunterladen. Wir schreiben dir {{reminder_days}} Tage vor dem Löschen eine E-Mail. Unter „Meine Clips“ siehst du bei jedem Eintrag, bis wann er verfügbar ist. Danach werden die Dateien gelöscht und lassen sich nicht wiederherstellen. Titel und Songtext bleiben in deinem Konto.
BODY],
        'cover-art' => ['title' => 'Cover', 'body' => <<<'BODY'
Bei jedem Song ist ein Cover dabei. Wenn das enthaltene Cover fehlschlägt, bleibt der Song verfügbar. Öffne ihn im **Studio** und wähle **Neues Cover**, um das enthaltene Cover kostenlos erneut zu erstellen. Wenn du schon ein Cover hast und ein anderes willst, kostet **Neues Cover** {{new_cover}} Credits. Wähle **Neues Cover verwenden** oder **Altes Cover behalten**.
BODY],
        'making-a-reel' => ['title' => 'Ein Reel erstellen', 'body' => ''],
        'signing-in' => ['title' => 'Anmelden und Passwörter', 'body' => <<<'BODY'
Du kannst dich mit deiner E-Mail-Adresse und deinem Passwort oder mit Google anmelden. Wenn du dein Passwort vergessen hast, wähle auf der Anmeldeseite **Passwort vergessen?** und folge den Schritten in der E-Mail. Schau im Spam-Ordner nach, falls du die E-Mail nicht siehst.
BODY],
        'song-privacy' => ['title' => 'Wer kann meine Songs sehen?', 'body' => ''],
        'deleting-your-account' => ['title' => 'Dein Konto löschen', 'body' => <<<'BODY'
Öffne **Konto** und wähle **Mein Konto löschen**. Folge den Schritten zur Bestätigung für dein Konto und bestätige das Löschen. Dein Konto und deine Dateien werden gelöscht. Lade vorher alles herunter, was du behalten willst. Das Löschen lässt sich nicht rückgängig machen.

Wenn das Gesetz es verlangt, behalten wir grundlegende Angaben, etwa zu Zahlungen. Wir behalten auch codierte Angaben, um wiederholte Ansprüche auf kostenlose Credits zu verhindern. Mehr dazu steht in der [Datenschutzerklärung](/privacy).
BODY],
        'your-data-and-privacy' => ['title' => 'Deine Daten und dein Datenschutz', 'body' => <<<'BODY'
Wir verkaufen deine Daten nicht. Für eine Kopie deiner Daten oder um sie zu korrigieren oder zu löschen, schreib an support@shrang.com. Lies für alle Einzelheiten die [Datenschutzerklärung](/privacy).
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
