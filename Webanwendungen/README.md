# Medizinische Informationssysteme – Antikörperbestimmung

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
