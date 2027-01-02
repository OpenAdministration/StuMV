# Profil & Konto

Dein Profil erreichst du über **Profil** in der Seitenleiste. Es ist in mehrere Reiter gegliedert.

## Stammdaten

Hier pflegst du deine persönlichen Daten:

- Vorname und Nachname
- Studiengang
- Straße und Hausnummer, Postleitzahl, Ort
- Telefonnummer (mit Ländervorwahl, z. B. `+49 …`)

Der **Anmeldename** kann nicht geändert werden.

![Profil mit den Reitern Stammdaten, Bild, Mitgliedschaften, Konto und Sitzungen](/screenshots/profile.png)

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

## Konto

### Passwort ändern

Über **Passwort ändern** gibst du zuerst dein aktuelles Passwort ein, mit eingerichteter Zwei-Faktor-Authentifizierung auch den Einmalcode, und dann zweimal das neue. Es gelten dieselben [Anforderungen](./registrierung-und-anmeldung#anforderungen-an-das-passwort) wie bei der Registrierung. Kennst du dein aktuelles Passwort nicht, etwa weil du dich über einen Identity Provider registriert hast, melde dich ab und nutze **Passwort vergessen**.

### Zwei-Faktor-Authentifizierung

Mit der Zwei-Faktor-Authentifizierung brauchst du zum Anmelden außer deinem Passwort einen sechsstelligen Einmalcode aus einer Authenticator-App. Die App muss das Verfahren SHA256 unterstützen, z. B. Aegis, FreeOTP, 2FAS oder ein Passwortmanager wie Bitwarden. Ob du sie nutzen musst, legt deine Studierendenschaft [fest](/user/administration/einstellungen#zwei-faktor-authentifizierung). Musst du sie nutzen, zeigt dir StuMV nach der Anmeldung eine eigene Seite, auf der du sie gleich einrichtest – die Schritte sind dieselben wie unten.

#### Einrichten

1. Klicke auf **Einrichten**. Es öffnet sich ein Dialog.
2. Scanne den QR-Code mit deiner Authenticator-App. Klappt das nicht, gib den angezeigten Schlüssel von Hand ein oder kopiere ihn mit dem Button daneben. Hast du noch keine App, findest du darunter Links zu FreeOTP für App Store, Google Play und F-Droid.

   ![Einrichtung mit QR-Code und Schlüssel](/screenshots/two-factor-setup.png)

   ::: tip Code wird nicht akzeptiert?
   Manche Apps lesen aus dem QR-Code nicht, dass SHA256 verwendet wird, und erzeugen deshalb falsche Codes. Nimm dann eine der oben genannten Apps oder stelle beim Eintragen von Hand *SHA256* als Algorithmus ein.
   :::
3. Klicke auf **Weiter**, gib dein aktuelles Passwort und den Code aus der App ein und klicke auf **Aktivieren**.

Danach werden deine anderen Sitzungen beendet, und du bekommst eine Bestätigung per E-Mail. Ab sofort fragt StuMV bei jeder [Anmeldung](./registrierung-und-anmeldung#anmelden) nach dem Passwort zusätzlich nach dem Code.

::: warning Andere Dienste
Die Zwei-Faktor-Authentifizierung gilt auch für Dienste, bei denen du dich direkt mit deinem StuMV-Passwort anmeldest (nicht über *„Mit StuMV anmelden“*). Dort hängst du den Code ohne Leerzeichen an dein Passwort an: aus `MeinPasswort` und dem Code `123456` wird `MeinPasswort123456`. Programme, die dein Passwort speichern, etwa Mail- oder Sync-Clients, können sich dann nicht mehr anmelden.
:::

#### Deaktivieren

Mit **Deaktivieren** und der Eingabe von Passwort und aktuellem Code schaltest du die Zwei-Faktor-Authentifizierung wieder ab. Schreibt deine Studierendenschaft sie vor – für alle oder für deine Rolle als Admin oder Moderator:in –, ist das nicht möglich. Auch darüber informiert dich StuMV per E-Mail.

#### Gerät verloren?

Wende dich an die Administrator:innen deiner Studierendenschaft. Sie können die Zwei-Faktor-Authentifizierung auf deiner Profilseite **zurücksetzen**; du bekommst dann eine E-Mail. Danach meldest du dich nur mit deinem Passwort an und richtest sie, falls verlangt, gleich neu ein.

### Konto löschen

Löscht dein Konto samt Profil, Profilbild, Rollen- und Gruppenmitgliedschaften und Sitzungen. Zur Bestätigung musst du deinen Anmeldenamen eintippen.

::: danger
Das Löschen kann nicht rückgängig gemacht werden. Auch deine Mitgliedschafts-Historie geht dabei verloren – erstelle vorher ggf. eine [Bescheinigung](./mitgliedschaften#tatigkeits-bescheinigung-erstellen).
:::

## Verknüpfte Konten

Zeigt die externen Konten, mit denen du dich über einen [Identity Provider](./registrierung-und-anmeldung#anmelden-mit-dem-hochschul-login) ohne dein StuMV-Passwort anmelden kannst. Den Reiter gibt es nur, wenn deine Studierendenschaft einen Identity Provider eingerichtet hat.

Mit **Verknüpfung löschen** entfernst du eine Verknüpfung. Andere Sitzungen, die darüber angemeldet wurden, werden beendet. Meldest du dich später wieder über den Identity Provider an, bestätigst du die Verknüpfung erneut per E-Mail. Rollen und Rechtegruppen, die du über den Identity Provider erhalten hast, bleiben beim Löschen bestehen.

## Sitzungen

Zeigt alle Geräte und Browser, auf denen du gerade angemeldet bist, mit IP-Adresse und Zeitpunkt der letzten Aktivität. Das aktuelle Gerät ist als *Dieses Gerät* markiert.

![Liste der angemeldeten Sitzungen](/screenshots/sessions.png)

- **Beenden** meldet eine einzelne Sitzung ab.
- **Alle anderen Sitzungen beenden** meldet dich überall außer auf dem aktuellen Gerät ab – sinnvoll, wenn du z. B. vergessen hast, dich an einem öffentlichen Rechner abzumelden.

## Profile anderer Personen

Über **Mitglieder** in der Seitenleiste findest du alle Personen deiner Studierendenschaft. Bearbeiten kannst du nur dein eigenes Profil.

Administrator:innen können auch die Profile anderer Mitglieder bearbeiten. Unter **Konto** können sie ein Konto über den Schalter **Konto aktiv** sperren – eine Anmeldung ist dann nicht mehr möglich – oder es löschen. Ein gesperrtes Konto wird von den Mailinglisten seiner Gruppen entfernt; über **Trotz Sperre auf Mailinglisten belassen** bleibt es dort eingetragen. Ist die automatische Löschung inaktiver Konten eingeschaltet, können sie dort außerdem System- und Funktionskonten, mit denen sich niemand anmeldet, über **Von der Löschung inaktiver Konten ausnehmen** davon ausschließen.
