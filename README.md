# PDF actions für Nextcloud (powered by PdfCraft)

Nextcloud-App (PHP, Nextcloud **35+**), die im Dateien-Kontextmenü ein Untermenü **„PDF-Werkzeuge“** ergänzt.
Die Arbeit erledigt [`pdfcraft-cli`](https://github.com/storytold/pdfcraft) auf dem Server.

> Status: **Grundgerüst, ungetestet.** Der Code wurde weder gebaut noch gegen eine echte Nextcloud- oder
> PdfCraft-Installation ausgeführt. Siehe „Offene Punkte“ unten.

## Funktionen

| Aktion | Auswahl | Ausführung | CLI |
|---|---|---|---|
| Seiten extrahieren … | 1 PDF | sofort | `extract --pages` |
| Aufteilen … | 1 PDF | sofort, Ergebnis in Unterordner | `split --every / --before` |
| Seiten drehen oder löschen … | 1 PDF | sofort | `edit --rotate --delete` |
| Titel und Autor bearbeiten … | 1 PDF | sofort | `edit --title --author` |
| Zu einer PDF zusammenführen … | ≥ 2 PDFs | sofort, Reihenfolge per Dialog | `combine` |
| Text extrahieren | 1 PDF | sofort, `.txt` daneben | `text` |
| Schwärzungen prüfen | 1 PDF | sofort, Ergebnis als Hinweis | `audit` |
| Durchsuchbar machen (OCR) | 1–50 PDFs | Hintergrundjob + Benachrichtigung | `batch --steps ocr` |
| Dateigröße optimieren | 1–50 PDFs | Hintergrundjob + Benachrichtigung | `batch --steps optimize` |

Originale werden nie überschrieben; Ergebnisse landen als neue Dateien neben der Quelle
(z. B. `Bericht (Seiten 1-3).pdf`, `Bericht (OCR).pdf`).

## Voraussetzungen

- Nextcloud 35, PHP ≥ 8.2, `proc_open` darf nicht in `disable_functions` stehen.
- `pdfcraft-cli` auf dem Nextcloud-Host (glibc ≥ 2.35, also **kein Alpine-Image**). Gesucht wird in
  `/usr/bin`, `/usr/local/bin`, `/opt/pdfcraft` oder unter `binary_path` (siehe unten).
- Der Webserver-Benutzer (z. B. `www-data`) muss das Binary ausführen dürfen.
- Funktionierender Cron (`occ background:cron` / systemd timer) für OCR und Optimierung.

## Bauen und installieren

```bash
npm ci
npm run build                 # erzeugt js/pdfcraft_actions-init.mjs
composer install              # optional, nur für IDE-Autovervollständigung (nextcloud/ocp)

cp -r . /var/www/nextcloud/apps/pdfcraft_actions   # ohne node_modules
sudo -u www-data php occ app:enable pdfcraft_actions
```

## Konfiguration (occ)

| Schlüssel | Standard | Bedeutung |
|---|---|---|
| `binary_path` | leer (Standardpfade) | Absoluter Pfad zu `pdfcraft-cli` |
| `timeout` | `60` | Sekunden für sofortige Aktionen |
| `batch_timeout` | `900` | Sekunden für OCR/Optimierung im Hintergrund |
| `max_file_size_mb` | `200` | Maximale Größe einer Eingabedatei |
| `ocr_language` | `en` | Wird an `batch --language` übergeben |

```bash
sudo -u www-data php occ config:app:set pdfcraft_actions binary_path --value=/usr/local/bin/pdfcraft-cli
sudo -u www-data php occ config:app:set pdfcraft_actions timeout --value=120 --type=integer
```

`timeout` sollte unter `max_execution_time` von PHP und dem Proxy-Timeout liegen.

## Architektur

```
Files-App ──(@nextcloud/files v4: registerFileAction)──► src/init.ts
   │  Dialoge: src/components/*.vue (spawnDialog aus @nextcloud/vue 9)
   ▼  OCS: /ocs/v2.php/apps/pdfcraft_actions/api/v1/{extract,split,edit,text,audit,combine,queue}
lib/Controller/ActionController.php   ← Rechte, Rate-Limits, Fehler → JSON
lib/Service/PdfOperations.php         ← eine Methode pro Aktion
lib/Service/PdfFileService.php        ← Nextcloud-Dateien ⇄ privates Temp-Verzeichnis
lib/Service/PdfCraftCli.php           ← proc_open ohne Shell, Timeout, Output-Limit
lib/BackgroundJob/ProcessPdfJob.php   ← OCR/Optimierung, danach Notification
lib/Notification/Notifier.php
```

Sicherheit:
- Jede Datei wird über den Benutzerordner per `fileId` aufgelöst, PDF-Mimetype, Leserecht, Größe und
  Anlegerecht im Zielordner werden geprüft.
- Kein Shell-Aufruf: `proc_open` mit Argument-Array, eigene Umgebung, Arbeitsverzeichnis in `ITempManager`,
  wird nach jeder Aktion gelöscht.
- Seitenangaben werden per Regex validiert; Titel/Autor dürfen nicht mit `-` beginnen.
- Rate-Limits pro Benutzer (`#[UserRateLimit]`), Timeout und Output-Limit gegen hängende PdfCraft-Prozesse.
- Ergebnisse werden über die Files-API geschrieben (Dateicache, Versionen, Quota bleiben konsistent).

## Offene Punkte (vor dem ersten Einsatz prüfen)

1. **CLI-Details verifizieren** mit `pdfcraft-cli --help` der installierten Version:
   - Akzeptiert `batch` einzelne Dateien als Eingabe? Wie heißen die Ausgabedateien?
   - Welche Werte sind für `--language` gültig (Deutsch)?
   - Ausgabeformat und Exit-Codes von `audit` (Fund vs. Fehler werden derzeit nicht unterschieden).
   - Erlaubt `--rotate`/`--delete` Bereiche? (Derzeit werden Bereiche vorher zu Einzelseiten expandiert.)
2. **Frontend-APIs gegen NC 35 testen:** Untermenü (`parent`) mit `execBatch` bei Mehrfachauswahl,
   `spawnDialog`-Rückgabe, `NcDialog`-Slots, `inlineCSS` der Vite-Config.
3. `info.xml`: Autor, Bug-Tracker, ggf. `max-version` anpassen; Lizenztext (AGPL) als `LICENSE` ergänzen.
   Für das App-Icon kein ArtCraft/PdfCraft-Logo verwenden.
4. Passwortgeschützte PDFs werden noch nicht unterstützt.
5. Tests: PHPUnit für `PageSpec` und `PdfOperations` (mit gemocktem `PdfCraftCli`), Playwright/Cypress
   für das Kontextmenü.
