# Entwicklerhandbuch

Dieses Handbuch richtet sich an alle, die an StuMV mitentwickeln oder eine Anwendung an StuMV anbinden. Wie StuMV bedient wird, steht im [Benutzerhandbuch](/user/einfuehrung/was-ist-stumv), wie es betrieben wird im [Administrationshandbuch](/admin/).

## Einstieg

| Seite | Inhalt |
| --- | --- |
| [Entwicklungsumgebung](./entwicklungsumgebung) | lokalen Stack mit Containern starten, Demo-Zugänge |
| [Tests](./tests) | Testsuite ausführen und schreiben, parallele Läufe, PostgreSQL |
| [Beitragen](./beitragen) | Code-Qualität, Konventionen, CI, Dokumentation |

## Architektur

Die Architekturdokumentation folgt der Gliederung von [arc42](https://arc42.org/overview):

- [Einführung und Ziele](./architektur/einfuehrung-und-ziele)
- [Randbedingungen](./architektur/randbedingungen)
- [Kontextabgrenzung](./architektur/kontextabgrenzung)
- [Lösungsstrategie](./architektur/loesungsstrategie)
- [Bausteinsicht](./architektur/bausteinsicht)
- [Laufzeitsicht](./architektur/laufzeitsicht)
- [Verteilungssicht](./architektur/verteilungssicht)
- [Querschnittliche Konzepte](./architektur/querschnittliche-konzepte)
- [Architekturentscheidungen](./architektur/architekturentscheidungen)
- [Qualitätsanforderungen](./architektur/qualitaetsanforderungen)
- [Risiken und technische Schulden](./architektur/risiken-und-technische-schulden)
- [Glossar](./architektur/glossar)

## Schnittstellen

- [Verzeichnis-API](./api/) – lesender Zugriff für angebundene Anwendungen (OAuth 2.0 Client Credentials)
- OpenID Connect – siehe [OIDC-Clients](/user/administration/oidc-clients) und [Querschnittliche Konzepte](./architektur/querschnittliche-konzepte#openid-connect-provider)

## Das Repository auf einen Blick

| Pfad | Inhalt |
| --- | --- |
| `app/Livewire/` | die Oberfläche: eine Livewire-Komponente pro Seite, nach Bereich gruppiert |
| `app/Ldap/` | LDAP-Modelle (LdapRecord): Studierendenschaften, Personen, Gremien, Rollen, Gruppen, Domains |
| `app/Models/` | Eloquent-Modelle: Mitgliedschaften, Clients, Identity Provider, Protokoll, Einstellungen |
| `app/Policies/`, `app/Http/Middleware/` | Berechtigungen |
| `app/Support/` | fachliche Dienste, gegliedert in `Accounts/`, `Auth/`, `Mailman/`, `Pdf/` und `Sync/`; dazu z. B. das Protokoll |
| `app/Services/Oidc/` | Anpassungen am OpenID-Connect-Provider |
| `app/Console/Commands/` | Artisan-Befehle für Abgleich, Wartung und Migration |
| `routes/` | `web.php` (Oberfläche, OIDC), `api.php` (Verzeichnis-API) |
| `resources/views/` | Blade-Views der Livewire-Komponenten |
| `lang/de`, `lang/en` | Oberflächentexte |
| `docker/` | Container für den Entwicklungsstack, u. a. das produktionsnahe OpenLDAP |
| `tests/` | Pest-Tests |
| `docs/` | diese Dokumentation (VitePress) |
