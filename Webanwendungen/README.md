# Medizinische Informationssysteme – Antikörperbestimmung

## Projektbeschreibung

Dieses Projekt wurde im Rahmen der Lehrveranstaltung **Medizinische Informationssysteme – Programming Lab I und II** entwickelt.

Das System bildet den Ablauf einer Antikörperuntersuchung zwischen Hausarztpraxis, Labor und Buchhaltung ab. Ein Patient wird in der Arztpraxis erfasst, ein Arztbesuch dokumentiert und eine Blutprobe für die Antikörperbestimmung an das Labor übermittelt. Die Untersuchungsergebnisse werden gespeichert und einem Laborbefund zugeordnet. Die Buchhaltung verwaltet die entsprechenden Leistungen und Rechnungen.

## Datenbank

Die relationale Datenbank wurde mit **MySQL 8.0** umgesetzt und läuft in einer Docker-Umgebung auf einem Raspberry Pi.

Sie besteht aus drei Datenbankschemas mit insgesamt 34 Tabellen:

- **hausarzt_db:** Patienten, Ärzte, Benutzer, Arztbesuche, Laboraufträge und empfangene Befunde.
- **labor_db:** Laboraufträge, Blutproben, Antikörpermessungen und Laborbefunde.
- **buchhaltung_db:** Leistungen, Rechnungen und Rechnungspositionen.

Die Tabellen sind über Primär- und Fremdschlüssel miteinander verbunden. Zusätzlich wurden Integritätsbedingungen und fiktive Beispieldaten implementiert.

## Webanwendung – Programming Lab II

Die Webanwendung wurde mit **PHP, HTML und CSS** entwickelt und wird lokal über XAMPP ausgeführt. Sie greift auf die bestehende MySQL-Datenbank zu.

Folgende Funktionen wurden umgesetzt:

- Patienten suchen und Patientendetails anzeigen
- Neue Patienten anlegen
- Arztbesuche (Encounters) erstellen
- Fiktive Antikörperergebnisse erfassen und dem jeweiligen Patienten und Arztbesuch zuordnen
- Den Untersuchungsgrund eines bestehenden Arztbesuchs bearbeiten
- Eingaben überprüfen und verständliche Fehlermeldungen anzeigen

Die eingegebenen Informationen werden dauerhaft in MySQL gespeichert. Die persistente Speicherung wurde durch einen Neustart des Apache-Webservers erfolgreich überprüft.

## Installation und Ausführung

**Voraussetzungen:** PHP mit PDO-MySQL, Apache/XAMPP und ein erreichbarer MySQL-8.0-Server.

1. Den Ordner der Webanwendung nach `C:\xampp\htdocs\medizin` kopieren.
2. Die Datenbank aus der bereitgestellten SQL-Datei in MySQL importieren.
3. Die lokale Datenbankverbindung in `datenbank.php` mit den entsprechenden Zugangsdaten konfigurieren.
4. Bei Verwendung des Raspberry Pi den SSH-Tunnel zur Datenbank herstellen.
5. Apache über XAMPP starten.
6. Im Browser `http://localhost/medizin/` öffnen.

Die SQL-Abfragen können zusätzlich in MySQL Workbench ausgeführt werden, um die gespeicherten Informationen und ihre Beziehungen zu überprüfen.

## Bekannte Einschränkungen

Die Anwendung ist ein Lehrprototyp und verwendet ausschließlich fiktive Daten. Sie besitzt keine vollständige Benutzer- und Rechteverwaltung und ist nicht für den klinischen Einsatz geeignet.

Die Laborergebnisse werden zu Demonstrationszwecken erfasst. Eine automatische Anbindung an medizinische Laborgeräte ist nicht implementiert.

Die Webanwendung wird lokal ausgeführt und benötigt eine funktionierende Verbindung zum MySQL-Server. Eine öffentliche Bereitstellung der Webseite ist nicht vorgesehen.

## Projektdokumentation

Das Repository enthält die Projektdokumentation mit dem medizinischen Ablauf, dem UML-Domänenmodell, den EER-Diagrammen und der technischen Umsetzung der Datenbank sowie der Webanwendung.

## Technologien

- MySQL 8.0
- Docker und Raspberry Pi
- PHP, HTML und CSS
- Apache / XAMPP
- MySQL Workbench
- GitHub
