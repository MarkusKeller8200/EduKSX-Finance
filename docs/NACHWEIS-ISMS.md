# Nachweis ISMS – Modul `finance`

Für das ISMS der Schule (Leitfaden Informationssicherheit in Volksschulen) nach
[KONZEPT-DATENSCHUTZ-ZH](https://github.com/MarkusKeller8200/EduKSX-Architektur/blob/main/docs/KONZEPT-DATENSCHUTZ-ZH.md)
§6 (DZ5). Arbeitshilfe, keine Rechtsberatung; von keiner Fachperson geprüft.

Stand: 28.12.2026 · Modulversion: 0.2.0 · Höchste Stufe Kanton ZH: vertraulich ·
Verantwortlich: [bezeichnet die Schule]

Heute läuft das Modul nur auf dem eigenen Rechner. Die Spalte «Betrieb» beschreibt, was ein Server braucht
([#16](https://github.com/MarkusKeller8200/EduKSX-Finance/issues/16)). Status: Offen, In Arbeit, Im Test, 🟢 Erledigt. Er gilt für
die Zeile als Ganzes.

| Anforderung | Erfüllt durch das Modul | Erfüllt durch den Betrieb | Aufgabe der Schule | Status |
| --- | --- | --- | --- | --- |
| Zugriffsschutz | [Rollen und Rechte](ROLLEN-RECHTE.md), zweiter Faktor für die Administration, Einmalpasswort beim ersten Anmelden, begrenzte Anmeldeversuche | Härtung, HTTPS, Zugriff nur über VPN: fehlt | Rollen zuweisen, Austritte melden | Offen |
| Trennung der Organisationen | Jede Abfrage ist auf die eigene Organisation beschränkt, mit Tests | Eigene Instanz je Kunde | – | Im Test |
| Protokollierung | Sicherheitsprotokoll mit Prüfkette, Historie jeder Änderung ohne personenbezogene Werte; Lesezugriffe werden nicht protokolliert | Aufbewahrung und Auswertung: fehlt | Protokolle kontrollieren, Fristen bestätigen | Offen |
| Datensicherung | Kopie der Datenbank vor jedem Update, die letzten 10 bleiben; sie liegt auf demselben Rechner und enthält Belege und Vorlagen nicht | Externe Sicherung und Restore-Test: fehlt | – | Offen |
| Löschung und Archiv | Fristen je Tabelle im [Verzeichnis der Bearbeitungen](DATENSCHUTZ-VERZEICHNIS.md); Dateien werden mit ihrem Datensatz gelöscht. Kein automatisches Löschen der Fachdaten, kein Archivangebot | Löschregister ausserhalb der Datenbank: fehlt | Fristen bestätigen, Archivangebot klären | Offen |
| Vertrauliche Ablage | Belege, Vorlagen und PDF nur in der privaten Ablage und nur nach Anmeldung | Verschlüsselte Datenträger | Lohnangaben in den Excel-Dateien vor dem Import prüfen | Im Test |
| Datenaustausch | Excel, PDF und lesende API nur mit dem Recht «lesen»; keine Übermittlung an Dritte durch das Modul | – | Exportierte Dateien schützen | Im Test |
| Lücken in Abhängigkeiten | Prüfung bei jeder Änderung in der CI, [Lizenzen](LIZENZEN.md) | Updates einspielen | – | Im Test |
| Vorabkontrolle bzw. DSFA | Verzeichnis, Datenklassen und Entwurf der Unterlagen als Grundlage | – | Vorlegen und entscheiden ([#3](https://github.com/MarkusKeller8200/EduKSX-Finance/issues/3)) | In Arbeit |
