# Einstellungen der Studierendenschaft

Unter **Einstellungen** in der Seitenleiste verwalten Administrator:innen die Studierendenschaft selbst. Die Übersicht führt zu folgenden Bereichen:

![Übersicht der Einstellungen](/screenshots/settings.png)

- [Studierendenschaft](#studierendenschaft) – Name, Anschrift, Kontoverbindung, [Zwei-Faktor-Authentifizierung](#zwei-faktor-authentifizierung)
- [Erscheinungsbild](#erscheinungsbild) – Logo, Hintergrundbild, Hinweis auf der Login-Seite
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

Legt fest, ob Mitglieder sich zusätzlich mit einem [Einmalcode](/user/mitglieder/profil#zwei-faktor-authentifizierung) anmelden:

| Einstellung | Wirkung |
| --- | --- |
| **Aus** | Niemand kann die Zwei-Faktor-Authentifizierung neu einrichten. Bereits eingerichtete bleiben aktiv und lassen sich weiter abschalten. |
| **Freiwillig** | Jede Person entscheidet selbst. |
| **Pflicht** | Wer sich mit Passwort anmeldet und noch keinen Code eingerichtet hat, wird direkt zur Einrichtung geschickt und kann StuMV und angebundene Anwendungen erst danach nutzen. Abschalten ist nicht möglich. |

Anmeldungen über einen externen [Identity Provider](./identity-provider) sind immer ausgenommen – dort ist der Identity Provider für die Absicherung zuständig.

Hat jemand sein Gerät verloren, öffnet ihr sein Profil, wechselt zum Reiter **Zwei-Faktor-Authentifizierung** und klickt auf **Zurücksetzen**. Die Person wird dabei überall abgemeldet und per E-Mail informiert. Das Zurücksetzen steht im [Aktivitätsprotokoll](./aktivitaetsprotokoll).

Wer die Zwei-Faktor-Authentifizierung eingerichtet hat, siehst du in der Mitgliederliste in der Spalte **2FA**.

### Zwei-Faktor-Authentifizierung

Legt fest, ob sich Mitglieder zusätzlich zum Passwort mit einem Einmalcode aus einer Authenticator-App anmelden:

| Einstellung | Wirkung |
| --- | --- |
| **Aus** | Niemand kann die Zwei-Faktor-Authentifizierung neu einrichten. Bereits eingerichtete bleiben aktiv und können im [Profil](/user/mitglieder/profil#zwei-faktor-authentifizierung) abgeschaltet werden. |
| **Freiwillig** | Jede Person entscheidet selbst. |
| **Pflicht** | Wer sich mit Passwort anmeldet und noch keine Zwei-Faktor-Authentifizierung hat, wird direkt zur Einrichtung geschickt und kann StuMV und angebundene Anwendungen erst danach nutzen. Abschalten ist nicht mehr möglich. |

Anmeldungen über einen [Identity Provider](./identity-provider) sind immer ausgenommen. Dort ist der Identity Provider für eine Zwei-Faktor-Authentifizierung zuständig.

Hat eine Person ihr Gerät verloren, setzt du ihre Zwei-Faktor-Authentifizierung in ihrem Profil unter **Zwei-Faktor-Authentifizierung → Zurücksetzen** zurück. Die Person wird dabei überall abgemeldet. Das Zurücksetzen steht im [Aktivitätsprotokoll](./aktivitaetsprotokoll).

## Erscheinungsbild

Passe die Login- und Registrierungsseite an eure Studierendenschaft an:

| Einstellung | Wirkung |
| --- | --- |
| **Logo** | ersetzt das Standard-Logo auf Login- und Registrierungsseite |
| **Hintergrundbild** | wird als Hintergrund dieser Seiten angezeigt |
| **Hinweis auf der Login-Seite** | ein frei formulierbarer Text, z. B. für Wartungsankündigungen oder Hilfe bei der Anmeldung; mit **Hinweis anzeigen** ein- und ausschaltbar |

Logo und Hintergrundbild lassen sich nach dem Hochladen zuschneiden und jederzeit wieder entfernen.

![Einstellungen zum Erscheinungsbild der Login-Seite](/screenshots/branding.png)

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
