[![IPS-Version](https://img.shields.io/badge/Symcon_Version-8.2+-red.svg)](https://www.symcon.de/service/dokumentation/entwicklerbereich/sdk-tools/sdk-php/)
![Code](https://img.shields.io/badge/Code-PHP-blue.svg)
[![License](https://img.shields.io/badge/License-CC%20BY--NC--SA%204.0-green.svg)](https://creativecommons.org/licenses/by-nc-sa/4.0/)

## Dokumentation

**Inhaltsverzeichnis**

1. [Funktionsumfang](#1-funktionsumfang)
2. [Voraussetzungen](#2-voraussetzungen)
3. [Installation](#3-installation)
4. [Funktionsreferenz](#4-funktionsreferenz)
5. [Konfiguration](#5-konfiguration)
6. [Anhang](#6-anhang)
7. [Versions-Historie](#7-versions-historie)

## 1. Funktionsumfang

Anschluss der Geräte der Firma *Syr* der Modellreihe *Connect* über die [öffentliche API](https://iotsyrpublicapi.z1.web.core.windows.net/#einleitung) im lokalen Netzwerk.

Grundsätzlich werden alle dort aufgeführten Modelle unterstützt; derzeit sind nur *SafeTech +* und *SafeTech* ausprogrammiert. Die anderen, in dieser Dokumentation aufgeführten, Modelle, bitte an den Autor wenden.

Es werden alle relevanten Werte ausgelesen und die notwendigen Steuerungen abgebildet; Parametrierung etc. muss über die Hersteller-eigenen Methoden vorgenommen werden.

## 2. Voraussetzungen

- Symcon ab Version 8.2
- ein ensprechendes, im lokalen Netzwerk eingebundenes, Gerät

Hinweis: Die Statusvariablen werden ausschließlich vom Modul beschrieben; ein `SetValue()` aus eigenen Skripten auf diese Variablen ist nicht möglich (ab Version 2.0).

## 3. Installation

### a. Installation des Moduls

Im [Module Store](https://www.symcon.de/service/dokumentation/komponenten/verwaltungskonsole/module-store/) ist das Modul unter dem Suchbegriff *Syr Connect* zu finden.<br>
Alternativ kann das Modul über [Module Control](https://www.symcon.de/service/dokumentation/modulreferenz/module-control/) unter Angabe der URL `https://github.com/demel42/IPSymconSyrConnect.git` installiert werden.

### b. Einrichtung in IPS

## 4. Funktionsreferenz

alle Funktionen sind über _RequestAction_ der jew. Variablen ansteuerbar

`SyrConnect_SwitchValve(int $InstanzID, bool $val)`<br>
Schaltet das Hauptventil (*true* = offen, *false* = geschlossen)

`SyrConnect_SetActiveProfile(int $InstanzID, int $val)`<br>
Setzt das aktive Profil. Es gibt ein Variablenprofil *SyrConnect.Profiles_\<InstanceID\>* in dem die im Gerät konfigurierten Profile hinterlegt werden müssen (bei Darstellungen entsprechend in der Darstellung der Variable _Aktives Profil_).

`SyrConnect_SwitchBuzzer(int $InstanzID, bool $val)`<br>
Aktiviert/Deaktiviert den Alarmsummer

`SyrConnect_ClearCurrentAlarm(int $InstanzID)`<br>
Löscht den aktuellen Alarm

`SyrConnect_ClearCurrentWarning(int $InstanzID)`<br>
Löscht die aktuelle Warnung

`SyrConnect_ClearCurrentNotification(int $InstanzID)`<br>
Löscht die aktuelle Meldung


## 5. Konfiguration

### SyrConnect

#### Properties

| Eigenschaft               | Typ      | Standardwert | Beschreibung |
| :------------------------ | :------  | :----------- | :----------- |
| Instanz deaktivieren      | boolean  | false        | Instanz temporär deaktivieren |
|                           |          |              | |
| Host                      | string   |              | Hostname/IP des Gerätes |
|                           |          |              | |
| Port                      | int      | 5333         | Port der lokalen API |
|                           |          |              | |
| Gerätetyp                 | int      | 0            | Derzeit nur 0=kein, 2=SafeTech+, 5=SafeTech |
|                           |          |              | |
| Sammelabruf               | boolean  | false        | (undokumentierten) Sammelabruf statt Einzelabrufen pro Variable verwenden; deutlich schneller. Unterstützt das Gerät ihn nicht (mehr), geht die Instanz in den Status „Sammelabruf nicht unterstützt“ |
|                           |          |              | |
| Leckagebegrenzungen       | boolean  | false        | Variablen für aktuelle Leckagebegrenzungen anlegen |
|                           |          |              | |
| Aktualisierungsintervall  | int      | 60           | Intervall in Sekunden |
|                           |          |              | |
| Darstellungen statt Variablenprofilen verwenden | boolean | (s. Text) | ab Symcon 9.0: Variablen erhalten eine Darstellung statt des Variablenprofils – mit Aktion (Ventil, Profil, Alarmsummer) _Aufzählung_, sonst _Wertanzeige_. Bei Darstellungen legt das Modul keine Variablenprofile an, auch nicht das Profil der Instanz (*SyrConnect.Profiles_\<InstanceID\>*); vorhandene bleiben erhalten und lassen sich im Experten-Bereich mit „Nicht mehr benutzte Variablenprofile löschen“ entfernen (nur Profile, die keine Variable mehr verwendet; Verwendung z. B. in Skripten wird nicht geprüft). Voreinstellung: bei einer neu angelegten Instanz Darstellungen, bei bestehenden Instanzen weiterhin Variablenprofile |
|                           |          |              | |

#### Aktionen

| Bezeichnung                | Beschreibung |
| :------------------------- | :----------- |
|                            | |
| Zustand prüfen             | Basisdaten des Geräts zur Überprüfung abrufen und darstellen |
| Aktualisiere Status        | Daten manuell abrufen |
|                            | |
| Modul-Informationen, Ressourcenverbrauch | Panel _Protokollierung und Debug_: Angaben zum Modul bzw. zum Ressourcenverbrauch der Instanz (als Dialog) |

Im Panel _Protokollierung und Debug_ lassen sich Geheimnisse (Token, Passwörter, Schlüssel), die im Debug normalerweise maskiert erscheinen, für eine einstellbare Zeit im Klartext anzeigen; der Experten-Bereich enthält Modul-Informationen und Ressourcenverbrauch.

### Variablenprofile

Es werden folgende Variablenprofile angelegt (nur ohne Darstellungen, s. _Darstellungen statt Variablenprofilen verwenden_):
* Boolean<br>
SyrConnect.Buzzer,
SyrConnect.ValveAction

* Integer<br>
SyrConnect.Alarm, SyrConnect.Alarm_SAFETECH,
SyrConnect.Conductivity,
SyrConnect.Flow,
SyrConnect.Flowleakage,
SyrConnect.Hardness,
SyrConnect.MicroleakageTestState,
SyrConnect.Minutes,
SyrConnect.Notification,
SyrConnect.Profiles_\<InstanceID\>
SyrConnect.Seconds,
SyrConnect.Timeleakage,
SyrConnect.Utilization,
SyrConnect.ValveState,
SyrConnect.Volumeleakage,
SyrConnect.Warning

* Float<br>
SyrConnect.Pressure,
SyrConnect.Temperature,
SyrConnect.Voltage,
SyrConnect.Volume

## 6. Anhang

### GUIDs
- Modul: `{4A7B6863-CC71-D595-BC77-C0B14043994B}`
- Instanzen:
  - SyrConnect: `{69C41FD6-14D2-6296-88BB-D0C0300F8FEB}`
- Nachrichten:

### Quellen
- API-Dokumentation: https://iotsyrpublicapi.z1.web.core.windows.net

## 7. Versions-Historie

Siehe [CHANGELOG.md](CHANGELOG.md).
