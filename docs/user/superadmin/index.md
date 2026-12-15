# Superadmin

Superadmins betreiben die StuMV-Installation. Sie haben in **allen** Studierendenschaften die Rechte von Moderator:innen und Administrator:innen und gehören zur besonderen Studierendenschaft `admin`, die nur der Verwaltung dient.

::: info
Wie StuMV installiert, konfiguriert und gewartet wird, steht im [Administrationshandbuch](/admin/).
:::

## Studierendenschaft wechseln

Über **Studischaft wechseln** in der Seitenleiste wählst du die Studierendenschaft aus, die du verwalten möchtest. Mit **Eintreten** gelangst du in ihre Übersicht.

![Auswahl der Studierendenschaften für Superadmins](/screenshots/pick-realm.png)

## Neue Studierendenschaft anlegen

1. Öffne **Studischaft wechseln** und klicke auf **Neue Studischaft**.
2. Gib Kürzel und Namen ein. Das Kürzel erscheint in allen Adressen und lässt sich später nicht ändern.
3. Speichere. StuMV legt die Grundstruktur (Moderator:innen, Administrator:innen) automatisch an.
4. Ernenne die ersten [Administrator:innen](#erste-administrator-innen) und hinterlege die [Domains](/user/administration/einstellungen#domains).

## Erste Administrator:innen

Eine neue Studierendenschaft hat noch keine Mitglieder. Damit sich die erste Person registrieren kann, hinterlege zunächst die Domain der Hochschule oder lege das Konto direkt an:

- **Mitglieder → Neues Mitglied hinzufügen** registriert ein Konto direkt in dieser Studierendenschaft.
- Anschließend ernennst du die Person unter **Administrator:innen** zur Administrator:in.

Ab dann kann die Studierendenschaft sich selbst verwalten.

## Mailinglisten-Domains

Unter **Einstellungen → Mailinglisten-Domains** legst du fest, welche Studierendenschaften unter welcher Mailman-Domain [Mailinglisten](/user/administration/mailinglisten) anlegen und bestehende Listen verknüpfen dürfen. Eine Studierendenschaft ohne freigegebene Domain kann keine neuen Listen zuordnen.

## Gremien und Rechtegruppen der Betreiber:innen

Auch in `admin` kannst du [Gremien, Rollen](/user/moderation/gremien) und [Rechtegruppen](/user/administration/rechtegruppen) anlegen, z. B. um Superadmins in angebundenen Diensten unterschiedliche Rechte zu geben. In StuMV selbst ändern sie nichts: Wer ein Konto in `admin` hat, behält alle Rechte. Moderator:innen für Gremien gibt es dort deshalb nicht.

## Login für Dienste der Betreiber:innen

In der Studierendenschaft `admin` kannst du unter **Einstellungen → OIDC-Clients** Anwendungen anbinden, bei denen sich nur Superadmins anmelden sollen, z. B. ein Monitoring. Das Vorgehen ist dasselbe wie bei jeder [anderen Studierendenschaft](/user/administration/oidc-clients), die Discovery-URL lautet `https://<stumv-adresse>/admin/.well-known/openid-configuration`.

## Aktivitätsprotokoll aller Studierendenschaften

In der Studierendenschaft `admin` zeigt das [Aktivitätsprotokoll](/user/administration/aktivitaetsprotokoll) die Änderungen aller Studierendenschaften sowie übergreifende Einstellungen.

## Automatische Aufgaben

Welche Aufgaben nachts automatisch laufen und wie sie konfiguriert werden, steht unter [Wartung & Updates](/admin/wartung#automatische-aufgaben).
