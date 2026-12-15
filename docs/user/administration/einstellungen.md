# Einstellungen der Studierendenschaft

Unter **Einstellungen** in der Seitenleiste verwalten Administrator:innen die Studierendenschaft selbst. Die Übersicht führt zu folgenden Bereichen:

![Übersicht der Einstellungen](/screenshots/settings.png)

- [Studierendenschaft](#studierendenschaft) – Name, Anschrift, Kontoverbindung, [Zwei-Faktor-Authentifizierung](#zwei-faktor-authentifizierung)
- [Erscheinungsbild](#erscheinungsbild) – Logo, Hintergrundbild, Hinweis auf der Login-Seite
- [Nutzungsbedingungen](#nutzungsbedingungen) – Zustimmung bei Registrierung und Login
- [Domains](#domains) – automatische Zuordnung neuer Mitglieder
- [Mitgliedschaften-Export](#mitgliedschaften-export) – Vorlagen für Tätigkeits-Bescheinigungen
- [OIDC-Clients](./oidc-clients), [Identity Provider](./identity-provider), [API-Clients](./api-clients) – Anbindung anderer Anwendungen

## Studierendenschaft

Hier pflegst du die Stammdaten deiner Studierendenschaft:

- **Name**
- **Anschrift und Kontakt**: Straße, Hausnummer, Postleitzahl, Ort, Gebäude, Raum, E-Mail-Adresse, Telefonnummer, Website
- **Kontoverbindung**: Kreditinstitut, IBAN, BIC
- **Sicherheit**: [Zwei-Faktor-Authentifizierung](#zwei-faktor-authentifizierung)

Anschrift, Kontakt und Kontoverbindung erscheinen im Briefkopf und in der Fußzeile der [Tätigkeits-Bescheinigungen](/user/mitglieder/mitgliedschaften#mit-anschreiben).

### Zwei-Faktor-Authentifizierung

Legt fest, ob sich Mitglieder zusätzlich zum Passwort mit einem [Einmalcode](/user/mitglieder/profil#zwei-faktor-authentifizierung) aus einer Authenticator-App anmelden müssen:

![Auswahl der Zwei-Faktor-Authentifizierung](/screenshots/two-factor-settings.png)

| Einstellung | Wirkung |
| --- | --- |
| **Freiwillig** | Jede Person entscheidet selbst. Das ist die Voreinstellung. |
| **Pflicht für Admins und Moderator:innen** | Wie *Pflicht*, aber nur für Admins und Moderator:innen der Studierendenschaft und ihrer Gremien. Sie erfahren bei der Einrichtung, dass sie wegen ihrer Rolle dazu verpflichtet sind. Für alle anderen ist sie freiwillig. |
| **Pflicht** | Wer sich mit Passwort anmeldet und noch keinen Code eingerichtet hat, wird nach der Anmeldung auf eine eigene Einrichtungsseite geschickt und kann StuMV und angebundene Anwendungen erst danach nutzen. Abschalten ist nicht möglich. |

Anmeldungen über einen externen [Identity Provider](./identity-provider) sind immer ausgenommen – dort ist der Identity Provider für die Absicherung zuständig.

Hat eine Person ihr Gerät verloren, öffnest du ihr Profil, wechselst zum Reiter **Konto** und klickst bei der Zwei-Faktor-Authentifizierung auf **Zurücksetzen**. Die Person wird dabei überall abgemeldet und per E-Mail informiert. Das Zurücksetzen steht im [Aktivitätsprotokoll](./aktivitaetsprotokoll).

Wer die Zwei-Faktor-Authentifizierung eingerichtet hat, siehst du in der Mitgliederliste in der Spalte **2FA**. Mit dem Filter **Zwei-Faktor-Authentifizierung** über der Liste zeigst du nur Mitglieder mit oder ohne eingerichteten zweiten Faktor an.

## Erscheinungsbild

Passe die Login- und Registrierungsseite an eure Studierendenschaft an:

| Einstellung | Wirkung |
| --- | --- |
| **Logo** | ersetzt das Standard-Logo auf Login- und Registrierungsseite |
| **Hintergrundbild** | wird als Hintergrund dieser Seiten angezeigt |
| **Hinweis auf der Login-Seite** | ein frei formulierbarer Text, z. B. für Wartungsankündigungen oder Hilfe bei der Anmeldung; mit **Hinweis anzeigen** ein- und ausschaltbar |

Logo und Hintergrundbild lassen sich nach dem Hochladen zuschneiden und jederzeit wieder entfernen.

![Einstellungen zum Erscheinungsbild der Login-Seite](/screenshots/branding.png)

## Nutzungsbedingungen

Hier hinterlegst du Nutzungsbedingungen, denen Mitglieder zustimmen müssen. Mit dem Schalter **Zustimmung abfragen** schaltest du die Abfrage ein und aus.

Solange die Abfrage eingeschaltet ist,

- müssen neue Mitglieder bei der [Registrierung](/user/mitglieder/registrierung-und-anmeldung#registrieren) ein Häkchen bei den Nutzungsbedingungen setzen – auch bei einer Einladung und bei der Registrierung über einen [Identity Provider](./identity-provider),
- werden Mitglieder, die der aktuellen Version noch nicht zugestimmt haben, nach dem Login auf eine Seite geschickt, auf der sie zustimmen oder sich abmelden können,
- sind die Nutzungsbedingungen unter `/<kürzel>/terms` öffentlich abrufbar und in der Fußzeile der Login-Seite sowie im Benutzermenü verlinkt.

Beim Speichern ist **Als neue Version veröffentlichen** vorausgewählt: Alle Mitglieder müssen dann beim nächsten Login erneut zustimmen. Für kleine Korrekturen wie Tippfehler nimmst du das Häkchen heraus – der Text wird dann ersetzt, ohne dass jemand erneut zustimmen muss. Jede veröffentlichte Version bleibt gespeichert, sodass nachvollziehbar ist, wer welcher Fassung zugestimmt hat. Über der Eingabe siehst du, wie viele Personen der aktuellen Version bereits zugestimmt haben.

## Domains

Über Domains werden neue Mitglieder automatisch eurer Studierendenschaft zugeordnet: Wer sich mit einer E-Mail-Adresse einer hinterlegten Domain registriert, landet direkt bei euch. Registrierungen mit anderen Adressen werden abgelehnt.

![Liste der hinterlegten Domains](/screenshots/domains.png)

### Domain hinzufügen

1. Öffne **Einstellungen → Domains** und klicke auf **Domain hinzufügen**.
2. Gib die Domain im Feld **Domain (FQDN)** ein, z. B. `stud.hs-musterstadt.de` – ohne `@` und ohne `https://`.
3. Speichere.

::: tip Mehrere Domains
Viele Hochschulen nutzen unterschiedliche Domains für Studierende und Beschäftigte (z. B. `stud.hs-musterstadt.de` und `hs-musterstadt.de`). Lege dann beide an.
:::

### Domain löschen

Nach dem Löschen können sich Personen mit Adressen dieser Domain nicht mehr selbst registrieren. Bestehende Konten bleiben unverändert.

Personen ohne passende Adresse nehmt ihr über eine [Einladung](/user/moderation/hilfsmittel#zur-registrierung-einladen) auf.

## Mitgliedschaften-Export

Vorlagen bestimmen, wie die [Tätigkeits-Bescheinigungen](/user/mitglieder/mitgliedschaften#tatigkeits-bescheinigung-erstellen) eurer Mitglieder aussehen. Beim Export wählen Mitglieder unter *„Was benötigst du?“* eine Vorlage aus. Ohne Vorlage enthält der Export nur eine Übersicht der Mitgliedschaften.

![Liste der Vorlagen für den Mitgliedschaften-Export](/screenshots/export-templates.png)

### Vorlage anlegen

1. Öffne **Einstellungen → Mitgliedschaften-Export** und klicke auf **Neue Vorlage**.
2. Gib einen **Namen** ein, unter dem Mitglieder die Vorlage finden, z. B. *Flexsemester-Antrag*.
3. Wähle das **Datumsformat** für die Zeiträume.
4. Lege fest, ob ein **Anschreiben** vorangestellt wird, und fülle es gegebenenfalls aus (siehe unten).
5. Speichere.

![Bearbeiten einer Vorlage mit Briefkopf, Empfänger und Absender](/screenshots/export-template.png)

### Anschreiben

| Bereich | Inhalt |
| --- | --- |
| **Briefkopf** | Überschrift und Untertitel |
| **Anschreiben von** | *Studierendenschaft*, *Exportierende Person* oder *Mitglied* – bestimmt, wessen Name und Anschrift als Absender erscheinen |
| **Absender** | Absender-Organisation, Struktureinheit (z. B. *Sprecher:innen*), Gebäude, Raum, E-Mail, Telefon, Website |
| **Empfänger** | *Mitglied* (Adresse aus dessen Profil) oder *Anderer Adressat* mit Organisation, Struktureinheit, Name und Anschrift – z. B. das Prüfungsamt |
| **Inhalt** | Betreff und Text |

### Platzhalter

In Betreff und Text kannst du Platzhalter verwenden, die beim Export ersetzt werden:

| Platzhalter | wird ersetzt durch |
| --- | --- |
| `[person.name]` | Name der exportierten Person |
| `[person.email]` | E-Mail-Adresse |
| `[person.course]` | Studiengang |
| `[person.street]` | Straße und Hausnummer |
| `[person.postal_code]` | Postleitzahl |
| `[person.city]` | Ort |
| `[person.phone]` | Telefonnummer |
| `[sender.name]` | Name der exportierenden Person |
| `[realm.name]` | Name der Studierendenschaft |
| `[today]` | heutiges Datum im gewählten Format |
| `[signature]` | Unterschriftsfeld |

Das **Unterschriftsfeld** muss allein in einem eigenen Absatz stehen. Optional können darunter Name und Funktion gedruckt werden:

```
[signature;name=[sender.name];function=Sprecher:in]
```

::: details Beispiel: Text für einen Flexsemester-Antrag
```
Sehr geehrte Damen und Herren,

hiermit bestätigen wir, dass [person.name] (Studiengang [person.course])
sich in den unten aufgeführten Gremien der [realm.name] engagiert hat.

Mit freundlichen Grüßen

[signature;name=[sender.name];function=Sprecher:in]
```
:::
