# Event-O 1.1.4 — Kompatibilität und Sicherheit

Stand 21. Dezember 2026

## Voraussetzungen

Event-O 1.1.4 behält die Mindestanforderungen von 1.1.3 bei. Das Plugin setzt PHP 8.2 und WordPress 6.2 voraus. Für PHP 8.6 wurde WordPress 7.2 getestet. Die [WordPress-Kompatibilitätstabelle](https://make.wordpress.org/core/handbook/references/php-compatibility-and-wordpress-versions/) zeigt, welche PHP-Version zur jeweiligen WordPress-Version passt.

Die Mindestversion beschreibt die Installationsvoraussetzung. Für den laufenden Betrieb empfehlen wir eine [unterstützte PHP-Version](https://www.php.net/supported-versions.php) mit aktuellen Sicherheitsupdates.

## Änderungen gegenüber 1.1.3

- Event-Einzelseiten verwenden bei Block-Themes die Vorlagenteile für Kopf- und Fußbereich. Dadurch entfallen die WordPress-Warnungen zu fehlenden klassischen PHP-Vorlagen. Klassische Themes verwenden weiterhin ihre bisherigen Vorlagen.
- Passwortgeschützte Kalenderdownloads erhalten die Cache-Anweisung `private, no-store`. Ein lokaler Test über PHP-CGI 8.6.1 bestätigte HTTP 404 ohne Passwort sowie den Download mit dieser Anweisung bei gültigem Passwort-Cookie.
- Die Rechteverwaltung, Bildnachweise, Open-Graph-Vorschauen und die Begrenzung öffentlicher Abfragen aus 1.1.3 bleiben erhalten.

## Tests

Der lokale Test aktualisierte eine aktive Installation von Event-O 1.1.3 auf 1.1.4 unter WordPress 7.2 mit SQLite Database Integration 3.2.1. Es kamen ausschließlich Testdaten zum Einsatz. Ausgehende WordPress-HTTP-Anfragen, Testmails und Cron waren deaktiviert.

| PHP | Ipsum 1.0 (Block-Theme) | Twenty Twenty-One 2.9 (klassisch) |
| --- | --- | --- |
| 8.2.37 | 4/4 bestanden | 4/4 bestanden |
| 8.3.38 | 4/4 bestanden | 4/4 bestanden |
| 8.4.29 | 4/4 bestanden | 4/4 bestanden |
| 8.5.14 | 4/4 bestanden | 4/4 bestanden |
| 8.6.1 | 4/4 bestanden | 4/4 bestanden |

Pro Kombination wurden der öffentliche Kalenderfeed und der autorisierte Einzel-Download mit je 86 Prüfungen getestet. Klassische Bearbeitung und Schnellbearbeitung umfassten je acht Prüfungen. Die 40 Durchläufe ergaben 1.880 bestandene Prüfungen einschließlich Wiederholungen. Die abschließenden Läufe erzeugten keine Warnungen in den PHP- oder WordPress-Protokollen. Alle 23 Plugin-PHP-Dateien und das Testskript bestanden die Syntaxprüfung auf allen fünf PHP-Versionen. Alle neun JavaScript-Dateien bestanden `node --check`.

Die [Anleitung für die Integrationstests](tests/README.md) beschreibt die Wiederholung. Die Tests umfassen die sechs Blöcke, Rollen und Metadatenrechte, REST-Zugriffe, Einschränkungen für Kategorien, Orte und Veranstalter, private Titel, Passwortschutz, Bildnachweise, Social-Media-Vorschauen und die Rekursion bei verschachtelten Event-Listen und Programmen.

## Sicherheitsverhalten aus Version 1.1.3

Beitragende mit dem gesonderten Bereichsrecht können passende fremde Entwürfe und zur Prüfung eingereichte Events bearbeiten. Für veröffentlichte, geplante, private und gelöschte Events bleiben die normalen WordPress-Rechte maßgeblich. Die Zuordnung von Event-Begriffen gewährt keine allgemeinen Beitragsrechte.

Passwortgeschützte Events bleiben aus öffentlichen Sammlungen, Kalenderfeeds und Verweiskarten ausgeschlossen. Ein gültiges Passwort erlaubt die Einzelseite und den Einzel-Download. Verschachtelte Listen und Programme werden ausgelassen, unabhängige Blöcke bleiben erhalten.

## Grenzen

Die Tests verwenden den WordPress-REST-Controller mit lokal gesetztem Benutzer. HTTP-Anmeldung, Browserdarstellung, externe Caches und die produktive MySQL- oder MariaDB-Umgebung wurden nicht geprüft. Vor der Umstellung empfiehlt sich ein Test mit dem tatsächlich eingesetzten Theme, der Datenbank und den weiteren Plugins auf einer Staging-Kopie.
