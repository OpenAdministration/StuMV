# Profil & Konto

Dein Profil erreichst du über **Profil** in der Seitenleiste. Es ist in mehrere Reiter gegliedert.

## Stammdaten

Hier pflegst du deine persönlichen Daten:

- Vorname und Nachname
- Studiengang
- Straße und Hausnummer, Postleitzahl, Ort
- Telefonnummer (mit Ländervorwahl, z. B. `+49 …`)

Der **Anmeldename** kann nicht geändert werden.

![Profil mit den Reitern Stammdaten, Bild, Mitgliedschaften, Passwort ändern, Sitzungen und Konto](/screenshots/profile.png)

::: tip Wofür wird die Anschrift gebraucht?
Deine Anschrift wird u. a. für das Anschreiben einer [Tätigkeits-Bescheinigung](./mitgliedschaften#tatigkeits-bescheinigung-erstellen) verwendet. Angeschlossene Anwendungen erhalten sie nur, wenn du bei der [Anmeldung](./andere-dienste) zustimmst.
:::

### E-Mail-Adressen

Neben deiner Haupt-E-Mail-Adresse kannst du über **Weitere Adresse hinzufügen** zusätzliche Adressen eintragen. Jede neue Adresse muss über einen Link bestätigt werden, den StuMV an sie schickt; bis dahin ist sie als *Unbestätigt* markiert.

Bestätigte weitere Adressen werden bei der [Anmeldung über einen Identity Provider](./registrierung-und-anmeldung#anmelden-mit-dem-hochschul-login) berücksichtigt – praktisch, wenn deine Hochschule eine andere Adresse übermittelt als die, mit der du dich registriert hast.

## Bild

Lade ein Profilbild hoch und wähle den gewünschten Ausschnitt. Mit **Entfernen** löschst du es wieder.

::: warning
Profilbilder sind öffentlich zugänglich. Mit dem Hochladen stimmst du der Veröffentlichung zu.
:::

## Mitgliedschaften

Zeigt alle Rollen, die du innehast oder innehattest – siehe [Mitgliedschaften & Bescheinigungen](./mitgliedschaften).

## Passwort ändern

Gib dein neues Passwort zweimal ein. Es gelten dieselben [Anforderungen](./registrierung-und-anmeldung#anforderungen-an-das-passwort) wie bei der Registrierung.

## Zwei-Faktor-Authentifizierung

Mit der Zwei-Faktor-Authentifizierung brauchst du zum Anmelden außer deinem Passwort einen sechsstelligen Einmalcode aus einer Authenticator-App. Die App muss das Verfahren SHA256 unterstützen, z. B. Aegis, FreeOTP, 2FAS oder ein Passwortmanager wie Bitwarden. Der Reiter erscheint, wenn deine Studierendenschaft die Zwei-Faktor-Authentifizierung [freigegeben oder vorgeschrieben](/user/administration/einstellungen#zwei-faktor-authentifizierung) hat.

### Einrichten

1. Klicke auf **Einrichten**.
2. Scanne den QR-Code mit deiner Authenticator-App. Klappt das nicht, gib den angezeigten Schlüssel von Hand ein.

   ::: tip Code wird nicht akzeptiert?
   Manche Apps lesen aus dem QR-Code nicht, dass SHA256 verwendet wird, und erzeugen deshalb falsche Codes. Nimm dann eine der oben genannten Apps oder stelle beim Eintragen von Hand *SHA256* als Algorithmus ein.
   :::
3. Gib den Code aus der App und dein aktuelles Passwort ein und klicke auf **Aktivieren**.

Danach werden alle deine anderen Sitzungen beendet, und du bekommst eine Bestätigung per E-Mail. Auch beim Deaktivieren und Zurücksetzen schickt StuMV dir eine E-Mail. Beim nächsten Anmelden fragt StuMV nach dem Passwort zusätzlich nach dem Code.

::: warning Andere Dienste
Die Zwei-Faktor-Authentifizierung gilt auch für Dienste, bei denen du dich direkt mit deinem StuMV-Passwort anmeldest (nicht über *„Mit StuMV anmelden“*). Dort hängst du den Code ohne Leerzeichen an dein Passwort an: aus `geheim` wird z. B. `geheim123456`. Programme, die dein Passwort speichern, etwa Mail- oder Sync-Clients, können sich dann nicht mehr anmelden.
:::

### Deaktivieren

Ist die Zwei-Faktor-Authentifizierung freiwillig, kannst du sie mit **Deaktivieren** wieder abschalten. Zur Bestätigung brauchst du Passwort und Code.

### Gerät verloren?

Wende dich an die Administrator:innen deiner Studierendenschaft. Sie können die Zwei-Faktor-Authentifizierung zurücksetzen. Danach meldest du dich wieder nur mit dem Passwort an und richtest sie, wenn nötig, neu ein.

## Sitzungen

Zeigt alle Geräte und Browser, auf denen du gerade angemeldet bist, mit IP-Adresse und Zeitpunkt der letzten Aktivität. Das aktuelle Gerät ist als *Dieses Gerät* markiert.

![Liste der angemeldeten Sitzungen](/screenshots/sessions.png)

- **Beenden** meldet eine einzelne Sitzung ab.
- **Alle anderen Sitzungen beenden** meldet dich überall außer auf dem aktuellen Gerät ab – sinnvoll, wenn du z. B. vergessen hast, dich an einem öffentlichen Rechner abzumelden.

## Zwei-Faktor-Authentifizierung

Mit der Zwei-Faktor-Authentifizierung brauchst du zusätzlich zu deinem Passwort einen sechsstelligen Einmalcode aus einer Authenticator-App (z. B. Aegis, FreeOTP, Google Authenticator oder die App deines Passwortmanagers). Der Reiter erscheint, sobald deine Studierendenschaft die Zwei-Faktor-Authentifizierung [freigeschaltet](/user/administration/einstellungen#zwei-faktor-authentifizierung) hat.

### Einrichten

1. Klicke auf **Einrichten**.
2. Scanne den QR-Code mit deiner Authenticator-App. Klappt das nicht, gib den angezeigten Schlüssel von Hand ein.

   ::: tip Code wird nicht akzeptiert?
   Manche Apps lesen aus dem QR-Code nicht, dass SHA256 verwendet wird, und erzeugen deshalb falsche Codes. Nimm dann eine der oben genannten Apps oder stelle beim Eintragen von Hand *SHA256* als Algorithmus ein.
   :::
3. Gib den Code aus der App und dein aktuelles Passwort ein und klicke auf **Aktivieren**.

Danach werden deine anderen Sitzungen beendet. Ab sofort fragt StuMV bei jeder [Anmeldung](./registrierung-und-anmeldung#anmelden) nach dem Code.

::: warning Andere Dienste mit Passwort
Die Zwei-Faktor-Authentifizierung gilt auch für Dienste, bei denen du dich direkt mit deinem StuMV-Passwort anmeldest (nicht über *„Mit StuMV anmelden“*). Dort hängst du den Code ohne Leerzeichen an dein Passwort an: aus `MeinPasswort` und dem Code `123456` wird `MeinPasswort123456`. Programme, die dein Passwort speichern, etwa Mail-Apps, funktionieren dann nicht mehr.
:::

### Deaktivieren

Mit **Deaktivieren** und der Eingabe von Passwort und aktuellem Code schaltest du die Zwei-Faktor-Authentifizierung wieder ab. Verlangt deine Studierendenschaft sie, ist das nicht möglich.

### Gerät verloren?

Wende dich an die Administrator:innen deiner Studierendenschaft. Sie können die Zwei-Faktor-Authentifizierung auf deiner Profilseite **zurücksetzen**. Danach meldest du dich nur mit deinem Passwort an und richtest sie, falls verlangt, gleich neu ein.

## Konto

### Konto löschen

Löscht dein Konto samt Profil, Profilbild, Rollen- und Gruppenmitgliedschaften und Sitzungen. Zur Bestätigung musst du deinen Anmeldenamen eintippen.

::: danger
Das Löschen kann nicht rückgängig gemacht werden. Auch deine Mitgliedschafts-Historie geht dabei verloren – erstelle vorher ggf. eine [Bescheinigung](./mitgliedschaften#tatigkeits-bescheinigung-erstellen).
:::

## Profile anderer Personen

Über **Mitglieder** in der Seitenleiste findest du alle Personen deiner Studierendenschaft. Bearbeiten kannst du nur dein eigenes Profil.

Administrator:innen können auch die Profile anderer Mitglieder bearbeiten. Unter **Konto** können sie ein Konto über den Schalter **Konto aktiv** sperren – eine Anmeldung ist dann nicht mehr möglich – oder es löschen.
