# Versions-Historie

- 2.0.1 @ 26.12.2026 16:28
  - Änderung: Schaltflächen _Modul-Informationen_ und _Ressourcenverbrauch_ im Panel „Protokollierung und Debug“ statt im Experten-Bereich
  - Fix: Übersetzungen: Meldungen „Batterie schwach“, „Stromausfall“, „Störung Druck-/Temperatursensor“ einheitlich (vorher doppelt mit verschiedenen Werten), „Unbekanntes Modell“, „Unbekannter Status des Mikroleckagetests“
  - interne Änderungen
    - `curl_close()` entfernt (ohne Wirkung seit PHP 8.0)
    - Übersetzungsdateien: eindeutige Gliederungs-Marker (gültiges JSON)
  - update submodule CommonStubs
    - Panel „Protokollierung und Debug“ mit Modul-Informationen/Ressourcenverbrauch, verdeckte Felder mit _einblenden_, Zuordnung des WebHooks prüfbar, Datenfluss-Helfer, Listen im Formular (Referenzen, Ressourcenverbrauch) 5 bis 20 Zeilen hoch

- 2.0 @ 20.12.2026 09:30
  - Änderung: Umstellung auf die Basisklasse `IPSModuleStrict`
    - die Statusvariablen sind schreibgeschützt, `SetValue()` aus eigenen Skripten ist nicht mehr möglich
  - Änderung: Mindestversion Symcon 8.2
  - interne Änderungen
  - update submodule CommonStubs
    - Unterstützung von `IPSModuleStrict`

- 1.5 @ 18.12.2026 11:16
  - Änderung: Konfigurationsformular: Panel „Protokollierung und Debug“ (Geheimnisse im Debug anzeigen), Modul-Informationen und Ressourcenverbrauch im Experten-Bereich, Version in der Kopfzeile
  - Änderung: Mindestversion Symcon 8.0
  - update submodule CommonStubs
    - Formular: Panel „Protokollierung und Debug“, Modul-Informationen als Dialog und auch im Debug
    - Darstellungen: negative Werte in roter Schrift, Wertanzeige mit Abstufung der Einheit, Dauer, Datenrate
    - AdjustAction() stellt die Darstellung passend zur Aktion um
    - CheckVarProfile4Value(): Texte auch ohne angelegtes Variablenprofil (Darstellungen)
    - bestehende Instanzen behalten beim Update die Variablenprofile (über `Migrate()`)

- 1.4 @ 15.12.2026 15:41
  - Neu: Darstellungen statt Variablenprofilen (Einstellung „Darstellungen statt Variablenprofilen verwenden“, ab Symcon 9.0; Voreinstellung bei neu angelegten Instanzen: Darstellungen); dann werden keine Variablenprofile angelegt, auch nicht das Profil der Instanz (Profile)
  - Neu: bei Darstellungen im Experten-Bereich „Nicht mehr benutzte Variablenprofile löschen“ (mit Rückfrage) statt „Variablenprofile erneut einrichten“
  - interne Änderungen
    - Variablenprofile als Definition (`ModuleVarProfile()`, `ModuleVarProfileNames()`), Anlegen in `ApplyChanges()` statt `Create()`
  - update submodule CommonStubs
    - Darstellungen statt Variablenprofilen (`CommonMaintainVariable()`, Zuordnung der Standardprofile, Farben als Hintergrund u. a.)
    - Schaltfläche „Variablenprofile erneut einrichten“ bzw. „nicht mehr benutzte löschen“ (`DeleteVarProfiles()`)
    - `ApiCallCollect()`: wechselnde Zahlen im Fehlertext von curl vereinheitlicht

- 1.3.1 @ 07.12.2026 12:37
  - Fix: Einheit im Variablenprofil „SyrConnect.Temperature“ hatte das Ordinalzeichen „º“ statt des Gradzeichens „°“; bestehende Instanzen werden mit "Update abschließen" umgestellt
  - interne Änderungen
    - GitHub-Action (Style-Check) entfernt

- 1.3 @ 02.12.2026 13:40
  - Neu: optional Verwendung des (undokumentierten) Sammelabrufs ("all") anstelle vieler einzelner Abrufe
    - wird der Sammelabruf vom Gerät nicht (mehr) unterstützt, geht die Instanz in den Status "Instanz ist inaktiv (Sammelabruf nicht unterstützt)" (mit Meldung im Log); dann die Option abschalten
  - Neu: Geheimnisse (z. B. WLAN-Key) im Debug ausblenden; Anzeige bei Bedarf im Panel "Information" befristet einschaltbar
  - Änderung: ein Datenabruf wird bei Fehlschlag wegen Nicht-Erreichbarkeit des Geräte-Service (Verbindung abgelehnt) bis zu 2 mal wiederholt; Verbindungsaufbau max. 5s; nach einem Server-/Verbindungsfehler entfallen die restlichen Einzelabrufe des Durchlaufs
  - Änderung: "Zustand prüfen" zeigt nur die Werte an, die das Gerät liefert; LAN-Angaben nur bei Geräten mit LAN-Schnittstelle
  - Fix: Rückgabe-Status der Datenabfrage wird korrekt beachtet; nicht gelieferte Werte überschreiben keine Variablen mehr
  - Fix: Quittieren der aktuellen Nachricht schlug fehl (fehlerhafter Methodenname)
  - Fix: Timer wird beim Systemstart nicht mehr gesetzt, wenn die Instanz deaktiviert ist
  - Fix: Gerätepfad für TrioDFR LS laut API "trio" (Gerätetyp derzeit noch nicht auswählbar)
  - Versions-Historie nach CHANGELOG.md verschoben
  - update submodule CommonStubs
    - MaskSecrets(), unmaskierte Debug-Ausgabe auf Zeit
    - GetOAuthState(), CheckOAuthState(), ClearOAuthState()
    - Fix GetArrayElem(), UnregisterHook(); Submodul .style entfernt

- 1.2 @ 11.05.2026 15:02
  - Fix: Änderung von deprecated php code
  - update submodule CommonStubs

- 1.1 @ 26.01.2026 17:49
  - Neu: Integration eine SafeTech (ohne "Plus")
  - Neu: Abrufen der aktuellen Grenzwerte der Leckage-Erkennung und Angabe der prozentualern Ausnutzung dieser Grenzen
  - Fix: "vendor" angegeben

- 1.0 @ 23.08.2025 10:35
  - Initiale Version
